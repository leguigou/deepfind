<?php

declare(strict_types=1);

namespace DeepFind;

use DeepFind\Security\HtmlSanitizer;

/**
 * Projets › Importer une configuration : fichier JSON téléchargé avec « Télécharger la configuration » (ConfigTransfer::export),
 * importé en tout ou en partie, à quatre niveaux :
 *   ['*']                         tout le fichier
 *   [rubrique]                    ex. ['boost_rules'] : toute la rubrique
 *   [rubrique, élément]           ex. ['boost_rules', 3] (position dans le fichier) ou ['relevance', 'w_stock'] (réglage)
 *   [rubrique, élément, champ]    ex. ['boost_rules', 3, 'boost'] : une seule valeur d'un élément existant
 * Un élément est reconnu par sa langue et son nom (code pour les flux) : s'il existe déjà, il est remplacé, sinon ajouté.
 * Rubrique entière : les éléments du projet absents du fichier sont gardés (fusion), ou supprimés si $keepMissing = false.
 * Une sauvegarde du projet est créée avant chaque import (Projets › Sauvegardes › Restaurer).
 * Jamais importés depuis un fichier : adresses et identifiants d'accès des flux (masqués à l'export).
 */
final class ConfigImport
{
    /** Rubriques de réglages : nom => libellé */
    public const SETTING_SECTIONS = [
        'relevance' => 'Pertinence & score métier',
        'search' => 'Paramètres de recherche et d\'import',
        'labels_max' => 'Libellés : nombre maximum par emplacement et marge',
    ];

    /** Rubriques de listes : nom => [table, champs qui reconnaissent un élément, libellé] */
    public const LISTS = [
        'synonyms' => ['synonyms', ['lang', 'term'], 'Synonymes & alias'],
        'rules' => ['query_rules', ['lang', 'query', 'sku', 'action'], 'Produits désactivés'],
        'custom_results' => ['custom_results', ['lang', 'name'], 'Résultats personnalisés'],
        'page_rules' => ['page_rules', ['lang', 'name'], 'Filtres par page'],
        'banners' => ['banners', ['lang', 'name'], 'Bannières'],
        'popins' => ['popins', ['lang', 'name'], 'Popins'],
        'popin_templates' => ['popin_templates', ['name'], 'Gabarits de popin'],
        'site_banners' => ['site_banners', ['lang', 'name'], 'Bannières du site'],
        'site_banner_slots' => ['site_banner_slots', ['name'], 'Emplacements des bannières du site'],
        'carousels' => ['carousels', ['lang', 'name'], 'Carrousels'],
        'campaigns' => ['campaigns', ['lang', 'name'], 'Campagnes'],
        'labels' => ['product_labels', ['lang', 'name'], 'Libellés produits'],
        'redirects' => ['redirections', ['lang', 'name'], 'Redirections'],
        'boost_rules' => ['boost_rules', ['lang', 'name'], 'Règles de boost'],
        'sources' => ['sources', ['code'], 'Flux (mapping et planification)'],
    ];

    /** Champs jamais importés depuis un fichier */
    public const LOCKED = [
        'sources' => ['url', 'delta_url', 'auth_header', 'auth_user', 'auth_password', 'scheduled_full_at', 'scheduled_delta_at'],
    ];

    /** Champs techniques jamais repris tels quels */
    private const SKIP = ['id', 'project_id', 'created_at', 'updated_at'];

    /** Champs contenant du HTML (nettoyé comme à l'enregistrement) ou une adresse (http(s) seulement) */
    private const HTML_FIELDS = ['html'];
    private const URL_FIELDS = ['link_url', 'image_desktop', 'image_mobile', 'more_url', 'url'];

    public const MAX_BYTES = 8_000_000;

    /** Description des rubriques pour l'écran d'import. */
    public static function schema(): array
    {
        $out = [];
        foreach (self::SETTING_SECTIONS as $k => $l) {
            $out[$k] = ['label' => $l, 'type' => 'settings'];
        }
        foreach (self::LISTS as $k => [, $keys, $l]) {
            $out[$k] = ['label' => $l, 'type' => 'list', 'keys' => $keys, 'locked' => self::LOCKED[$k] ?? []];
        }
        return $out;
    }

    /** Contrôle du fichier : export DeepFind lisible. */
    public static function validate(mixed $data): array
    {
        if (!is_array($data) || !isset($data['version']) || (int) $data['version'] !== 1) {
            throw new \InvalidArgumentException('Fichier non reconnu : utilisez un fichier créé par « Télécharger la configuration (JSON) ».');
        }
        foreach (array_keys(self::schema()) as $sec) {
            if (isset($data[$sec]) && !is_array($data[$sec])) {
                throw new \InvalidArgumentException('Fichier abîmé : la rubrique « ' . $sec . ' » est illisible.');
            }
        }
        return $data;
    }

    /**
     * @param list<list<string|int>> $paths
     * @return list<string> messages
     */
    public static function apply(int $pid, array $data, array $paths, bool $keepMissing, string $fileLabel = 'fichier'): array
    {
        $data = self::validate($data);
        $plan = self::plan($data, $paths);
        if ($plan === []) {
            throw new \InvalidArgumentException('Rien à importer : sélectionnez au moins une valeur, un élément ou une rubrique.');
        }
        ConfigTransfer::snapshot($pid, 'Avant import de ' . Text::truncate($fileLabel, 120));
        $msgs = [];
        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            foreach ($plan as $sec => $what) {
                $msgs = array_merge($msgs, isset(self::SETTING_SECTIONS[$sec])
                    ? self::applySettings($pid, $sec, (array) ($data[$sec] ?? []), $what, $keepMissing)
                    : self::applyList($pid, $sec, (array) ($data[$sec] ?? []), $what, $keepMissing));
            }
            if (isset($plan['site_banners']) || isset($plan['site_banner_slots'])) {
                \DeepFind\Rules\SiteBannerSlots::relink($pid); // numéros d'emplacement propres à chaque projet
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        $msgs[] = ConfigTransfer::applyToEngine($pid);
        if (array_intersect_key($plan, ['relevance' => 1, 'sources' => 1]) !== []) {
            $msgs[] = 'Pensez à recalculer les scores (Pertinence › « Enregistrer et recalculer les scores ») ou à relancer un import complet pour appliquer les poids et mappings importés.';
        }
        return $msgs;
    }

    /**
     * Chemins regroupés par rubrique : 'all' (rubrique entière) ou liste d'éléments, chacun entier (null) ou limité à des champs.
     * @return array<string, 'all'|array<string|int, null|list<string>>>
     */
    private static function plan(array $data, array $paths): array
    {
        $schema = self::schema();
        $plan = [];
        foreach ($paths as $p) {
            if (!is_array($p) || $p === []) {
                continue;
            }
            $p = array_values($p);
            if ($p[0] === '*') {
                foreach (array_keys($schema) as $sec) {
                    if (array_key_exists($sec, $data)) {
                        $plan[$sec] = 'all';
                    }
                }
                continue;
            }
            $sec = (string) $p[0];
            if (!isset($schema[$sec]) || !array_key_exists($sec, $data) || ($plan[$sec] ?? null) === 'all') {
                continue;
            }
            if (count($p) === 1) {
                $plan[$sec] = 'all';
                continue;
            }
            $item = $schema[$sec]['type'] === 'list' ? (int) $p[1] : (string) $p[1];
            if (!array_key_exists($item, $data[$sec])) {
                continue;
            }
            $plan[$sec] ??= [];
            if (count($p) === 2 || $schema[$sec]['type'] === 'settings') {
                $plan[$sec][$item] = null;
            } elseif (!array_key_exists($item, $plan[$sec]) || $plan[$sec][$item] !== null) {
                $plan[$sec][$item] = array_values(array_unique([...($plan[$sec][$item] ?? []), (string) $p[2]]));
            }
        }
        return $plan;
    }

    /** @param 'all'|array<string, null> $what */
    private static function applySettings(int $pid, string $sec, array $values, string|array $what, bool $keepMissing): array
    {
        $allowed = static fn (string $n): bool => match ($sec) {
            'relevance' => in_array($n, ConfigTransfer::RELEVANCE_SETTINGS, true),
            'search' => in_array($n, ConfigTransfer::SEARCH_SETTINGS, true),
            default => (bool) preg_match('/^labels_(max|inset)_[a-z0-9_]{1,40}$/', $n),
        };
        $names = $what === 'all' ? array_keys($values) : array_keys($what);
        $n = 0;
        foreach ($names as $name) {
            $name = (string) $name;
            if (!$allowed($name) || !is_scalar($values[$name] ?? null)) {
                continue;
            }
            $v = mb_substr((string) $values[$name], 0, 60000);
            Db::exec('INSERT INTO project_settings (project_id, name, value) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE value = ?', [$pid, $name, $v, $v]);
            $n++;
        }
        $removed = 0;
        if ($what === 'all' && !$keepMissing) {
            // copie exacte : les réglages absents du fichier reprennent leur valeur par défaut
            $current = array_keys(Settings::projectValues($pid));
            foreach ($current as $name) {
                if ($allowed($name) && !array_key_exists($name, $values)) {
                    Db::exec('DELETE FROM project_settings WHERE project_id = ? AND name = ?', [$pid, $name]);
                    $removed++;
                }
            }
        }
        if ($sec === 'relevance' && $n > 0) {
            $now = date('Y-m-d H:i:s');
            Db::exec("INSERT INTO project_settings (project_id, name, value) VALUES (?, 'weights_changed_at', ?) ON DUPLICATE KEY UPDATE value = ?", [$pid, $now, $now]);
        }
        return [self::SETTING_SECTIONS[$sec] . ' : ' . $n . ' réglage(s) importé(s)' . ($removed ? ', ' . $removed . ' remis par défaut' : '')];
    }

    /** @param 'all'|array<int, null|list<string>> $what */
    private static function applyList(int $pid, string $sec, array $rows, string|array $what, bool $keepMissing): array
    {
        [$table, $keys, $label] = self::LISTS[$sec];
        $cols = self::columns($table);
        $locked = self::LOCKED[$sec] ?? [];
        $items = $what === 'all' ? array_fill_keys(array_keys($rows), null) : $what;
        $added = $replaced = $updated = 0;
        $msgs = [];
        $now = date('Y-m-d H:i:s');
        foreach ($items as $i => $fields) {
            $row = $rows[$i] ?? null;
            if (!is_array($row)) {
                continue;
            }
            $row = self::clean($row, $cols);
            $name = self::itemName($sec, $row);
            if (array_diff($keys, array_keys($row)) !== []) {
                $msgs[] = $label . ' : « ' . $name . ' » ignoré (identifiant manquant dans le fichier).';
                continue;
            }
            $existing = self::find($pid, $table, $keys, $row);
            if ($fields !== null) {
                // une ou quelques valeurs d'un élément : il doit déjà exister dans le projet
                if ($existing === null) {
                    $msgs[] = $label . ' : « ' . $name . ' » n\'existe pas dans le projet, importez l\'élément entier.';
                    continue;
                }
                $set = [];
                foreach ($fields as $f) {
                    if (in_array($f, $locked, true)) {
                        $msgs[] = $label . ' : « ' . $f . ' » n\'est jamais importé depuis un fichier (identifiants d\'accès).';
                    } elseif (array_key_exists($f, $row) && !in_array($f, $keys, true)) {
                        $set[$f] = $row[$f];
                    }
                }
                if ($set !== []) {
                    if (in_array('updated_at', $cols, true)) {
                        $set['updated_at'] = $now;
                    }
                    Db::update($table, $set, 'id = ?', [$existing]);
                    $updated++;
                }
                continue;
            }
            foreach ($locked as $f) {
                unset($row[$f]);
            }
            if (in_array('updated_at', $cols, true)) {
                $row['updated_at'] = $now;
            }
            if ($existing !== null) {
                Db::update($table, $row, 'id = ?', [$existing]);
                $replaced++;
            } else {
                if (in_array('created_at', $cols, true)) {
                    $row['created_at'] = $now;
                }
                if ($sec === 'sources') {
                    // nouveau flux : adresse à renseigner dans l'extranet, créé inactif
                    $row += ['url' => '', 'kind' => 'products', 'mapping' => '{}'];
                    $row['active'] = 0;
                    $msgs[] = 'Flux « ' . $name . ' » créé inactif : renseignez son adresse (et ses identifiants) dans Catalogues › Flux & mapping.';
                }
                Db::insert($table, ['project_id' => $pid] + $row);
                $added++;
            }
        }
        $removed = 0;
        if ($what === 'all' && !$keepMissing) {
            if ($sec === 'sources') {
                $msgs[] = 'Flux du projet absents du fichier : gardés (un flux n\'est jamais supprimé par un import).';
            } else {
                $wanted = [];
                foreach ($rows as $r) {
                    if (is_array($r)) {
                        $wanted[self::keyOf($keys, $r)] = true;
                    }
                }
                foreach (Db::all('SELECT id, ' . implode(', ', array_map(static fn ($k) => "`$k`", $keys)) . " FROM `$table` WHERE project_id = ?", [$pid]) as $cur) {
                    if (!isset($wanted[self::keyOf($keys, $cur)])) {
                        Db::exec("DELETE FROM `$table` WHERE id = ?", [$cur['id']]);
                        $removed++;
                    }
                }
            }
        }
        $parts = array_filter([$added ? $added . ' ajouté(s)' : '', $replaced ? $replaced . ' remplacé(s)' : '', $updated ? $updated . ' modifié(s)' : '', $removed ? $removed . ' supprimé(s)' : '']);
        array_unshift($msgs, $label . ' : ' . ($parts ? implode(', ', $parts) : 'aucun changement'));
        return $msgs;
    }

    /** Ligne du fichier limitée aux colonnes de la table, HTML et adresses contrôlés. */
    private static function clean(array $row, array $cols): array
    {
        $out = [];
        foreach ($row as $k => $v) {
            $k = (string) $k;
            if (in_array($k, self::SKIP, true) || !in_array($k, $cols, true)) {
                continue;
            }
            if (is_array($v) || is_object($v)) {
                $v = Text::json($v);
            }
            if (is_bool($v)) {
                $v = (int) $v;
            }
            if (is_string($v) && in_array($k, self::HTML_FIELDS, true)) {
                $v = HtmlSanitizer::clean($v);
            }
            if (is_string($v) && $v !== '' && in_array($k, self::URL_FIELDS, true) && !HtmlSanitizer::safeUrl($v)) {
                $v = '';
            }
            $out[$k] = $v;
        }
        return $out;
    }

    private static function find(int $pid, string $table, array $keys, array $row): ?int
    {
        $where = implode(' AND ', array_map(static fn ($k) => "`$k` <=> ?", $keys));
        $id = Db::value("SELECT id FROM `$table` WHERE project_id = ? AND $where ORDER BY id LIMIT 1", [$pid, ...array_map(static fn ($k) => $row[$k], $keys)]);
        return $id === null ? null : (int) $id;
    }

    private static function keyOf(array $keys, array $row): string
    {
        return implode("\x1f", array_map(static fn ($k) => mb_strtolower((string) ($row[$k] ?? '')), $keys));
    }

    public static function itemName(string $sec, array $row): string
    {
        return match ($sec) {
            'synonyms' => (string) ($row['term'] ?? '?'),
            'rules' => ($row['query'] ?? '') . ' → ' . ($row['sku'] ?? ''),
            'sources' => (string) ($row['code'] ?? '?'),
            default => (string) ($row['name'] ?? '?'),
        };
    }

    /** @return list<string> */
    private static function columns(string $table): array
    {
        static $cache = [];
        return $cache[$table] ??= array_column(Db::all("SHOW COLUMNS FROM `$table`"), 'Field');
    }
}
