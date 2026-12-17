<?php

declare(strict_types=1);

namespace DeepFind\Widget;

use DeepFind\Logging\Audience;
use DeepFind\Settings;
use DeepFind\Store\KvStore;

/**
 * Dernières recherches du visiteur gardées côté serveur (réglage « Empreinte du jour ») : rien n'est écrit dans son navigateur.
 * Le visiteur est reconnu par l'empreinte du jour (adresse IP + navigateur, clé qui change chaque jour) : ses recherches
 * ne lui sont reproposées que le jour même, puis elles disparaissent (mémoire du serveur, jamais en base).
 * Approximatif : deux personnes derrière la même adresse avec le même navigateur partagent la même liste.
 */
final class RecentSearches
{
    public const MAX = 10;
    /** Saisie en cours (« pal » puis « palme ») : remplacée si la suivante arrive dans ce délai. */
    public const MERGE_SECONDS = 15;

    public const STORES = [
        'browser' => 'Navigateur du visiteur',
        'server' => 'Empreinte du jour, côté serveur',
    ];

    /** Où sont gardées les dernières recherches : 'browser' (par défaut) ou 'server'. */
    public static function store(): string
    {
        $v = Settings::get('widget_focus_recent_store');
        return isset(self::STORES[$v]) ? $v : 'browser';
    }

    /** Mode serveur actif et dernières recherches affichées (pastilles ou bloc de la colonne de gauche). */
    public static function serverOn(): bool
    {
        if (self::store() !== 'server') {
            return false;
        }
        $cfg = Suggest::widgetConfig();
        return is_array($cfg) && !empty($cfg['recent']);
    }

    private static function key(string $ip, string $ua): string
    {
        $day = Audience::measureDay();
        return 'rs:' . \DeepFind\Project::id() . ':' . $day . ':' . Audience::visitorHash($ip, $ua, $day);
    }

    /** Recherche gardée ? Comme dans le navigateur : 60 caractères au plus, rien qui ressemble à un e-mail ou à un numéro. */
    public static function clean(string $q): string
    {
        $q = trim((string) preg_replace('/\s+/u', ' ', $q));
        $q = mb_substr($q, 0, 60, 'UTF-8');
        return $q === '' || str_contains($q, '@') || preg_match('/\d{6,}/', $q) ? '' : $q;
    }

    /** @return list<string> */
    public static function get(KvStore $store, string $ip, string $ua): array
    {
        if ($ip === '') {
            return [];
        }
        $v = $store->get(self::key($ip, $ua));
        return is_array($v) && is_array($v['l'] ?? null) ? array_values(array_filter($v['l'], 'is_string')) : [];
    }

    /** Recherche avec des résultats : en tête de liste (la saisie en cours remplace l'entrée précédente). */
    public static function add(KvStore $store, string $ip, string $ua, string $q, ?int $now = null): void
    {
        $q = self::clean($q);
        if ($q === '' || $ip === '') {
            return;
        }
        $now ??= time();
        $key = self::key($ip, $ua);
        $v = $store->get($key);
        $list = is_array($v) && is_array($v['l'] ?? null) ? $v['l'] : [];
        $prev = is_array($v) ? (string) ($v['p'] ?? '') : '';
        $low = mb_strtolower($q, 'UTF-8');
        $prevLow = mb_strtolower($prev, 'UTF-8');
        if ($prev !== '' && $now - (int) ($v['t'] ?? 0) < self::MERGE_SECONDS && (str_starts_with($low, $prevLow) || str_starts_with($prevLow, $low))) {
            $list = array_filter($list, static fn ($x) => mb_strtolower((string) $x, 'UTF-8') !== $prevLow);
        }
        $list = array_filter($list, static fn ($x) => mb_strtolower((string) $x, 'UTF-8') !== $low);
        array_unshift($list, $q);
        $store->set($key, ['l' => array_slice(array_values($list), 0, self::MAX), 'p' => $q, 't' => $now], 26 * 3600);
    }

    /** Retire une recherche ($q), ou toutes ($q = null : « Tout effacer »). */
    public static function remove(KvStore $store, string $ip, string $ua, ?string $q): void
    {
        if ($ip === '') {
            return;
        }
        $key = self::key($ip, $ua);
        if ($q === null) {
            $store->delete($key);
            return;
        }
        $v = $store->get($key);
        if (!is_array($v) || !is_array($v['l'] ?? null)) {
            return;
        }
        $low = mb_strtolower(trim($q), 'UTF-8');
        $v['l'] = array_values(array_filter($v['l'], static fn ($x) => mb_strtolower((string) $x, 'UTF-8') !== $low));
        $v['p'] = '';
        $store->set($key, $v, 26 * 3600);
    }
}
