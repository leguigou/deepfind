<?php

declare(strict_types=1);

namespace DeepFind\Admin;

use DeepFind\Config;
use DeepFind\Security\ClientIp;
use DeepFind\Store\MysqlStore;
use DeepFind\Store\Store;

/**
 * Accès à l'extranet par jeton unique (ADMIN_TOKEN du .env). Pas de gestion d'utilisateurs en V1.
 */
final class Auth
{
    private const IDLE = 7200;
    private const REMEMBER_TTL = 10 * 86400;
    private const REMEMBER_COOKIE = 'DFADMIN_REMEMBER';
    private const MAX_ATTEMPTS = 5;
    private const WINDOW = 900;

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        // Sessions dans var/sessions, gardées 2 h d'inactivité (IDLE) : le dossier système de PHP est vidé par le système
        // après 24 min (session.gc_maxlifetime par défaut), d'où « Jeton de formulaire expiré » sur une page restée ouverte.
        $dir = \DeepFind\Config::varDir('sessions');
        if (is_dir($dir) && is_writable($dir)) {
            ini_set('session.save_path', $dir);
            ini_set('session.gc_maxlifetime', (string) (self::IDLE + 600));
            ini_set('session.gc_probability', '1');
            ini_set('session.gc_divisor', '100');
        }
        session_name('DFADMIN');
        session_set_cookie_params(['lifetime' => 0] + self::cookieOptions());
        session_start();
    }

    public static function check(bool $restore = false): bool
    {
        $now = time();
        if (($_SESSION['admin'] ?? false) === true
            && $now - (int) ($_SESSION['last'] ?? 0) <= self::IDLE
            && $now < (int) ($_SESSION['remember_until'] ?? PHP_INT_MAX)
        ) {
            $_SESSION['last'] = $now;
            return true;
        }
        unset($_SESSION['admin'], $_SESSION['last'], $_SESSION['remember_until']);
        if (!$restore || ($key = self::rememberKey()) === null) {
            return false;
        }
        $expires = (new MysqlStore())->get($key);
        if (!is_int($expires) || $expires <= $now) {
            self::setRememberCookie('', $now - 3600);
            return false;
        }
        self::openSession($expires);
        return true;
    }

    /** @return true|string true si connecté, sinon message d'erreur */
    public static function attempt(string $token): bool|string
    {
        $expected = (string) Config::get('ADMIN_TOKEN', '');
        if (strlen($expected) < 24) {
            return 'ADMIN_TOKEN absent ou trop court (24 caractères minimum) dans le fichier .env.';
        }
        $ip = ClientIp::resolve($_SERVER);
        $key = 'login:' . ClientIp::hash($ip) . ':' . intdiv(time(), self::WINDOW);
        $store = Store::get();
        $tries = (int) ($store->get($key) ?? 0);
        if ($tries >= self::MAX_ATTEMPTS) {
            (new \DeepFind\Security\BotGuard($store))->note($ip, (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 'admin_login_locked');
            return 'Trop de tentatives. Réessayez dans 15 minutes.';
        }
        if (!hash_equals($expected, trim($token))) {
            $store->incr($key, self::WINDOW + 60);
            // Journal de sécurité : connexion refusée (une ligne par IP et par minute au plus)
            (new \DeepFind\Security\BotGuard($store))->note($ip, (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 'admin_login');
            usleep(300_000);
            return 'Jeton invalide.';
        }
        $store = new MysqlStore();
        $previous = self::rememberKey();
        $value = bin2hex(random_bytes(32));
        $expires = time() + self::REMEMBER_TTL;
        $store->set(self::rememberKey($value), $expires, self::REMEMBER_TTL);
        if ($previous !== null) {
            $store->delete($previous);
        }
        self::setRememberCookie($value, $expires);
        self::openSession($expires);
        return true;
    }

    public static function logout(): void
    {
        if (($key = self::rememberKey()) !== null) {
            (new MysqlStore())->delete($key);
        }
        self::setRememberCookie('', time() - 3600);
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    private static function openSession(int $expires): void
    {
        session_regenerate_id(true);
        $_SESSION['admin'] = true;
        $_SESSION['last'] = time();
        $_SESSION['remember_until'] = $expires;
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }

    private static function rememberKey(?string $value = null): ?string
    {
        $value ??= $_COOKIE[self::REMEMBER_COOKIE] ?? null;
        $token = (string) Config::get('ADMIN_TOKEN', '');
        if (!is_string($value) || !preg_match('/\A[0-9a-f]{64}\z/', $value) || strlen($token) < 24) {
            return null;
        }
        return 'admin-remember:' . hash_hmac('sha256', $value, $token);
    }

    private static function setRememberCookie(string $value, int $expires): void
    {
        setcookie(self::REMEMBER_COOKIE, $value, ['expires' => $expires] + self::cookieOptions());
    }

    private static function cookieOptions(): array
    {
        return [
            'path' => rtrim((string) Config::get('APP_BASE_PATH', ''), '/') . '/admin',
            'secure' => (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off')
                || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https',
            'httponly' => true,
            'samesite' => 'Strict',
        ];
    }

    /**
     * Jeton des formulaires : jeton de la session, suivi du projet et de la langue de la page (« jeton.projet.langue »).
     * Un formulaire ouvert sur un projet (ex. Test) ne peut pas enregistrer dans un autre (ex. Production) si le projet
     * courant a changé entre-temps (autre onglet, session expirée puis reconnexion…) : voir scopeMismatch().
     */
    public static function csrf(): string
    {
        $base = $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
        return $base . '.' . \DeepFind\Project::id() . '.' . self::lang();
    }

    /** Jeton de la session valable (quel que soit le projet de la page). */
    public static function checkCsrf(): bool
    {
        $posted = $_POST['_csrf'] ?? null;
        $base = $_SESSION['csrf'] ?? null;
        return is_string($posted) && is_string($base) && hash_equals($base, explode('.', $posted)[0]);
    }

    /**
     * Projet / langue de la page d'où vient le formulaire, s'ils diffèrent des actuels ; null si identiques.
     * @return ?array{project:int, lang:string}
     */
    public static function scopeMismatch(): ?array
    {
        $parts = explode('.', (string) ($_POST['_csrf'] ?? ''));
        if (count($parts) !== 3) {
            return null; // ancien jeton (page ouverte avant la mise à jour) : pas de projet connu
        }
        $pid = (int) $parts[1];
        $lang = (string) $parts[2];
        return $pid !== \DeepFind\Project::id() || $lang !== self::lang() ? ['project' => $pid, 'lang' => $lang] : null;
    }

    // ------------------------------------------------------------------ Projet et langue gardés au-delà de la session

    private const PROJECT_COOKIE = 'DFADMIN_PROJECT';
    private const LANG_COOKIE = 'DFADMIN_LANG';

    /** Projet et langue choisis : gardés aussi dans un cookie (1 an), repris quand la session est recréée (navigateur fermé, session expirée). */
    public static function rememberScope(?int $projectId = null, ?string $lang = null): void
    {
        $opts = ['expires' => time() + 365 * 86400] + self::cookieOptions();
        if ($projectId !== null) {
            setcookie(self::PROJECT_COOKIE, (string) $projectId, $opts);
        }
        if ($lang !== null) {
            setcookie(self::LANG_COOKIE, $lang, $opts);
        }
    }

    /** Projet gardé dans le cookie (0 si aucun). */
    public static function rememberedProject(): int
    {
        return (int) ($_COOKIE[self::PROJECT_COOKIE] ?? 0);
    }

    public static function flash(string $type, string $msg): void
    {
        $_SESSION['flash'][] = [$type, $msg];
    }

    /** @return list<array{0:string,1:string}> */
    public static function takeFlash(): array
    {
        $f = $_SESSION['flash'] ?? [];
        unset($_SESSION['flash']);
        return $f;
    }

    public static function lang(): string
    {
        $langs = self::langs();
        $l = (string) ($_SESSION['lang'] ?? $_COOKIE[self::LANG_COOKIE] ?? $langs[0]);
        return in_array($l, $langs, true) ? $l : $langs[0];
    }

    /** @return list<string> */
    public static function langs(): array
    {
        $l = array_values(array_filter(array_map('trim', explode(',', (string) Config::get('APP_LANGS', 'fr')))));
        return $l ?: ['fr'];
    }
}
