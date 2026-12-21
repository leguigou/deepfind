<?php

declare(strict_types=1);

namespace DeepFind\Admin;

use DeepFind\Logging\Audience;
use DeepFind\Logging\Consent;
use DeepFind\Settings;

/** Analyse › Audience : statistiques globales quotidiennes (anonymes) ; réglages de la mesure dans Paramètres › Mesure d'audience. */
final class AudienceController
{
    public const PERIODS = [1 => 'Aujourd\'hui', 7 => '7 jours', 30 => '30 jours', 90 => '90 jours', 365 => '12 mois'];

    /** Période personnalisée : 2 ans au plus. */
    public const MAX_CUSTOM_DAYS = 731;

    public function index(): void
    {
        $p = $this->period();
        $days = $p['days'];
        [$from, $to] = [$p['from'], $p['to']];
        View::render('audience', [
            'active' => 'audience', 'days' => $days, 'from' => $from, 'to' => $to, 'custom' => $p['custom'], 'periodQuery' => $p['query'],
            'data' => Audience::summary($from, $to),
            'today' => Audience::measureDay(),
            'dayHour' => Audience::dayHour(),
            'terms' => Audience::topTerms($from, $to),
            'notCarted' => Audience::clickedNotCarted($from, $to),
            'topCarted' => Audience::topCarted($from, $to),
            'hasCommerce' => Audience::hasCommerce($from, $to),
            'proxy' => \DeepFind\Security\ClientIp::proxyWarning(\DeepFind\Store\Store::get()),
            'consentCfg' => Consent::widgetConfig(),
        ], 'Audience');
    }

    /** Paramètres › Mesure d'audience : formulaire des réglages (enregistré par settings()). */
    public function settingsPage(): void
    {
        View::render('audience_settings', [
            'active' => 'audience_settings',
            'enabled' => Audience::enabled(),
            'tracks' => array_map(static fn ($k) => Settings::int('audience_' . $k) === 1, array_combine(array_keys(Audience::KINDS), array_keys(Audience::KINDS))),
            'pages' => Settings::get('audience_pages'),
            'paths' => Settings::get('audience_paths'),
            'pathsHome' => Settings::int('audience_paths_home') === 1,
            'dayHour' => Audience::dayHour(),
            'dayHourNext' => Settings::get('audience_day_hour_next') !== '' ? ['hour' => Settings::int('audience_day_hour_next'), 'at' => Settings::int('audience_day_hour_at')] : null,
            'datalayer' => Settings::int('audience_datalayer') === 1,
            'fpExtra' => Audience::fingerprintExtraOn(),
            'journeys' => Settings::int('journeys_enabled') === 1,
            'consentSet' => ['cookie' => (string) Settings::get('consent_cookie'), 'type' => Consent::type(), 'value' => (string) Settings::get('consent_value'),
                'key' => (string) Settings::get('consent_key'), 'ignore' => (string) Settings::get('consent_ignore')],
        ], 'Mesure d\'audience');
    }

    public function settings(): void
    {
        Settings::set('audience_enabled', isset($_POST['enabled']) ? '1' : '0');
        foreach (array_keys(Audience::KINDS) as $k) {
            Settings::set('audience_' . $k, isset($_POST[$k]) ? '1' : '0');
        }
        $pages = (string) ($_POST['pages'] ?? 'all');
        $pages = isset(Audience::PAGES[$pages]) ? $pages : 'all';
        $paths = Audience::paths((string) ($_POST['paths'] ?? ''));
        if ($pages === 'paths' && $paths === [] && !isset($_POST['paths_home'])) {
            Auth::flash('error', 'Pages choisies : indiquez au moins un début d\'adresse (ex. /fr/plongee), ou cochez la page d\'accueil.');
            App::back('/admin/settings/audience');
            return;
        }
        Settings::set('audience_pages', $pages);
        Settings::set('audience_paths', implode("\n", $paths));
        Settings::set('audience_paths_home', isset($_POST['paths_home']) ? '1' : '0');
        Settings::set('audience_datalayer', isset($_POST['datalayer']) ? '1' : '0');
        Settings::set('audience_fp_extra', isset($_POST['fp_extra']) ? '1' : '0');
        Settings::set('journeys_enabled', isset($_POST['journeys']) ? '1' : '0');
        if (isset($_POST['consent_cookie'])) {
            $cookie = trim((string) $_POST['consent_cookie']);
            if ($cookie !== '' && !Consent::validCookieName($cookie)) {
                Auth::flash('error', 'Nom du cookie de consentement invalide : lettres, chiffres et - _ . seulement, sans espace (ex. axeptio_cookies).');
                App::back('/admin/settings/audience');
                return;
            }
            $type = (string) ($_POST['consent_type'] ?? 'json');
            Settings::set('consent_cookie', $cookie);
            Settings::set('consent_type', isset(Consent::TYPES[$type]) ? $type : 'json');
            Settings::set('consent_value', mb_substr(trim((string) ($_POST['consent_value'] ?? '')), 0, 200, 'UTF-8'));
            Settings::set('consent_key', mb_substr(trim((string) ($_POST['consent_key'] ?? '')), 0, 100, 'UTF-8'));
            Settings::set('consent_ignore', mb_substr(trim((string) ($_POST['consent_ignore'] ?? '')), 0, 20, 'UTF-8'));
        }
        $msg = 'Réglages de la mesure d\'audience enregistrés (pris en compte sur le site sous 5 minutes).';
        if (isset($_POST['day_hour']) && is_numeric($_POST['day_hour'])) {
            $at = Audience::scheduleDayHour((int) $_POST['day_hour']);
            if ($at !== null) {
                $msg .= ' Nouvelle heure de changement de la clé appliquée à la prochaine bascule, le ' . date('d/m/Y à H:i', $at) . '.';
            }
        }
        Auth::flash('ok', $msg);
        App::back('/admin/settings/audience');
    }

    /** Export CSV jour par jour (une ligne par jour et par appareil). Aucune donnée personnelle : totaux uniquement. */
    public function export(): void
    {
        ['from' => $from, 'to' => $to] = $this->period();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="audience-' . $from . '-' . $to . '.csv"');
        $out = fopen('php://output', 'wb');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['jour', 'appareil', 'visiteurs', 'pages_vues', 'visiteurs_ayant_cherche', 'recherches', 'visiteurs_ayant_clique', 'clics',
            'visiteurs_1_recherche', 'visiteurs_2_3_recherches', 'visiteurs_4_recherches_et_plus', 'visiteurs_barre_ouverte', 'visiteurs_fermeture_sans_clic',
            'visiteurs_recherche_sans_resultat', 'visiteurs_partis_apres_sans_resultat', 'visiteurs_clic_carrousel', 'visiteurs_ajout_panier', 'acheteurs',
            'commandes', 'chiffre_affaires_centimes', 'paniers_sans_commande', 'chercheurs_ajout_panier', 'chercheurs_acheteurs', 'chercheurs_commandes',
            'chercheurs_chiffre_affaires_centimes', 'chercheurs_paniers_sans_commande', 'cookies_acceptes', 'cookies_partiels', 'cookies_refuses',
            'cookies_sans_reponse'], ';', '"', '');
        foreach (Audience::series($from, $to) as $day => $byDevice) {
            foreach (Audience::DEVICES as $dev => $label) {
                if (!isset($byDevice[$dev])) {
                    continue;
                }
                $m = $byDevice[$dev];
                fputcsv($out, [$day, $label, ...array_map(static fn ($k) => $m[$k] ?? 0, Audience::METRICS)], ';', '"', '');
            }
        }
        fclose($out);
    }

    /** Export CSV des produits les plus mis au panier (1 000 au plus). Totaux par produit, aucune donnée personnelle. */
    public function exportCarted(): void
    {
        ['from' => $from, 'to' => $to] = $this->period();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="produits-mis-au-panier-' . $from . '-' . $to . '.csv"');
        $out = fopen('php://output', 'wb');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['produit_id', 'nom', 'ajouts_panier', 'ajouts_panier_apres_clic_deepfind', 'clics_deepfind', 'commandes', 'chiffre_affaires'], ';', '"', '');
        foreach (Audience::topCarted($from, $to, 1000) as $r) {
            fputcsv($out, array_map(static fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v, [
                $r['product_id'], $r['name'], $r['carts'], $r['carts_df'], $r['clicks'], $r['orders'], number_format($r['revenue'] / 100, 2, ',', ''),
            ]), ';', '"', '');
        }
        fclose($out);
    }

    /**
     * Période affichée : un bouton (7 jours… 12 mois, jusqu'à aujourd'hui inclus) ou des dates choisies (from / to).
     * Dates personnalisées : remises dans l'ordre, jamais après aujourd'hui, 2 ans au plus.
     * @return array{days:int, from:string, to:string, custom:bool, query:array<string,string|int>}
     */
    public static function period(?array $in = null): array
    {
        $remember = $in === null && !headers_sent();
        $in ??= $_GET + $_POST;
        $today = Audience::measureDay(); // journée de mesure en cours (heure de changement de la clé, 4 h par défaut)
        $valid = static fn ($d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && checkdate((int) substr($d, 5, 2), (int) substr($d, 8, 2), (int) substr($d, 0, 4));
        $from = $in['from'] ?? null;
        $to = $in['to'] ?? null;
        if ($valid($from) && $valid($to)) {
            if ($from > $to) {
                [$from, $to] = [$to, $from];
            }
            $to = min($to, $today);
            $from = min($from, $to);
            $min = date('Y-m-d', strtotime($to . ' -' . (self::MAX_CUSTOM_DAYS - 1) . ' days'));
            $from = max($from, $min);
            return ['days' => 0, 'from' => $from, 'to' => $to, 'custom' => true, 'query' => ['from' => $from, 'to' => $to]];
        }
        // Bouton choisi : gardé en mémoire (cookie de l'extranet) pour les visites suivantes de la page
        $allowed = array_map('strval', array_keys(self::PERIODS));
        $asked = isset($in['days']) && is_scalar($in['days']) ? (string) (int) $in['days'] : null;
        $d = (int) ($remember ? Auth::pref('audience_days', $allowed, '30', $asked) : ($asked ?? 30));
        $d = isset(self::PERIODS[$d]) ? $d : 30;
        return ['days' => $d, 'from' => date('Y-m-d', strtotime($today . ' -' . ($d - 1) . ' days')), 'to' => $today, 'custom' => false, 'query' => ['days' => $d]];
    }
}
