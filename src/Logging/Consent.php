<?php

declare(strict_types=1);

namespace DeepFind\Logging;

use DeepFind\Db;
use DeepFind\Settings;
use DeepFind\Store\Store;

/**
 * Consentement du visiteur, lu par le widget dans le cookie du bandeau du site (Axeptio, Didomi, CookieYes…).
 *
 * Réglage (Paramètres › Mesure d'audience) : nom du cookie et façon de le lire.
 *   - json     : liste de services « nom: vrai/faux » (Axeptio : axeptio_cookies) ; clés ignorées si elles commencent par
 *                le préfixe choisi ($$ : informations techniques d'Axeptio) ; choix inachevé ($$completed faux) = sans réponse ;
 *   - exists   : cookie présent = accepté ;
 *   - equals   : valeur du cookie égale au texte = accepté, autre valeur = refusé ;
 *   - contains : valeur du cookie contient le texte = accepté, sinon refusé.
 *   Cookie absent : sans réponse.
 *
 * Statut global envoyé par le widget (aucun détail service par service) : a accepté (tout), p partiel, r refusé (tout), u sans réponse.
 * Accord pour DeepFind (historique gardé dans le navigateur) : le service choisi (ex. « DeepFind ») est à vrai ; sans service
 * choisi : statut « accepté ».
 *
 * Gardé : le statut du visiteur pour la journée (audience_visitors, puis totaux quotidiens) et sur son parcours ; rien d'autre.
 */
final class Consent
{
    public const TYPES = [
        'json' => 'Liste de services (JSON, ex. Axeptio)',
        'exists' => 'Le cookie existe',
        'equals' => 'La valeur du cookie est égale à',
        'contains' => 'La valeur du cookie contient',
    ];

    public const STATUSES = ['a' => 'Accepté', 'p' => 'Partiel', 'r' => 'Refusé', 'u' => 'Sans réponse'];

    /** Nom de cookie accepté (caractères autorisés par la norme des cookies). */
    public static function validCookieName(string $name): bool
    {
        return $name !== '' && strlen($name) <= 100 && preg_match('/^[A-Za-z0-9!#$%&\'*+\-.^_`|~]+$/', $name) === 1;
    }

    public static function cookie(): string
    {
        $c = trim((string) Settings::get('consent_cookie'));
        return self::validCookieName($c) ? $c : '';
    }

    public static function on(): bool
    {
        return self::cookie() !== '';
    }

    public static function type(): string
    {
        $t = (string) Settings::get('consent_type');
        return isset(self::TYPES[$t]) ? $t : 'json';
    }

    /** Réglage transmis au widget (null : pas de cookie de consentement configuré). */
    public static function widgetConfig(): ?array
    {
        if (!self::on()) {
            return null;
        }
        return [
            'cookie' => self::cookie(), 'type' => self::type(),
            'value' => mb_substr((string) Settings::get('consent_value'), 0, 200, 'UTF-8'),
            'key' => mb_substr((string) Settings::get('consent_key'), 0, 100, 'UTF-8'),
            'ignore' => mb_substr((string) Settings::get('consent_ignore'), 0, 20, 'UTF-8'),
        ];
    }

    public static function valid(string $s): bool
    {
        return isset(self::STATUSES[$s]);
    }

    /**
     * Statut du visiteur pour la journée (le dernier connu) : compteur de la journée, parcours, et mémoire (parcours créé plus tard).
     */
    public static function record(string $vhash, string $day, string $device, string $status): void
    {
        if ($vhash === '' || !self::valid($status) || !self::on()) {
            return;
        }
        $store = Store::get();
        $key = 'cs:' . \DeepFind\Project::id() . ':' . $day . ':' . $vhash;
        if ($store->get($key) === $status) {
            return;
        }
        $store->set($key, $status, 30 * 3600);
        if (Audience::enabled()) {
            Db::exec('INSERT INTO audience_visitors (project_id, day, vhash, device, consent) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE consent = VALUES(consent)',
                [\DeepFind\Project::id(), $day, $vhash, isset(Audience::DEVICES[$device]) ? $device : 'desktop', $status]);
        }
        Db::exec('UPDATE journeys SET consent = ? WHERE project_id = ? AND day = ? AND vhash = ?', [$status, \DeepFind\Project::id(), $day, $vhash]);
    }

    /** Statut connu du visiteur aujourd'hui ('' : inconnu). */
    public static function current(string $vhash, string $day): string
    {
        $v = Store::get()->get('cs:' . \DeepFind\Project::id() . ':' . $day . ':' . $vhash);
        return is_string($v) && self::valid($v) ? $v : '';
    }
}
