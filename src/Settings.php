<?php

declare(strict_types=1);

namespace DeepFind;

use DeepFind\Store\Store;

/**
 * Paramètres modifiables depuis l'extranet (table settings). Valeurs par défaut ci-dessous.
 */
final class Settings
{
    public const DEFAULTS = [
        // Anti-robots
        'rate_per_minute' => '90',
        'rate_per_hour' => '1500',
        'same_query_per_minute' => '15',
        'burst_multiplier' => '5',
        'violations_before_block' => '3',
        'block_minutes' => '60',
        'block_bad_user_agents' => '1',
        'bad_user_agents' => 'bot|crawl|spider|slurp|curl|wget|python|scrapy|httpclient|go-http|java/|libwww|okhttp|axios|node-fetch|headless|phantomjs|selenium|puppeteer|playwright',
        'ip_allowlist' => '',
        // Sécurité : plages d'IP bloquées (JSON), contrôle du widget (off | observe | block), IP autorisées sur l'extranet (vide = toutes)
        'ip_block_ranges' => '[]',
        'widget_check' => 'observe',
        'admin_ip_allowlist' => '',
        // visiteur bloqué par la sécurité : message (texte « blocked » du widget, modifiable) ou native (widget retiré, recherche du site)
        'blocked_display' => 'message',
        // Classement métier (biz_score, recalculé à chaque import)
        'w_stock' => '30',
        'w_margin' => '20',
        'w_popularity' => '30',
        'w_new' => '10',
        'w_manual_boost' => '5',
        'popularity_ref' => '100',
        'new_days' => '45',
        'out_of_stock_last' => '1',
        'biz_importance' => 'low',
        'matching_mode' => 'exact_then_approx',
        'min_relevance' => '0',
        'attribute_first' => '0',
        'name_position_weight' => '0.5',
        'rerank_window' => '100',
        'w_clicks' => '20',
        'clicks_ref' => '50',
        'scores_nightly' => '1',
        'scores_cron' => '30 4 * * *',
        'searchable_fields' => '',
        // Recherche
        'posts_limit' => '4',
        'max_limit' => '48',
        'cache_ttl' => '30',
        'facet_values_limit' => '30',
        // Journaux
        'log_searches' => '1',
        // Mesure d'audience (réglée dans Paramètres › Mesure d'audience)
        'audience_enabled' => '1',
        'audience_pageviews' => '1',
        'audience_searches' => '1',
        'audience_clicks' => '1',
        'audience_pages' => 'all',
        'audience_paths' => '',
        'audience_paths_home' => '0',
        // parcours d'achat : ajouts au panier et commandes (événements du site ou dataLayer GA4 lu par le widget)
        'audience_commerce' => '1',
        'audience_datalayer' => '1',
        // heure de changement de la clé du jour (heure de Paris) ; changement programmé : appliqué à la bascule suivante
        'audience_day_hour' => '4',
        'audience_day_hour_next' => '',
        'audience_day_hour_at' => '0',
        // Analyse › Parcours : chronologie des visiteurs qui cherchent (désactivé tant que le DPO n'a pas validé)
        'journeys_enabled' => '0',
        // consentement lu par le widget dans le cookie du bandeau du site (Paramètres › Mesure d'audience) : vide = non mesuré
        'consent_cookie' => '',
        'consent_type' => 'json',
        'consent_value' => '',
        'consent_key' => '',
        'consent_ignore' => '$$',
        'widget_enter_submit' => '1',
        // touche Entrée : results (page de résultats du site), stay (fenêtre DeepFind), layer (autre layer, ici ou sur la page de résultats)
        // vide = d'après widget_enter_submit (réglage antérieur)
        'widget_enter_action' => '',
        'widget_enter_layer' => '',
        'widget_enter_where' => 'here',
        // adresse de la page de résultats du site (la recherche est ajoutée à la fin) ; data-results-url du code du site prioritaire
        'widget_results_url' => '',
        // bouton « Tout voir » : results (page de résultats du site), enter (comme la touche Entrée), hidden (masqué)
        'widget_see_all' => 'results',
        'widget_block_native' => '1',
        'widget_hover_image' => '1',
        // clic dans le champ de recherche vide : recherches populaires (off | auto | list) ; N premiers produits (0 = aucun), ordre, en stock
        'widget_focus_queries' => 'off',
        'widget_focus_queries_count' => '6',
        'widget_focus_queries_list' => '',
        'widget_focus_count' => '0',
        'widget_focus_sort' => 'relevance',
        'widget_focus_in_stock' => '1',
        // conditions sur les produits proposés ({match_all, conditions}, comme les carrousels) ; critères des recherches automatiques
        'widget_focus_rule' => '',
        // produits suivants chargés au défilement (comme les résultats), jusqu'à un total maximum
        'widget_focus_more' => '0',
        'widget_focus_max' => '96',
        // affichage des produits proposés (grid | slider) ; filtre par page appliqué selon l'adresse visitée
        'widget_focus_display' => 'grid',
        'widget_focus_page_rule' => '0',
        // colonne de gauche (blocs dans l'ordre, JSON : Suggest::sideConfig)
        'widget_focus_side' => '',
        'widget_focus_queries_days' => '30',
        'widget_focus_queries_min' => '3',
        'widget_focus_queries_exclude' => '',
        'widget_focus_recent_top' => '0',
        // Notifications (Paramètres › Notifications) : invitation à s'abonner et réglages de l'envoi
        'push_enabled' => '0',
        'push_form' => 'banner_bottom',
        'push_devices' => 'phone',
        'push_exclude_ios' => '1',
        'push_delay' => '8',
        'push_min_pages' => '1',
        'push_exclude_paths' => "/checkout\n/customer\n/paiement",
        'push_title' => 'Ne ratez aucune bonne affaire',
        'push_text' => 'Recevez nos promotions et les retours en stock directement sur votre téléphone.',
        'push_accept' => 'Oui, me prévenir',
        'push_later' => 'Plus tard',
        'push_thanks' => 'C\'est noté ! Vous recevrez nos prochaines alertes.',
        'push_image' => '',
        'push_icon' => '',
        'push_color_bg' => '#ffffff',
        'push_color_text' => '#1f2937',
        'push_color_button' => '#e11d48',
        'push_css' => '',
        'push_remember_days' => '14',
        'push_selector' => '',
        'push_position' => 'right',
        // cloche : cachée une fois le visiteur abonné (sinon gardée, avec « Ne plus les recevoir »)
        'push_bell_hide' => '1',
        'push_sw_path' => '/sw.js',
        'push_vapid_public' => '',
        'push_vapid_private' => '',
        // seuil de livraison offerte (€, 0 = aucun) : carrousels « page panier » (le site peut aussi l'indiquer)
        'free_shipping_threshold' => '0',
        // carrousels personnalisés : off | consent (après consentement du visiteur, transmis par le site) | day (à la journée sans
        // consentement, côté serveur ; prolongé dans le navigateur avec consentement) | always
        'carousel_personal' => 'consent',
        // durée de l'historique des carrousels personnalisés dans le navigateur du visiteur (jours, 1 à 90)
        'carousel_history_days' => '30',
        'log_retention_days' => '90',
        // Import
        'max_drop_percent' => '20',
        'import_archive_days' => '5',
        'alert_disabled_percent' => '10',
        'alert_drop_percent' => '10',
        'alert_security_per_hour' => '500',
        'alert_login_per_hour' => '10',
        'alert_cooldown_minutes' => '60',
    ];

    /** Paramètres marche/arrêt (affichés sous forme d'interrupteur) */
    public const BOOLEANS = ['block_bad_user_agents', 'out_of_stock_last', 'log_searches', 'attribute_first', 'scores_nightly', 'widget_enter_submit', 'widget_block_native', 'widget_hover_image'];

    public const LABELS = [
        'rate_per_minute' => 'Requêtes max. par IP et par minute',
        'rate_per_hour' => 'Requêtes max. par IP et par heure',
        'same_query_per_minute' => 'Même requête max. par IP et par minute',
        'burst_multiplier' => 'Blocage immédiat si la limite/minute est dépassée × N',
        'violations_before_block' => 'Minutes en dépassement (sur 1 h) avant blocage auto',
        'block_minutes' => 'Durée du blocage automatique (minutes)',
        'block_bad_user_agents' => 'Refuser les user-agents de robots',
        'bad_user_agents' => 'Motifs de user-agents refusés (regex, séparés par |)',
        'ip_allowlist' => 'IP jamais limitées (séparées par des virgules, plages acceptées : 203.0.113.0/24)',
        'w_stock' => 'Poids : en stock',
        'w_margin' => 'Poids : rentabilité (marge 0 à 1)',
        'w_popularity' => 'Poids : popularité (ventes 30 j)',
        'w_new' => 'Poids : nouveauté',
        'w_manual_boost' => 'Poids : par point de boost manuel',
        'popularity_ref' => 'Ventes 30 j considérées comme « max » de popularité',
        'new_days' => 'Un produit est « nouveau » pendant N jours',
        'out_of_stock_last' => 'Ruptures en fin de liste',
        'searchable_fields' => 'Ordre des champs cherchables',
        'matching_mode' => 'Correspondance des mots',
        'min_relevance' => 'Pertinence minimum',
        'attribute_first' => 'Priorité au champ où le mot est trouvé',
        'name_position_weight' => 'Bonus « mot au début du nom »',
        'rerank_window' => 'Résultats réordonnés',
        'biz_importance' => 'Importance du score métier',
        'w_clicks' => 'Poids : clics dans la recherche',
        'clicks_ref' => 'Clics 30 j considérés comme « max »',
        'scores_nightly' => 'Recalcul des scores chaque nuit',
        'scores_cron' => 'Horaire du recalcul des scores',
        'posts_limit' => 'Nombre d\'articles de blog affichés',
        'max_limit' => 'Produits max. par page',
        'cache_ttl' => 'Cache des réponses (secondes, 0 = désactivé)',
        'facet_values_limit' => 'Valeurs max. par filtre',
        'log_searches' => 'Journaliser les recherches',
        'widget_enter_submit' => 'Touche Entrée : ouvrir la page de résultats du site (sinon, seule la fenêtre de recherche DeepFind reste affichée)',
        'widget_enter_action' => 'Touche Entrée',
        'widget_results_url' => 'Adresse de la page de résultats du site',
        'widget_focus_queries' => 'Clic dans le champ de recherche vide',
        'widget_hover_image' => 'Changer d\'image au survol d\'un produit (affiche sa deuxième photo quand la souris passe dessus)',
        'widget_block_native' => 'Bloquer l\'autocomplétion d\'origine du site au clic et à la saisie dans le champ de recherche (évite que deux fenêtres s\'ouvrent)',
        'carousel_personal' => 'Carrousels personnalisés (historique du visiteur)',
        'free_shipping_threshold' => 'Livraison offerte à partir de',
        'log_retention_days' => 'Conservation des journaux',
        'max_drop_percent' => 'Bloquer l\'import si le catalogue baisse de plus de',
        'import_archive_days' => 'Garder les fichiers d\'import',
    ];

    /** Explication affichée sous l'intitulé (Paramètres). */
    public const HELP = [
        'free_shipping_threshold' => 'Message « plus que X € pour la livraison offerte » et choix des produits des carrousels « page panier ». 0 = aucun seuil.',
        'log_searches' => 'Recherches tapées, clics et filtres : nécessaires aux statistiques et aux recherches populaires.',
        'log_retention_days' => 'Recherches, clics et journal de sécurité plus anciens supprimés chaque nuit.',
        'import_archive_days' => 'Fichier reçu et liste des produits de chaque import, à consulter, télécharger ou comparer dans Historique des imports (0 = ne rien garder, 90 au plus).',
        'max_drop_percent' => 'Garde-fou : le catalogue en ligne reste inchangé si un import complet contient beaucoup moins de produits vendables.',
    ];

    /** @var array<string,string>|null */
    private static ?array $cache = null;

    /** @return array<string,string> */
    public static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $store = Store::get();
        $pid = Project::id();
        $key = 'settings:' . $pid . ':' . CacheVersion::get();
        $cached = PHP_SAPI === 'cli' ? null : $store->get($key);
        if (!is_array($cached)) {
            $cached = self::DEFAULTS;
            // Paramètres communs (anti-robots…) puis paramètres du projet courant
            foreach (Db::all('SELECT name, value FROM settings') as $row) {
                if (self::isGlobal($row['name'])) {
                    $cached[$row['name']] = (string) $row['value'];
                }
            }
            foreach (Db::all('SELECT name, value FROM project_settings WHERE project_id = ?', [$pid]) as $row) {
                if (!self::isGlobal($row['name'])) {
                    $cached[$row['name']] = (string) $row['value'];
                }
            }
            if (PHP_SAPI !== 'cli') {
                $store->set($key, $cached, 60);
            }
        }
        return self::$cache = $cached;
    }

    /** Paramètre commun à tous les projets (protection anti-robots, durée de conservation, état du planificateur). */
    public static function isGlobal(string $name): bool
    {
        return in_array($name, Migrations::GLOBAL_SETTINGS, true);
    }

    /** @return array<string,string> paramètres propres au projet (pour la copie entre projets) */
    public static function projectValues(int $projectId): array
    {
        $out = [];
        foreach (Db::all('SELECT name, value FROM project_settings WHERE project_id = ?', [$projectId]) as $r) {
            if (!self::isGlobal($r['name'])) {
                $out[$r['name']] = (string) $r['value'];
            }
        }
        return $out;
    }

    public static function reset(): void
    {
        self::$cache = null;
    }

    public static function get(string $name): string
    {
        return self::all()[$name] ?? self::DEFAULTS[$name] ?? '';
    }

    /** Touche Entrée : results, stay ou layer (réglage antérieur « widget_enter_submit » si rien n'est choisi). */
    public static function enterAction(): string
    {
        $a = self::get('widget_enter_action');
        return in_array($a, ['results', 'stay', 'layer'], true) ? $a : (self::int('widget_enter_submit') === 1 ? 'results' : 'stay');
    }

    public static function int(string $name): int
    {
        return (int) self::get($name);
    }

    public static function float(string $name): float
    {
        return (float) self::get($name);
    }

    public static function set(string $name, string $value): void
    {
        if (self::isGlobal($name)) {
            Db::exec('INSERT INTO settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = ?', [$name, $value, $value]);
            self::$cache = null;
            // Paramètre commun : tous les projets relisent leurs paramètres
            foreach (array_keys(Project::all()) as $pid) {
                CacheVersion::bump($pid);
            }
            return;
        }
        Db::exec(
            'INSERT INTO project_settings (project_id, name, value) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE value = ?',
            [Project::id(), $name, $value, $value]
        );
        self::flush();
    }

    /** Valeur JSON stockée (ex. libellés d'attributs découverts à l'import). */
    public static function json(string $name): array
    {
        $v = json_decode(self::get($name) ?: '[]', true);
        return is_array($v) ? $v : [];
    }

    public static function flush(): void
    {
        self::$cache = null;
        // Nouvelle version : les paramètres et les réponses en cache sont relus immédiatement partout.
        CacheVersion::bump();
    }
}
