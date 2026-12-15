<?php

declare(strict_types=1);

namespace DeepFind\Admin;

use DeepFind\Config;
use DeepFind\Db;
use DeepFind\Http\Response;
use DeepFind\Meili\MeiliClient;
use DeepFind\Rules\BoostRules;

/** Règles de boost : nom, statut, coefficient, termes de recherche (exacts / larges) et conditions sur les produits. */
final class BoostRulesController
{
    public function index(): void
    {
        $lang = Auth::lang();
        $fields = [];
        foreach (BoostRules::fields($lang) as $code => [$label, $type]) {
            $fields[] = ['code' => $code, 'label' => $label, 'type' => $type, 'static' => BoostRules::STATIC_VALUES[$code] ?? null];
        }
        View::render('boost_rules', [
            'active' => 'boost_rules', 'lang' => $lang, 'rules' => $rules = BoostRules::all($lang), 'fields' => $fields,
            'skuProducts' => BoostRules::skuProducts($lang, $rules), 'attrLabels' => \DeepFind\Settings::json('attr_labels_' . $lang),
        ], 'Règles de boost');
    }

    public function save(): void
    {
        $lang = Auth::lang();
        $in = json_decode((string) ($_POST['payload'] ?? ''), true);
        [$rule, $errors] = is_array($in) ? BoostRules::sanitize($in, $lang) : [null, ['Formulaire illisible : rechargez la page.']];
        if ($rule === null) {
            Auth::flash('error', implode(' ', $errors));
        } else {
            $id = (int) ($in['id'] ?? 0);
            BoostRules::save($lang, $rule, $id > 0 ? $id : null);
            Auth::flash('ok', sprintf('Règle « %s » enregistrée%s (effet immédiat).', $rule['name'], $rule['active'] ? '' : ', inactive'));
        }
        App::backTo('/admin/boost-rules');
    }

    /** Boost rapide d'un produit depuis l'aperçu interne (règle « Produit SKU » sur toutes les recherches). */
    public function product(): void
    {
        $sku = trim((string) ($_POST['sku'] ?? ''));
        $boost = (float) str_replace(',', '.', (string) ($_POST['boost'] ?? '1'));
        if ($sku === '') {
            Auth::flash('error', 'SKU manquant.');
        } else {
            BoostRules::setProductBoost(Auth::lang(), $sku, $boost);
            Auth::flash('ok', abs($boost - 1) < 0.0001 ? sprintf('Boost de %s retiré.', $sku)
                : sprintf('Boost ×%s enregistré pour %s (règle « %s », effet immédiat).', str_replace('.', ',', (string) $boost), $sku, BoostRules::productRuleName($sku)));
        }
        App::backTo('/admin/boost-rules');
    }

    public function toggle(): void
    {
        Db::exec('UPDATE boost_rules SET active = 1 - active, updated_at = ? WHERE id = ? AND project_id = ? AND lang = ?',
            [date('Y-m-d H:i:s'), (int) ($_POST['id'] ?? 0), \DeepFind\Project::id(), Auth::lang()]);
        \DeepFind\CacheVersion::bump();
        App::backTo('/admin/boost-rules');
    }

    public function delete(): void
    {
        Db::exec('DELETE FROM boost_rules WHERE id = ? AND project_id = ? AND lang = ?', [(int) ($_POST['id'] ?? 0), \DeepFind\Project::id(), Auth::lang()]);
        \DeepFind\CacheVersion::bump();
        Auth::flash('ok', 'Règle supprimée.');
        App::backTo('/admin/boost-rules');
    }

    /**
     * Copie des règles cochées vers un autre projet (même langue) : nouvelle règle désactivée, ou, au choix, remplacement
     * de la règle de même nom du projet cible (qui garde son statut).
     */
    public function copy(): void
    {
        $to = (int) ($_POST['project'] ?? 0);
        $target = \DeepFind\Project::find($to);
        $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])), static fn (int $i) => $i > 0))), 0, 500);
        if ($target === null || $to === \DeepFind\Project::id()) {
            Auth::flash('error', 'Choisissez un autre projet que le projet actuel.');
        } elseif ($ids === []) {
            Auth::flash('error', 'Cochez au moins une règle à copier.');
        } else {
            $replace = ($_POST['on_conflict'] ?? '') === 'replace';
            $added = [];
            $replaced = [];
            $missing = 0;
            foreach ($ids as $id) {
                $own = Db::value('SELECT 1 FROM boost_rules WHERE id = ? AND project_id = ? AND lang = ?', [$id, \DeepFind\Project::id(), Auth::lang()]);
                $r = $own !== null ? \DeepFind\Rules\ItemCopy::copy('boost_rule', $id, $to, $replace) : null;
                if ($r === null) {
                    $missing++;
                } elseif ($r['replaced']) {
                    $replaced[] = $r['name'];
                } else {
                    $added[] = $r['name'];
                }
            }
            $list = static fn (array $names): string => '« ' . implode(' », « ', array_slice($names, 0, 5)) . ' »' . (count($names) > 5 ? ' et ' . (count($names) - 5) . ' autre(s)' : '');
            $msg = [];
            if ($added !== []) {
                $msg[] = sprintf('%d règle(s) ajoutée(s) au projet « %s », désactivée(s) : %s. Passez dans ce projet (menu en haut à gauche) pour les vérifier puis les activer.',
                    count($added), $target['name'], $list($added));
            }
            if ($replaced !== []) {
                $msg[] = sprintf('%d règle(s) remplacée(s) dans « %s » (statut gardé, effet immédiat si active) : %s.', count($replaced), $target['name'], $list($replaced));
            }
            if ($missing > 0) {
                $msg[] = sprintf('%d règle(s) introuvable(s) (supprimée(s) entre-temps ?).', $missing);
            }
            Auth::flash($added === [] && $replaced === [] ? 'error' : 'ok', implode(' ', $msg));
        }
        App::backTo('/admin/boost-rules');
    }

    /** Valeurs proposées pour un champ (compteurs de filtres du moteur), en JSON. */
    /** Valeurs renvoyées au plus par le moteur pour un champ (faceting.maxValuesPerFacet, IndexSettings). */
    private const MAX_FACET_VALUES = 100;

    public function values(): void
    {
        $lang = Auth::lang();
        $field = (string) ($_GET['field'] ?? '');
        $fields = BoostRules::fields($lang);
        if (!isset($fields[$field]) || $fields[$field][1] !== 'list' || $field === 'sku') {
            Response::json(['values' => []]);
            return;
        }
        if (isset(BoostRules::STATIC_VALUES[$field])) {
            $out = [];
            foreach (BoostRules::STATIC_VALUES[$field] as $v => $label) {
                $out[] = ['value' => (string) $v, 'label' => $label];
            }
            Response::json(['values' => $out]);
            return;
        }
        // Sans texte : les valeurs que renvoie une recherche (100 au plus par champ, réglage du moteur) ;
        // avec texte (champ « Rechercher… » de la liste) : recherche dans TOUTES les valeurs du champ.
        $q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100, 'UTF-8');
        $values = [];
        $truncated = false;
        try {
            $meili = MeiliClient::search();
            if ($q !== '') {
                foreach ($meili->facetSearch(Config::productIndex($lang), $field, $q) as $h) {
                    $values[] = ['value' => $h['value'], 'label' => $h['value'], 'count' => $h['count']];
                }
            } else {
                $res = $meili->multiSearch([['indexUid' => Config::productIndex($lang), 'q' => '', 'limit' => 0, 'facets' => [$field]]]);
                foreach ($res[0]['facetDistribution'][$field] ?? [] as $v => $n) {
                    $values[] = ['value' => (string) $v, 'label' => (string) $v, 'count' => (int) $n];
                }
                $truncated = count($values) >= self::MAX_FACET_VALUES;
            }
        } catch (\Throwable) {
            // index absent : saisie libre uniquement
        }
        usort($values, static fn ($a, $b) => strnatcasecmp($a['value'], $b['value']));
        Response::json(['values' => $values, 'truncated' => $truncated]);
    }
}
