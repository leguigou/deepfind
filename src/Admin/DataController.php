<?php

declare(strict_types=1);

namespace DeepFind\Admin;

use DeepFind\Db;
use DeepFind\Logging\Journeys;
use DeepFind\Logging\Metrics;
use DeepFind\Logging\SearchLogger;
use DeepFind\Project;
use DeepFind\Rules\Recos;
use DeepFind\Settings;

/**
 * Données enregistrées : volume (lignes du projet), place en base (tables entières), plus ancienne donnée, purge.
 * Les tailles viennent d'information_schema (estimation tenue à jour par le moteur, tous projets confondus).
 */
final class DataController
{
    /**
     * catégorie => [libellé, description, conservation automatique, [table => [colonne de date, portée]]]
     * portée : project (project_id), global (tous les projets), journey (via journeys), source (via sources.project_id)
     * type de colonne : déduit du nom (day = DATE, last_seen = horodatage Unix, sinon DATETIME)
     */
    public const CATEGORIES = [
        'searches' => ['Journal des recherches', 'Chaque recherche finale : mots tapés, nombre de résultats, filtres', 'retention', ['search_logs' => ['created_at', 'project']]],
        'clicks' => ['Clics sur les résultats', 'Produit, article ou bannière cliqué et sa position', 'retention', ['click_logs' => ['created_at', 'project']]],
        'journeys' => ['Parcours des visiteurs', 'Étapes des visites en cours (recherche, clic, ajout au panier…)', 'journeys', ['journeys' => ['last_at', 'project'], 'journey_events' => ['', 'journey']]],
        'audience' => ['Mesure d\'audience', 'Visiteurs et visites par jour et par appareil (chiffres agrégés)', 'none', ['audience_daily' => ['day', 'project'], 'audience_visitors' => ['day', 'project']]],
        'revenue' => ['Recherches et produits qui rapportent', 'Recherches, produits cliqués ou mis au panier, par jour', 'retention', ['audience_terms' => ['day', 'project'], 'audience_products' => ['day', 'project'], 'audience_attrib' => ['day', 'project']]],
        'recos' => ['Produits vus / achetés ensemble', 'Paires de produits qui alimentent les carrousels de recommandation', 'recos', ['reco_pairs' => ['day', 'project']]],
        'stats' => ['Statistiques des popins, bannières du site, carrousels et notifications', 'Affichages et clics par jour', 'stats', ['popin_stats' => ['day', 'project'], 'site_banner_stats' => ['day', 'project'], 'carousel_stats' => ['day', 'project'], 'carousel_product_stats' => ['day', 'project'], 'push_stats' => ['day', 'project']]],
        'live' => ['Temps réel & charge', 'Recherches par minute, charge du serveur, visiteurs en ligne', 'live', ['metrics_minute' => ['minute', 'project'], 'server_minute' => ['minute', 'global'], 'live_visitors' => ['last_seen', 'project']]],
        'bots' => ['Événements robots', 'Robots détectés et IP bloquées automatiquement (tous les projets)', 'retention', ['bot_events' => ['created_at', 'global']]],
        'imports' => ['Historique des imports', 'Une ligne par import de flux (les imports en cours ne sont jamais supprimés)', 'none', ['import_runs' => ['created_at', 'source']]],
        'snapshots' => ['Sauvegardes de configuration', 'Copies de la configuration avant chaque import de configuration', 'none', ['config_snapshots' => ['created_at', 'project']]],
    ];

    public function index(): void
    {
        $tables = [];
        foreach (self::CATEGORIES as [, , , $t]) {
            $tables = [...$tables, ...array_keys($t)];
        }
        $sizes = self::sizes([...$tables, 'kv_store']);
        $rows = [];
        foreach (self::CATEGORIES as $cat => [$label, $help, $keep, $t]) {
            $r = ['label' => $label, 'help' => $help, 'keep' => self::keepText($keep), 'rows' => 0, 'bytes' => 0, 'free' => 0, 'oldest' => null, 'global' => false, 'tables' => array_keys($t)];
            foreach ($t as $table => [$col, $scope]) {
                $s = $sizes[$table] ?? ['bytes' => 0, 'free' => 0];
                $r['bytes'] += $s['bytes'];
                $r['free'] += $s['free'];
                $r['global'] = $r['global'] || $scope === 'global';
                $r['rows'] += self::count($table, $scope);
                if ($col !== '') {
                    $o = self::oldest($table, $col, $scope);
                    if ($o !== null && ($r['oldest'] === null || $o < $r['oldest'])) {
                        $r['oldest'] = $o;
                    }
                }
            }
            $rows[$cat] = $r;
        }
        $db = Db::one('SELECT SUM(data_length + index_length) b, SUM(data_free) f FROM information_schema.TABLES WHERE table_schema = DATABASE()') ?? [];
        View::render('data', [
            'active' => 'data',
            'rows' => $rows,
            'kv' => $sizes['kv_store'] ?? ['bytes' => 0, 'free' => 0],
            'dbBytes' => (int) ($db['b'] ?? 0),
            'dbFree' => (int) ($db['f'] ?? 0),
            'retention' => Settings::int('log_retention_days'),
        ], 'Données enregistrées');
    }

    /** Suppression des données d'une catégorie plus anciennes que N jours (0 = tout), pour le projet courant (et les tables communes). */
    public function purge(): void
    {
        $cat = (string) ($_POST['cat'] ?? '');
        if (!isset(self::CATEGORIES[$cat])) {
            Auth::flash('error', 'Catégorie inconnue.');
            App::back('/admin/data');
        }
        $days = max(0, min(3650, (int) ($_POST['days'] ?? 0)));
        $n = self::purgeCategory($cat, $days);
        Auth::flash('ok', sprintf('%s : %s ligne(s) supprimée(s) %s. La place libérée est réutilisée par les nouvelles données ; « Compacter » la rend au disque.',
            self::CATEGORIES[$cat][0], fmt_n($n), $days > 0 ? "(plus de $days jour(s))" : '(tout)'));
        App::back('/admin/data');
    }

    /** Applique maintenant les durées de conservation automatiques (comme la tâche planifiée logs:purge, tous les projets). */
    public function retention(): void
    {
        $res = SearchLogger::purge();
        Metrics::purge(time());
        $res['kv_store'] = \DeepFind\Store\MysqlStore::purgeExpired();
        Auth::flash('ok', sprintf('Conservation appliquée : %s ligne(s) supprimée(s).', fmt_n(array_sum($res))));
        App::back('/admin/data');
    }

    /** Reconstruit les tables d'une catégorie pour rendre au disque la place libérée par les suppressions. */
    public function optimize(): void
    {
        $cat = (string) ($_POST['cat'] ?? '');
        if (!isset(self::CATEGORIES[$cat])) {
            Auth::flash('error', 'Catégorie inconnue.');
            App::back('/admin/data');
        }
        $before = array_sum(array_column(self::sizes(array_keys(self::CATEGORIES[$cat][3])), 'bytes'));
        foreach (array_keys(self::CATEGORIES[$cat][3]) as $table) {
            // nom de table issu de la liste fixe ci-dessus, jamais de la saisie
            Db::all("OPTIMIZE TABLE `$table`");
        }
        $after = array_sum(array_column(self::sizes(array_keys(self::CATEGORIES[$cat][3])), 'bytes'));
        Auth::flash('ok', sprintf('%s compacté : %s → %s.', self::CATEGORIES[$cat][0], human_bytes($before), human_bytes($after)));
        App::back('/admin/data');
    }

    public static function purgeCategory(string $cat, int $days, ?int $pid = null): int
    {
        $pid ??= Project::id();
        $n = 0;
        foreach (self::CATEGORIES[$cat][3] as $table => [$col, $scope]) {
            if ($scope === 'journey') {
                continue; // supprimés avec leur parcours
            }
            if ($table === 'journeys') {
                $n += self::purgeJourneys($pid, $days);
                continue;
            }
            $where = [];
            $params = [];
            if ($scope === 'project') {
                $where[] = 'project_id = ?';
                $params[] = $pid;
            } elseif ($scope === 'source') {
                $where[] = 'source_id IN (SELECT id FROM sources WHERE project_id = ?)';
                $params[] = $pid;
            }
            if ($table === 'import_runs') {
                $where[] = "status NOT IN ('queued','running')";
            }
            if ($days > 0) {
                $where[] = "`$col` < ?";
                $params[] = self::limit($col, $days);
            }
            $sql = "DELETE FROM `$table`" . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' LIMIT 10000';
            do {
                $d = Db::exec($sql, $params);
                $n += $d;
            } while ($d === 10000);
        }
        return $n;
    }

    private static function purgeJourneys(int $pid, int $days): int
    {
        $sql = 'SELECT id FROM journeys WHERE project_id = ?' . ($days > 0 ? ' AND last_at < ?' : '') . ' LIMIT 500';
        $params = $days > 0 ? [$pid, self::limit('last_at', $days)] : [$pid];
        $n = 0;
        do {
            $ids = array_map(static fn ($r) => (int) $r['id'], Db::all($sql, $params));
            if ($ids === []) {
                break;
            }
            $in = implode(',', $ids);
            Db::exec("DELETE FROM journey_events WHERE journey_id IN ($in)");
            $n += Db::exec("DELETE FROM journeys WHERE id IN ($in)");
        } while (count($ids) === 500);
        return $n;
    }

    /** Valeur limite au format de la colonne : DATE, horodatage Unix ou DATETIME. */
    private static function limit(string $col, int $days): string|int
    {
        $t = time() - $days * 86400;
        return match ($col) {
            'day' => date('Y-m-d', $t),
            'last_seen' => $t,
            default => date('Y-m-d H:i:s', $t),
        };
    }

    /** @param list<string> $tables @return array<string,array{bytes:int,free:int}> */
    public static function sizes(array $tables): array
    {
        if ($tables === []) {
            return [];
        }
        $out = [];
        $in = implode(',', array_fill(0, count($tables), '?'));
        foreach (Db::all("SELECT table_name t, data_length + index_length b, data_free f FROM information_schema.TABLES WHERE table_schema = DATABASE() AND table_name IN ($in)", $tables) as $r) {
            $out[(string) $r['t']] = ['bytes' => (int) $r['b'], 'free' => (int) $r['f']];
        }
        return $out;
    }

    private static function count(string $table, string $scope): int
    {
        return (int) match ($scope) {
            'project' => Db::value("SELECT COUNT(*) FROM `$table` WHERE project_id = ?", [Project::id()]),
            'source' => Db::value("SELECT COUNT(*) FROM `$table` WHERE source_id IN (SELECT id FROM sources WHERE project_id = ?)", [Project::id()]),
            'journey' => Db::value("SELECT COUNT(*) FROM `$table` e JOIN journeys j ON j.id = e.journey_id WHERE j.project_id = ?", [Project::id()]),
            default => Db::value("SELECT COUNT(*) FROM `$table`"),
        };
    }

    private static function oldest(string $table, string $col, string $scope): ?string
    {
        $v = match ($scope) {
            'project' => Db::value("SELECT MIN(`$col`) FROM `$table` WHERE project_id = ?", [Project::id()]),
            'source' => Db::value("SELECT MIN(`$col`) FROM `$table` WHERE source_id IN (SELECT id FROM sources WHERE project_id = ?)", [Project::id()]),
            default => Db::value("SELECT MIN(`$col`) FROM `$table`"),
        };
        if ($v === null || $v === '') {
            return null;
        }
        return $col === 'last_seen' ? date('Y-m-d H:i:s', (int) $v) : (string) $v;
    }

    private static function keepText(string $keep): string
    {
        return match ($keep) {
            'retention' => Settings::int('log_retention_days') . ' jours (Paramètres › Journal des recherches)',
            'journeys' => Journeys::RETENTION_HOURS . ' h après la dernière étape',
            'recos' => Recos::WINDOW_DAYS . ' jours',
            'stats' => 'gardé sans limite ; détail par produit des carrousels : ' . max(30, Settings::int('log_retention_days')) . ' jours',
            'live' => Metrics::RETENTION_DAYS . ' jours ; visiteurs en ligne : 15 min',
            default => 'gardé sans limite',
        };
    }
}
