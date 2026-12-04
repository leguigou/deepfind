<?php

declare(strict_types=1);

namespace DeepFind\Security;

use DeepFind\Config;
use DeepFind\Settings;
use DeepFind\Store\KvStore;

/**
 * Vérifie que les appels à l'API viennent bien du widget chargé sur le site.
 *
 * La configuration (/config) renvoie un jeton signé « vt » (date + signature HMAC avec APP_SECRET, valable 24 h) ;
 * le widget le renvoie dans l'adresse de chaque appel. Un robot qui appelle directement l'API de recherche
 * sans passer par la configuration n'a pas de jeton valable.
 *
 * Modes (paramètre commun widget_check) : off (aucun contrôle), observe (compte seulement), block (refus 403).
 * Les compteurs du jour sont en mémoire (APCu/Redis) : aucune écriture en base par requête.
 * Ce contrôle écarte les robots simples ; un robot qui imite le widget (lit la configuration puis réutilise le jeton)
 * reste soumis aux limites de vitesse et aux blocages d'IP.
 */
final class WidgetCheck
{
    public const MODES = ['off', 'observe', 'block'];
    /** Durée de validité d'un jeton (s) : largement au-dessus du cache de configuration du widget (5 min) */
    public const TTL = 86400;
    /** Statuts comptés : valide, absent, invalide (signature fausse ou jeton expiré), sans provenance (ni Origin ni Referer) */
    public const STATUSES = ['valid', 'missing', 'invalid', 'no_origin'];

    public static function mode(): string
    {
        $m = Settings::get('widget_check');
        return in_array($m, self::MODES, true) ? $m : 'observe';
    }

    public static function issue(string $publicKey, ?int $ts = null): string
    {
        $ts ??= time();
        return $ts . '.' . self::sign($publicKey, $ts);
    }

    /** @return 'valid'|'missing'|'invalid' */
    public static function verify(string $publicKey, string $token, ?int $now = null): string
    {
        if ($token === '') {
            return 'missing';
        }
        if (!preg_match('/^(\d{9,11})\.([a-f0-9]{24})$/', $token, $m)) {
            return 'invalid';
        }
        $now ??= time();
        $ts = (int) $m[1];
        // tolérance de 5 min pour une horloge en avance
        if ($ts > $now + 300 || $ts < $now - self::TTL) {
            return 'invalid';
        }
        return hash_equals(self::sign($publicKey, $ts), $m[2]) ? 'valid' : 'invalid';
    }

    /**
     * Contrôle d'un appel : compte le résultat du jour et indique s'il faut refuser (mode block).
     * @return bool true = refuser l'appel
     */
    public static function check(KvStore $store, string $publicKey, string $token, array $server): bool
    {
        $mode = self::mode();
        if ($mode === 'off') {
            return false;
        }
        $status = self::verify($publicKey, $token);
        self::count($store, $status);
        if (($server['HTTP_ORIGIN'] ?? '') === '' && ($server['HTTP_REFERER'] ?? '') === '') {
            self::count($store, 'no_origin');
        }
        return $mode === 'block' && $status !== 'valid';
    }

    /** @return array<string,int> compteurs du jour (ou de la date Y-m-d donnée) */
    public static function counters(KvStore $store, ?string $day = null): array
    {
        $day ??= date('Ymd');
        $out = [];
        foreach (self::STATUSES as $s) {
            $out[$s] = (int) ($store->get('wck:' . $s . ':' . $day) ?? 0);
        }
        return $out;
    }

    private static function count(KvStore $store, string $status): void
    {
        $store->incr('wck:' . $status . ':' . date('Ymd'), 3 * 86400);
    }

    private static function sign(string $publicKey, int $ts): string
    {
        return substr(hash_hmac('sha256', 'vt|' . $publicKey . '|' . $ts, (string) Config::get('APP_SECRET', 'change-me')), 0, 24);
    }
}
