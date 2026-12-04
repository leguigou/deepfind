<?php

declare(strict_types=1);

namespace DeepFind\Security;

use DeepFind\Config;
use DeepFind\Db;

/**
 * Sécurité › Accès à l'extranet : liste d'IP ou de plages autorisées à ouvrir l'extranet (vide = toutes).
 * Lue directement en base à chaque page de l'extranet (trafic faible) : une remise à zéro par la console
 * (php bin/console security:admin-access-reset) s'applique tout de suite, sans dépendre du cache.
 * Secours : ADMIN_IP_BYPASS=1 dans .env désactive la restriction.
 */
final class AdminAccess
{
    /** @return list<string> */
    public static function entries(): array
    {
        try {
            $raw = (string) (Db::value("SELECT value FROM settings WHERE name = 'admin_ip_allowlist'") ?? '');
        } catch (\Throwable) {
            return []; // base pas encore installée : pas de restriction
        }
        return self::parse($raw)[0];
    }

    public static function allowed(string $ip): bool
    {
        if (Config::get('ADMIN_IP_BYPASS', '') === '1') {
            return true;
        }
        $list = self::entries();
        return $list === [] || ClientIp::inList($ip, $list);
    }

    /**
     * Lecture de la saisie : une IP ou une plage par ligne (virgules acceptées), texte après « # » ignoré.
     * @return array{0:list<string>, 1:list<string>} [entrées valables, entrées refusées]
     */
    public static function parse(string $text): array
    {
        $ok = [];
        $bad = [];
        foreach (preg_split('/[\r\n,;]+/', $text) ?: [] as $line) {
            $line = trim(explode('#', $line, 2)[0]);
            if ($line === '') {
                continue;
            }
            if (str_contains($line, '/')) {
                $c = BotGuard::normalizeCidr($line);
                $c !== null ? $ok[] = $c : $bad[] = $line;
            } elseif (filter_var($line, FILTER_VALIDATE_IP)) {
                $ok[] = $line;
            } else {
                $bad[] = $line;
            }
        }
        return [array_values(array_unique($ok)), $bad];
    }
}
