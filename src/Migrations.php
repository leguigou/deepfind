<?php

declare(strict_types=1);

namespace DeepFind;

/**
 * Évolutions du schéma pour les installations existantes (rejouables sans risque).
 * Une nouvelle installation reçoit directement les colonnes via database/schema.sql.
 */
final class Migrations
{
    /** table => [colonne => définition] */
    private const COLUMNS = [
        'projects' => ['active' => 'TINYINT(1) NOT NULL DEFAULT 1 AFTER index_prefix'],
        'bot_events' => ['origin' => "VARCHAR(190) NOT NULL DEFAULT '' AFTER user_agent"],
        'alert_recipients' => ['format' => "VARCHAR(4) CHARACTER SET ascii NOT NULL DEFAULT 'html' AFTER events"],
        'api_keys' => ['project_id' => 'INT UNSIGNED NOT NULL DEFAULT 1 AFTER id',],
        'synonyms' => ['project_id' => 'INT UNSIGNED NOT NULL DEFAULT 1 AFTER id',],
        'query_rules' => ['project_id' => 'INT UNSIGNED NOT NULL DEFAULT 1 AFTER id',],
        'redirects' => ['project_id' => 'INT UNSIGNED NOT NULL DEFAULT 1 AFTER id',],
        'banners' => ['on_focus' => 'TINYINT(1) NOT NULL DEFAULT 0 AFTER is_default'],
        'redirections' => ['new_tab' => 'TINYINT(1) NOT NULL DEFAULT 0 AFTER auto'],
        'boost_rules' => ['pages' => 'TEXT NULL AFTER terms'],
        'product_labels' => ['starts_at' => 'DATE NULL AFTER active', 'ends_at' => 'DATE NULL AFTER starts_at'],
        'page_rules' => ['scope' => "VARCHAR(10) CHARACTER SET ascii NOT NULL DEFAULT 'both' AFTER label"],
        'site_banner_slots' => ['css_class' => "VARCHAR(300) NOT NULL DEFAULT '' AFTER insert_mode", 'custom_css' => 'TEXT NULL AFTER css_class'],
        'site_banners' => ['slot_id' => 'INT UNSIGNED NULL AFTER device'],
        'popins' => ['min_height' => 'SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER max_width', 'segments' => 'TEXT NULL AFTER exclude_urls',
            'trigger_mode' => "ENUM('delay','exit') NOT NULL DEFAULT 'delay' AFTER delay_seconds"],
        'popin_stats' => ['reveals' => 'INT UNSIGNED NOT NULL DEFAULT 0 AFTER closes'],
        'carousels' => ['card_template' => 'TEXT NULL AFTER custom_css', 'card_template_mobile' => 'TEXT NULL AFTER card_template',
            'card_link' => 'VARCHAR(500) NULL AFTER card_template_mobile', 'title_class' => 'VARCHAR(300) NULL AFTER title',
            'page_filters' => 'TEXT NULL AFTER conditions', 'segments' => 'TEXT NULL AFTER page_filters'],
        'audience_visitors' => ['consent' => "CHAR(1) CHARACTER SET ascii NOT NULL DEFAULT ''", 'bar_opens' => 'INT UNSIGNED NOT NULL DEFAULT 0', 'closes' => 'INT UNSIGNED NOT NULL DEFAULT 0', 'zero_searches' => 'INT UNSIGNED NOT NULL DEFAULT 0', 'carousel_clicks' => 'INT UNSIGNED NOT NULL DEFAULT 0', 'carts' => 'INT UNSIGNED NOT NULL DEFAULT 0', 'cart_value' => 'INT UNSIGNED NOT NULL DEFAULT 0', 'orders' => 'INT UNSIGNED NOT NULL DEFAULT 0', 'revenue' => 'INT UNSIGNED NOT NULL DEFAULT 0'],
        'audience_daily' => ['bar_openers' => 'INT UNSIGNED NOT NULL DEFAULT 0', 'closers' => 'INT UNSIGNED NOT NULL DEFAULT 0', 'zero_searchers' => 'INT UNSIGNED NOT NULL DEFAULT 0', 'zero_leavers' => 'INT UNSIGNED NOT NULL DEFAULT 0', 'carousel_clickers' => 'INT UNSIGNED NOT NULL DEFAULT 0', 'carters' => 'INT UNSIGNED NOT NULL DEFAULT 0', 'buyers' => 'INT UNSIGNED NOT NULL DEFAULT 0', 'orders' => 'INT UNSIGNED NOT NULL DEFAULT 0', 'revenue' => 'BIGINT UNSIGNED NOT NULL DEFAULT 0', 'abandoners' => 'INT UNSIGNED NOT NULL DEFAULT 0', 'searcher_carters' => 'INT UNSIGNED NOT NULL DEFAULT 0', 'searcher_buyers' => 'INT UNSIGNED NOT NULL DEFAULT 0', 'searcher_orders' => 'INT UNSIGNED NOT NULL DEFAULT 0', 'searcher_revenue' => 'BIGINT UNSIGNED NOT NULL DEFAULT 0', 'searcher_abandoners' => 'INT UNSIGNED NOT NULL DEFAULT 0', 'consent_a' => 'INT UNSIGNED NOT NULL DEFAULT 0', 'consent_p' => 'INT UNSIGNED NOT NULL DEFAULT 0', 'consent_r' => 'INT UNSIGNED NOT NULL DEFAULT 0', 'consent_u' => 'INT UNSIGNED NOT NULL DEFAULT 0'],
        'journeys' => ['consent' => "CHAR(1) CHARACTER SET ascii NOT NULL DEFAULT '' AFTER trigger_type"],
        'campaigns' => ['match_all' => 'TINYINT(1) NOT NULL DEFAULT 1 AFTER items', 'conditions' => 'TEXT NULL AFTER match_all',
            'highlight_search' => 'TINYINT(1) NOT NULL DEFAULT 0 AFTER conditions', 'search_boost' => 'DECIMAL(4,2) NOT NULL DEFAULT 2.00 AFTER highlight_search',
            'highlight_carousels' => 'TINYINT(1) NOT NULL DEFAULT 0 AFTER search_boost', 'carousel_slots' => 'TINYINT UNSIGNED NOT NULL DEFAULT 2 AFTER highlight_carousels'],
        'push_subscriptions' => ['api_key_id' => 'INT UNSIGNED NULL AFTER channel', 'browser' => "VARCHAR(20) CHARACTER SET ascii NOT NULL DEFAULT '' AFTER api_key_id",
            'os' => "VARCHAR(20) CHARACTER SET ascii NOT NULL DEFAULT '' AFTER browser", 'active' => 'TINYINT(1) NOT NULL DEFAULT 1 AFTER os',
            'sent' => 'INT UNSIGNED NOT NULL DEFAULT 0 AFTER active', 'shown' => 'INT UNSIGNED NOT NULL DEFAULT 0 AFTER sent', 'clicks' => 'INT UNSIGNED NOT NULL DEFAULT 0 AFTER shown',
            'last_sent_at' => 'DATETIME NULL AFTER clicks', 'last_click_at' => 'DATETIME NULL AFTER last_sent_at',
            'tester' => 'TINYINT(1) NOT NULL DEFAULT 0 AFTER last_click_at', 'label' => "VARCHAR(60) NOT NULL DEFAULT '' AFTER tester"],
        'product_boosts' => ['project_id' => 'INT UNSIGNED NOT NULL DEFAULT 1 AFTER id',],
        'click_logs' => ['project_id' => 'INT UNSIGNED NOT NULL DEFAULT 1 AFTER id', 'custom_result_id' => 'INT UNSIGNED NULL AFTER sid'],
        'sources' => [
            'project_id' => 'INT UNSIGNED NOT NULL DEFAULT 1 AFTER id',
            'cron_full' => 'VARCHAR(100) NULL AFTER active',
            'cron_delta' => 'VARCHAR(100) NULL AFTER cron_full',
            'scheduled_full_at' => 'DATETIME NULL AFTER cron_delta',
            'scheduled_delta_at' => 'DATETIME NULL AFTER scheduled_full_at',
            'auth_user' => 'VARCHAR(190) NULL AFTER auth_header',
            'auth_password' => 'TEXT NULL AFTER auth_user',
            'feed_structure' => 'MEDIUMTEXT NULL AFTER mapping',
        ],
        'search_logs' => [
            'project_id' => 'INT UNSIGNED NOT NULL DEFAULT 1 AFTER id',
            'approx' => 'TINYINT(1) NOT NULL DEFAULT 0 AFTER results',
            'approx_results' => 'INT UNSIGNED NOT NULL DEFAULT 0 AFTER approx',
            'custom_ids' => 'VARCHAR(255) NULL AFTER is_final',
            'banner_id' => 'INT UNSIGNED NULL AFTER custom_ids',
        ],
        'import_runs' => [
            'phase' => 'VARCHAR(30) NULL AFTER items_rejected',
            'items_total' => 'INT UNSIGNED NOT NULL DEFAULT 0 AFTER phase',
            'bytes_done' => 'BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER items_total',
            'bytes_total' => 'BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER bytes_done',
            'tasks_done' => 'INT UNSIGNED NOT NULL DEFAULT 0 AFTER bytes_total',
            'tasks_total' => 'INT UNSIGNED NOT NULL DEFAULT 0 AFTER tasks_done',
            'progress_at' => 'DATETIME NULL AFTER tasks_total',
        ],
    ];

    /**
     * Index à (re)créer : table => [nom => [colonnes, unique, anciens index à supprimer]]
     * (passage aux projets : les clés uniques incluent project_id).
     */
    private const INDEXES = [
        'sources' => ['uk_project_code' => ['project_id, code', true, ['uk_code']]],
        'synonyms' => ['idx_project_lang' => ['project_id, lang', false, ['idx_lang']]],
        'query_rules' => ['idx_project_lang_query' => ['project_id, lang, query', false, ['idx_lang_query']]],
        'product_boosts' => ['uk_project_lang_sku' => ['project_id, lang, sku', true, ['uk_lang_sku']]],
        'redirects' => ['uk_project_lang_query' => ['project_id, lang, query', true, ['uk_lang_query']]],
        'search_logs' => ['idx_project_created' => ['project_id, created_at', false, []]],
        'click_logs' => ['idx_project_created' => ['project_id, created_at', false, []], 'idx_custom' => ['custom_result_id, created_at', false, []]],
    ];

    /** Paramètres communs à tous les projets (restent dans la table settings). */
    public const GLOBAL_SETTINGS = [
        'rate_per_minute', 'rate_per_hour', 'same_query_per_minute', 'burst_multiplier', 'violations_before_block',
        'block_minutes', 'block_bad_user_agents', 'bad_user_agents', 'ip_allowlist', 'log_retention_days',
        // Sécurité : plages d'IP bloquées, contrôle du widget, IP autorisées sur l'extranet
        'ip_block_ranges', 'widget_check', 'admin_ip_allowlist', 'blocked_display',
        // connexion à l'extranet : durée mémorisée, inactivité, « déconnecter tous les navigateurs »
        'admin_remember_days', 'admin_idle_hours', 'admin_revoked_at',
        'scheduler_last_run', 'scores_scheduled_at',
        // journée de mesure (audience, parcours) : heure de changement de la clé du jour, commune à tous les projets
        'audience_day_hour', 'audience_day_hour_next', 'audience_day_hour_at',
        // notifications : clés VAPID de l'installation (la clé privée est chiffrée avec APP_SECRET)
        'push_vapid_public', 'push_vapid_private',
        // alertes e-mail : seuils communs à tous les projets
        'alert_disabled_percent', 'alert_drop_percent', 'alert_security_per_hour', 'alert_login_per_hour', 'alert_cooldown_minutes',
        // historique des fichiers d'import (dossier var/imports commun)
        'import_archive_days',
    ];

    /** Colonnes ENUM à élargir : table => [colonne => [valeur requise, nouvelle définition]] */
    private const ENUMS = [
        'import_runs' => ['type' => ['scores', "ENUM('full','delta','scores') NOT NULL"]],
        'click_logs' => ['doc_type' => ['banner', "ENUM('product','post','banner') NOT NULL"]],
        'popins' => ['repeat_mode' => ['always', "ENUM('visit','page','always') NOT NULL DEFAULT 'visit'"]],
        'carousels' => ['source' => ['cart', "ENUM('manual','auto','similar','personal','trending','bought','viewed','cart') NOT NULL DEFAULT 'auto'"]],
    ];

    private static function indexExists(string $table, string $name): bool
    {
        return Db::value(
            'SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ? LIMIT 1',
            [$table, $name]
        ) !== null;
    }

    /** @return list<string> colonnes ajoutées ou modifiées */
    public static function run(): array
    {
        $added = [];
        foreach (self::ENUMS as $table => $cols) {
            foreach ($cols as $col => [$needle, $def]) {
                $type = (string) (Db::value(
                    'SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                    [$table, $col]
                ) ?? '');
                if ($type !== '' && !str_contains($type, "'" . $needle . "'")) {
                    Db::pdo()->exec("ALTER TABLE `$table` MODIFY `$col` $def");
                    $added[] = "$table.$col (+$needle)";
                }
            }
        }
        foreach (self::INDEXES as $table => $indexes) {
            foreach ($indexes as $name => [$cols, $unique, $old]) {
                foreach ($old as $o) {
                    if (self::indexExists($table, $o)) {
                        Db::pdo()->exec("ALTER TABLE `$table` DROP INDEX `$o`");
                    }
                }
            }
        }
        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $col => $def) {
                $exists = Db::value(
                    'SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                    [$table, $col]
                );
                if ($exists === null) {
                    Db::pdo()->exec("ALTER TABLE `$table` ADD COLUMN `$col` $def");
                    $added[] = "$table.$col";
                }
            }
        }
        foreach (self::INDEXES as $table => $indexes) {
            foreach ($indexes as $name => [$cols, $unique]) {
                if (!self::indexExists($table, $name)) {
                    Db::pdo()->exec("ALTER TABLE `$table` ADD " . ($unique ? 'UNIQUE ' : '') . "INDEX `$name` ($cols)");
                    $added[] = "$table.$name";
                }
            }
        }
        // « Boosts produits » remplacés par les règles de boost : chaque boost devient une règle « SKU » sur toutes les recherches.
        $m = \DeepFind\Rules\CustomResults::migrateQueryRules();
        if ($m > 0) {
            $added[] = $m . ' règle(s) de résultats convertie(s) en résultats personnalisés';
        }
        $rd = \DeepFind\Rules\Redirections::migrateLegacy();
        if ($rd > 0) {
            $added[] = $rd . ' redirection(s) convertie(s) au nouveau format';
        }
        $n = \DeepFind\Rules\BoostRules::migrateProductBoosts();
        if ($n > 0) {
            $added[] = $n . ' boost(s) produit converti(s) en règles de boost (lancez scores:refresh pour retirer l\'ancien bonus du score métier)';
        }
        if (in_array('search_logs.approx_results', $added, true)) {
            $n = Db::exec('UPDATE search_logs SET approx_results = results, results = 0 WHERE approx = 1 AND results > 0');
            $added[] = $n . ' recherche(s) approchante(s) recomptée(s) à 0 résultat';
        }
        $default = Project::ensureDefault();
        if ($default !== null) {
            $added[] = 'projet « prod » créé';
            // Paramètres existants : ceux qui ne sont pas communs deviennent ceux du projet par défaut
            $in = implode(',', array_fill(0, count(self::GLOBAL_SETTINGS), '?'));
            $rows = Db::all("SELECT name, value FROM settings WHERE name NOT IN ($in) AND name <> 'rules_version'", self::GLOBAL_SETTINGS);
            foreach ($rows as $r) {
                Db::exec('INSERT IGNORE INTO project_settings (project_id, name, value) VALUES (?, ?, ?)', [$default, $r['name'], $r['value']]);
            }
            if ($rows !== []) {
                $added[] = count($rows) . ' paramètre(s) rattaché(s) au projet « prod »';
            }
        }
        return $added;
    }
}
