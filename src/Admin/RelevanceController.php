<?php

declare(strict_types=1);

namespace DeepFind\Admin;

use DeepFind\Config;
use DeepFind\Db;
use DeepFind\Import\Importer;
use DeepFind\Meili\MeiliClient;
use DeepFind\Search\Relevance;
use DeepFind\Settings;
use DeepFind\Text;

/**
 * Classement des résultats, en deux pages :
 *  - Pertinence de la recherche : correspondance des mots, ordre des champs, bonus du nom ; appliqués tout de suite au moteur ;
 *  - Score métier : poids des critères (calculés à l'import : appliqués au prochain recalcul des scores, bouton dédié),
 *    importance face à la pertinence et ruptures en fin de liste (appliquées tout de suite).
 */
final class RelevanceController
{
    public const WEIGHTS = ['w_stock', 'w_margin', 'w_popularity', 'w_clicks', 'w_new', 'w_manual_boost', 'popularity_ref', 'clicks_ref', 'new_days'];

    /** Optimisations › Pertinence de la recherche : correspondance des mots, importance des champs, bonus du nom. */
    public function index(): void
    {
        View::render('relevance', ['active' => 'relevance', 'fields' => Relevance::fields(), 'values' => Settings::all()], 'Pertinence de la recherche');
    }

    /** Optimisations › Score métier : poids des critères, importance face à la pertinence, ruptures en fin de liste, recalcul. */
    public function business(): void
    {
        $sources = Db::all("SELECT id, code, lang FROM sources WHERE project_id = ? AND kind = 'products' AND active = 1 ORDER BY lang, code", [\DeepFind\Project::id()]);
        View::render('business_score', [
            'active' => 'business_score',
            'importance' => Relevance::importance(),
            'values' => Settings::all(),
            'sources' => $sources,
            'weightsChangedAt' => Settings::get('weights_changed_at'),
            'lastFull' => (string) (Db::value("SELECT MAX(finished_at) FROM import_runs r JOIN sources s ON s.id = r.source_id WHERE s.project_id = ? AND s.kind = 'products' AND r.type IN ('full','scores') AND r.status = 'success'", [\DeepFind\Project::id()]) ?? ''),
        ], 'Score métier');
    }

    /** Enregistre la page « Pertinence de la recherche » (ses réglages seulement) et l'applique au moteur. */
    public function save(): void
    {
        $rows = [];
        foreach (array_keys(Relevance::FIELDS) as $i => $f) {
            $rows[] = [
                'field' => $f,
                'enabled' => $f === 'name' || !empty($_POST['fields'][$f]['enabled']),
                'pos' => (float) ($_POST['fields'][$f]['pos'] ?? ($i + 1)) + $i / 100,
            ];
        }
        usort($rows, static fn ($a, $b) => $a['pos'] <=> $b['pos']);
        Settings::set('searchable_fields', Text::json(array_map(static fn ($r) => ['field' => $r['field'], 'enabled' => $r['enabled']], $rows)));
        Settings::set('attribute_first', isset($_POST['attribute_first']) ? '1' : '0');
        $mm = (string) ($_POST['matching_mode'] ?? 'exact_then_approx');
        Settings::set('matching_mode', isset(Relevance::MATCHING[$mm]) ? $mm : 'exact_then_approx');
        Settings::set('min_relevance', (string) max(0, min(0.99, (float) str_replace(',', '.', (string) ($_POST['min_relevance'] ?? '0')))));
        Settings::set('name_position_weight', (string) max(0, min(5, (float) str_replace(',', '.', (string) ($_POST['name_position_weight'] ?? '0.5')))));
        Settings::set('rerank_window', (string) max(20, min(300, (int) ($_POST['rerank_window'] ?? 100))));
        self::applyToEngine();
        App::back('/admin/relevance');
    }

    /** Enregistre la page « Score métier » (ses réglages seulement) ; recalcul des scores sur demande. */
    public function saveBusiness(): void
    {
        $imp = (string) ($_POST['biz_importance'] ?? 'low');
        Settings::set('biz_importance', isset(Relevance::IMPORTANCE[$imp]) ? $imp : 'low');
        Settings::set('out_of_stock_last', isset($_POST['out_of_stock_last']) ? '1' : '0');
        Settings::set('scores_nightly', isset($_POST['scores_nightly']) ? '1' : '0');
        // poids : pris en compte au prochain recalcul des scores
        $weightsChanged = false;
        foreach (self::WEIGHTS as $w) {
            if (!array_key_exists($w, $_POST)) {
                continue;
            }
            $v = (string) max(0, (float) str_replace(',', '.', (string) $_POST[$w]));
            if ($v !== Settings::get($w)) {
                $weightsChanged = true;
                Settings::set($w, $v);
            }
        }
        if ($weightsChanged) {
            Settings::set('weights_changed_at', date('Y-m-d H:i:s'));
        }
        // importance du score métier et ruptures en fin de liste : règles de classement du moteur, appliquées tout de suite
        self::applyToEngine();
        $queued = [];
        if (isset($_POST['reindex'])) {
            // Recalcul des scores sur les produits déjà indexés (une fois par langue, sans relire les flux)
            foreach (Db::all("SELECT MIN(id) AS id, lang FROM sources WHERE project_id = ? AND kind = 'products' AND active = 1 GROUP BY lang", [\DeepFind\Project::id()]) as $s) {
                if (Db::value("SELECT r.id FROM import_runs r JOIN sources x ON x.id = r.source_id WHERE x.project_id = ? AND x.lang = ? AND r.status IN ('queued','running') LIMIT 1", [\DeepFind\Project::id(), $s['lang']]) === null) {
                    $queued[] = '#' . Importer::queue((int) $s['id'], 'scores', 'manual') . ' (' . strtoupper($s['lang']) . ')';
                }
            }
            if ($queued !== []) {
                Settings::set('weights_applied_at', date('Y-m-d H:i:s'));
            }
        }
        if ($queued !== []) {
            Auth::flash('ok', 'Recalcul des scores mis en file d\'attente ' . implode(', ', $queued) . ' : suivez-le dans « Imports » (quelques secondes à quelques minutes).');
        } elseif ($weightsChanged) {
            Auth::flash('warn', 'Les poids du score métier ont changé : ils s\'appliqueront au prochain recalcul des scores (chaque nuit si activé, au prochain import, ou bouton « Enregistrer et recalculer les scores »).');
        }
        App::back('/admin/business-score');
    }

    /** Ordre des champs et règles de classement appliqués aux index de produits du projet (toutes langues). */
    private static function applyToEngine(): void
    {
        $applied = 0;
        $error = null;
        try {
            $meili = MeiliClient::admin();
            foreach (\DeepFind\Admin\Auth::langs() as $lang) {
                $uid = Config::productIndex($lang);
                if ($meili->getIndex($uid) !== null) {
                    $meili->updateSettings($uid, [
                        'searchableAttributes' => Relevance::searchableAttributes(),
                        'rankingRules' => Relevance::rankingRules(),
                    ]);
                    $applied++;
                }
            }
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }
        if ($error !== null) {
            Auth::flash('error', 'Réglages enregistrés mais non appliqués au moteur : ' . $error);
        } else {
            Auth::flash('ok', sprintf('Réglages enregistrés et appliqués à %d index (Meilisearch recalcule le classement en arrière-plan, quelques secondes à quelques minutes).', $applied));
        }
    }
}
