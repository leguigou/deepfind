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
        'Widget sur le site' => ['widget_enter_action', 'widget_block_native', 'widget_hover_image', 'free_shipping_threshold'],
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
