<?php

declare(strict_types=1);

namespace DeepFind\Admin;

use DeepFind\Settings;
use DeepFind\Store\Store;

final class SettingsController
{
    /** Réglages anti-robots : affichés dans Sécurité › Robots & limites */
    public const ROBOT_GROUP = [
        'Limites et robots (commun à tous les projets)' => ['rate_per_minute', 'rate_per_hour', 'same_query_per_minute', 'burst_multiplier', 'violations_before_block', 'block_minutes', 'block_bad_user_agents', 'bad_user_agents', 'ip_allowlist'],
    ];

    public const GROUPS = [
        'Panier' => ['free_shipping_threshold'],
        'Journal des recherches' => ['log_searches', 'log_retention_days'],
        'Imports du catalogue' => ['max_drop_percent', 'import_archive_days'],
    ];

    /** Paramètres › Moteur de recherche : comportement de la barre de recherche et réglages de la recherche. */
    public const ENGINE_GROUPS = [
        'Clic dans le champ vide' => ['widget_focus_queries'],
        'Touche Entrée et « Tout voir »' => ['widget_enter_action'],
        'Barre de recherche du site' => ['widget_block_native', 'widget_hover_image'],
        'Résultats' => ['posts_limit', 'max_limit', 'facet_values_limit', 'cache_ttl'],
    ];

    public function index(): void
    {
        View::render('settings', ['active' => 'settings', 'groups' => self::GROUPS, 'values' => Settings::all()], 'Paramètres');
    }

    public function save(): void
    {
        self::saveGroups(self::GROUPS);
        Auth::flash('ok', 'Paramètres enregistrés (pris en compte immédiatement).');
        App::back('/admin/settings');
    }

    public function engine(): void
    {
        View::render('search_engine', ['active' => 'search_engine', 'groups' => self::ENGINE_GROUPS, 'values' => Settings::all()], 'Moteur de recherche');
    }

    public function engineSave(): void
    {
        self::saveGroups(self::ENGINE_GROUPS);
        Auth::flash('ok', 'Réglages du moteur de recherche enregistrés (pris en compte immédiatement ; propositions du champ vide : 5 min au plus).');
        App::back('/admin/search-engine');
    }

    /** Touche Entrée : action, layer du projet et emplacement ; widget_enter_submit tenu à jour (widgets antérieurs à la version 45). */
    private static function saveEnter(string $action): void
    {
        if (array_key_exists('widget_results_url', $_POST)) {
            $url = trim((string) $_POST['widget_results_url']);
            if ($url !== '' && !self::validResultsUrl($url)) {
                Auth::flash('error', 'Adresse de la page de résultats non enregistrée : indiquez une adresse complète (https://www.site.fr/catalogsearch/result/?q=) '
                    . 'ou un chemin commençant par / (/catalogsearch/result/?q=), sans espace ni guillemet.');
            } else {
                Settings::set('widget_results_url', $url);
            }
        }
        if (in_array($_POST['widget_see_all'] ?? '', ['results', 'enter', 'hidden'], true)) {
            Settings::set('widget_see_all', (string) $_POST['widget_see_all']);
        }
        if (!in_array($action, ['results', 'stay', 'layer'], true)) {
            return;
        }
        $where = ($_POST['widget_enter_where'] ?? '') === 'results' ? 'results' : 'here';
        if ($action === 'layer') {
            $id = (int) ($_POST['widget_enter_layer'] ?? 0);
            if (\DeepFind\Widget\WidgetConfig::layer($id) === null) {
                Auth::flash('error', 'Touche Entrée : choisissez le layer à lancer (réglage de la touche Entrée non modifié).');
                return;
            }
            Settings::set('widget_enter_layer', (string) $id);
            Settings::set('widget_enter_where', $where);
        }
        Settings::set('widget_enter_action', $action);
        Settings::set('widget_enter_submit', $action === 'results' ? '1' : '0');
    }

    /** Clic dans le champ vide : recherches populaires (mode, nombre, liste) et premiers produits (nombre, ordre, en stock). */
    private static function saveFocus(string $mode): void
    {
        $mode = isset(\DeepFind\Widget\Suggest::QUERY_MODES[$mode]) ? $mode : 'off';
        $list = \DeepFind\Widget\Suggest::parseList((string) ($_POST['widget_focus_queries_list'] ?? ''));
        if ($mode === 'list' && $list === []) {
            Auth::flash('error', 'Clic dans le champ vide : indiquez au moins une recherche dans la liste (sinon, choisissez « Les plus fréquentes »).');
            $mode = 'off';
        }
        Settings::set('widget_focus_queries', $mode);
        Settings::set('widget_focus_queries_list', implode("\n", $list));
        $n = (int) ($_POST['widget_focus_queries_count'] ?? 6);
        Settings::set('widget_focus_queries_count', (string) max(1, min(\DeepFind\Widget\Suggest::MAX_QUERIES, $n)));
        $np = (int) ($_POST['widget_focus_count'] ?? 0);
        Settings::set('widget_focus_count', (string) max(0, min(\DeepFind\Widget\Suggest::MAX_PRODUCTS, $np)));
        $sort = (string) ($_POST['widget_focus_sort'] ?? 'relevance');
        Settings::set('widget_focus_sort', isset(\DeepFind\Widget\Suggest::SORTS[$sort]) ? $sort : 'relevance');
        Settings::set('widget_focus_in_stock', ($_POST['widget_focus_in_stock'] ?? '0') === '1' ? '1' : '0');
        Settings::set('widget_focus_more', ($_POST['widget_focus_more'] ?? '0') === '1' ? '1' : '0');
        $display = (string) ($_POST['widget_focus_display'] ?? 'grid');
        Settings::set('widget_focus_display', isset(\DeepFind\Widget\Suggest::DISPLAYS[$display]) ? $display : 'grid');
        Settings::set('widget_focus_page_rule', ($_POST['widget_focus_page_rule'] ?? '0') === '1' ? '1' : '0');
        // dernières recherches du visiteur en pastilles au-dessus des produits (0 = non)
        if (array_key_exists('widget_focus_recent_top_on', $_POST)) {
            $rt = ($_POST['widget_focus_recent_top_on'] ?? '0') === '1' ? max(1, (int) ($_POST['widget_focus_recent_top'] ?? 5)) : 0;
            Settings::set('widget_focus_recent_top', (string) min(\DeepFind\Widget\Suggest::SIDE_MAX_RECENT, $rt));
        }
        // dernières recherches : navigateur du visiteur, ou empreinte du jour côté serveur
        if (isset($_POST['widget_focus_recent_store'])) {
            $rs = (string) $_POST['widget_focus_recent_store'];
            Settings::set('widget_focus_recent_store', isset(\DeepFind\Widget\RecentSearches::STORES[$rs]) ? $rs : 'browser');
        }
        // colonne de gauche : blocs dans l'ordre de la page (flèches ↑ ↓)
        if (isset($_POST['side_type']) && is_array($_POST['side_type'])) {
            $blocks = [];
            foreach ($_POST['side_type'] as $type) {
                $type = (string) $type;
                $blocks[] = ['type' => $type, 'on' => ($_POST['side_on_' . $type] ?? '') === '1', 'title' => (string) ($_POST['side_title_' . $type] ?? ''),
                    'count' => (int) ($_POST['side_count_' . $type] ?? 0), 'code' => (string) ($_POST['side_code_' . $type] ?? ''),
                    'values' => (string) ($_POST['side_values_' . $type] ?? ''), 'cat' => (string) ($_POST['side_cat_' . $type] ?? '')];
            }
            $side = \DeepFind\Widget\Suggest::sanitizeSide($blocks);
            foreach ($side as $b) {
                if ($b['type'] === 'attr' && $b['on'] && $b['code'] === '') {
                    Auth::flash('error', 'Colonne de gauche : choisissez l\'attribut dont afficher les valeurs (bloc non affiché).');
                }
            }
            Settings::set('widget_focus_side', \DeepFind\Text::json($side));
        }
        $max = (int) ($_POST['widget_focus_max'] ?? 96);
        Settings::set('widget_focus_max', (string) max(\DeepFind\Widget\Suggest::MAX_PRODUCTS, min(\DeepFind\Widget\Suggest::MAX_TOTAL, $max)));
        // critères des recherches automatiques
        $days = (int) ($_POST['widget_focus_queries_days'] ?? 30);
        Settings::set('widget_focus_queries_days', (string) (isset(\DeepFind\Widget\Suggest::PERIODS[$days]) ? $days : 30));
        $min = (int) ($_POST['widget_focus_queries_min'] ?? \DeepFind\Widget\Suggest::MIN_VISITORS);
        Settings::set('widget_focus_queries_min', (string) max(\DeepFind\Widget\Suggest::MIN_VISITORS_FLOOR, min(50, $min)));
        $words = array_slice(array_values(array_unique(array_filter(array_map(static fn ($w) => mb_substr(trim($w), 0, 60),
            preg_split('/[\r\n,;]+/', (string) ($_POST['widget_focus_queries_exclude'] ?? '')) ?: []), 'strlen'))), 0, 100);
        Settings::set('widget_focus_queries_exclude', implode("\n", $words));
        // conditions sur les produits (même éditeur et mêmes contrôles que les carrousels)
        if (isset($_POST['widget_focus_rule'])) {
            $in = json_decode((string) $_POST['widget_focus_rule'], true);
            $in = is_array($in) ? $in : [];
            [$rules, $errors] = \DeepFind\Rules\CustomResults::sanitizeRules([['match' => ($in['match'] ?? 'all') === 'any' ? 'any' : 'all',
                'conditions' => (array) ($in['conditions'] ?? [])]], Auth::lang(), true);
            Settings::set('widget_focus_rule', isset($rules[0]) ? \DeepFind\Text::json($rules[0]) : '');
            if ($errors) {
                Auth::flash('error', 'Produits proposés : ' . implode(' ', $errors));
            }
        }
    }

    /** Adresse de la page de résultats : http(s) complète ou chemin du site, sans espace, guillemet ni chevron. */
    public static function validResultsUrl(string $url): bool
    {
        return strlen($url) <= 500 && (bool) preg_match('~^(https?://[a-z0-9.-]+(:\d+)?)?/[^\s"\'<>`]*$~i', $url) && !str_starts_with($url, '//');
    }

    /** @param array<string, list<string>> $groups */
    public static function saveGroups(array $groups): void
    {
        foreach ($groups as $names) {
            foreach ($names as $name) {
                if (!array_key_exists($name, $_POST)) {
                    continue;
                }
                $v = trim((string) $_POST[$name]);
                if ($name === 'widget_enter_action') {
                    self::saveEnter($v);
                    continue;
                }
                if ($name === 'widget_focus_queries') {
                    self::saveFocus($v);
                    continue;
                }
                if (in_array($name, Settings::BOOLEANS, true)) {
                    $v = $v === '1' ? '1' : '0';
                } elseif ($name === 'ip_allowlist') {
                    $v = implode(', ', array_filter(array_map('trim', preg_split('/[\s,;]+/', $v) ?: [])));
                } elseif ($name !== 'bad_user_agents') {
                    $v = (string) max(0, (float) str_replace(',', '.', $v));
                }
                if ($name === 'bad_user_agents' && $v !== '' && @preg_match('~' . str_replace('~', '\~', $v) . '~i', '') === false) {
                    Auth::flash('error', 'Motifs de user-agents invalides (expression régulière incorrecte) : non enregistrés.');
                    continue;
                }
                Settings::set($name, $v);
            }
        }
    }
}
