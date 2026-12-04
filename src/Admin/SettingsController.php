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
        'Recherche' => ['posts_limit', 'max_limit', 'cache_ttl', 'facet_values_limit'],
        'Widget sur le site' => ['widget_enter_action', 'widget_focus_queries', 'widget_block_native', 'widget_hover_image', 'free_shipping_threshold'],
        'Journaux & import' => ['log_searches', 'max_drop_percent', 'log_retention_days'],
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

    /** Clic dans le champ vide : recherches populaires (mode, nombre, liste) et carrousel source des produits. */
    private static function saveFocus(string $mode): void
    {
        $lang = Auth::lang();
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
        $cid = (int) ($_POST['widget_focus_products'] ?? 0);
        Settings::set('widget_focus_products', (string) ($cid > 0 && \DeepFind\Rules\Carousels::find($cid, $lang) !== null ? $cid : 0));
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
