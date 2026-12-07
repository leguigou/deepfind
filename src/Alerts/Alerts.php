<?php

declare(strict_types=1);

namespace DeepFind\Alerts;

use DeepFind\Config;
use DeepFind\Db;
use DeepFind\Mail\Smtp;
use DeepFind\Settings;
use DeepFind\Text;

/**
 * Alertes par e-mail (Sécurité › Alertes e-mail).
 * Destinataires communs à tous les projets, chacun abonné aux événements de son choix. Seuils dans les réglages
 * globaux. Une même alerte (événement + source) n'est pas renvoyée avant le délai de répit (60 min par défaut).
 * Chaque envoi (ou échec) est noté dans alert_logs.
 */
final class Alerts
{
    public const EVENTS = [
        'import_failed' => ['Import en échec ou bloqué', 'Flux injoignable, fichier invalide, ou import bloqué par le garde-fou (catalogue en baisse de plus du seuil d\'import).'],
        'products_disabled' => ['Produits désactivés par un import', 'Un import complet ou delta rend indisponibles plus de N % des produits.'],
        'products_drop' => ['Baisse du nombre de produits', 'Le nombre de produits vendables en ligne baisse de plus de N % par rapport à l\'import précédent.'],
        'security' => ['Sécurité', 'Pic de requêtes bloquées (robots, IP) ou de connexions refusées à l\'extranet sur la dernière heure.'],
    ];

    /** Réglages (globaux) et valeurs par défaut. */
    public const SETTINGS = [
        'alert_disabled_percent' => '10',
        'alert_drop_percent' => '10',
        'alert_security_per_hour' => '500',
        'alert_login_per_hour' => '10',
        'alert_cooldown_minutes' => '60',
    ];

    /** @return list<array{id:int, email:string, name:string, events:list<string>, active:bool, created_at:string}> */
    public static function recipients(): array
    {
        return array_map(static fn ($r) => [
            'id' => (int) $r['id'], 'email' => (string) $r['email'], 'name' => (string) $r['name'],
            'events' => array_values(array_intersect(array_keys(self::EVENTS), json_decode((string) $r['events'], true) ?: [])),
            'active' => (int) $r['active'] === 1, 'created_at' => (string) $r['created_at'],
        ], Db::all('SELECT * FROM alert_recipients ORDER BY email'));
    }

    /**
     * Valide un destinataire envoyé par le formulaire.
     * @return array{0:?array, 1:list<string>}
     */
    public static function sanitize(array $in, int $id = 0): array
    {
        $errors = [];
        $email = mb_strtolower(trim((string) ($in['email'] ?? '')), 'UTF-8');
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 190) {
            $errors[] = 'Adresse e-mail invalide.';
        } elseif ((int) Db::value('SELECT COUNT(*) FROM alert_recipients WHERE email = ? AND id <> ?', [$email, $id]) > 0) {
            $errors[] = 'Cette adresse est déjà dans la liste.';
        }
        $events = array_values(array_intersect(array_keys(self::EVENTS), array_map('strval', (array) ($in['events'] ?? []))));
        if ($events === []) {
            $errors[] = 'Cochez au moins un événement.';
        }
        if ($errors !== []) {
            return [null, $errors];
        }
        return [['email' => $email, 'name' => mb_substr(trim((string) ($in['name'] ?? '')), 0, 120, 'UTF-8'), 'events' => $events,
            'active' => !empty($in['active'])], []];
    }

    public static function save(array $r, ?int $id): int
    {
        $row = ['email' => $r['email'], 'name' => $r['name'], 'events' => Text::json($r['events']), 'active' => $r['active'] ? 1 : 0];
        if ($id !== null && (int) Db::value('SELECT COUNT(*) FROM alert_recipients WHERE id = ?', [$id]) > 0) {
            Db::update('alert_recipients', $row, 'id = ?', [$id]);
            return $id;
        }
        return Db::insert('alert_recipients', $row + ['created_at' => date('Y-m-d H:i:s')]);
    }

    public static function delete(int $id): void
    {
        Db::exec('DELETE FROM alert_recipients WHERE id = ?', [$id]);
    }

    /** @return list<string> adresses actives abonnées à l'événement */
    public static function emailsFor(string $event): array
    {
        return array_values(array_map(static fn ($r) => $r['email'],
            array_filter(self::recipients(), static fn ($r) => $r['active'] && in_array($event, $r['events'], true))));
    }

    public static function setting(string $name): int
    {
        $v = Settings::get($name);
        return max(0, (int) ($v !== '' ? $v : (self::SETTINGS[$name] ?? '0')));
    }

    /**
     * Envoie une alerte aux abonnés de l'événement, sauf si la même ($key) est partie il y a moins du délai de répit.
     * Ne lève jamais d'exception (une alerte ne doit pas faire échouer un import). @return string sent|skipped|none|failed
     */
    public static function notify(string $event, string $key, string $subject, string $body): string
    {
        try {
            $to = self::emailsFor($event);
            if ($to === []) {
                return 'none';
            }
            $cool = self::setting('alert_cooldown_minutes');
            if ($cool > 0 && (int) Db::value("SELECT COUNT(*) FROM alert_logs WHERE alert_key = ? AND status = 'sent' AND created_at >= ?",
                [$key, date('Y-m-d H:i:s', time() - $cool * 60)]) > 0) {
                self::log($event, $key, $subject, count($to), 'skipped', 'Déjà envoyée il y a moins de ' . $cool . ' min.');
                return 'skipped';
            }
            $url = rtrim((string) Config::get('APP_URL', ''), '/');
            $full = $body . "\n\n—\nDeepFind" . ($url !== '' ? ' · ' . $url . '/admin' : '')
                . "\nVous recevez ce message car votre adresse est inscrite dans Sécurité › Alertes e-mail (événement « " . self::EVENTS[$event][0] . ' »).';
            try {
                Smtp::send($to, '[DeepFind] ' . $subject, $full);
            } catch (\Throwable $e) {
                self::log($event, $key, $subject, count($to), 'failed', $e->getMessage());
                error_log('[deepfind] alerte e-mail non envoyée : ' . $e->getMessage());
                return 'failed';
            }
            self::log($event, $key, $subject, count($to), 'sent', '');
            return 'sent';
        } catch (\Throwable $e) {
            error_log('[deepfind] alerte e-mail : ' . $e->getMessage());
            return 'failed';
        }
    }

    private static function log(string $event, string $key, string $subject, int $n, string $status, string $error): void
    {
        Db::insert('alert_logs', ['event' => $event, 'alert_key' => mb_substr($key, 0, 190), 'subject' => mb_substr($subject, 0, 255, 'UTF-8'),
            'recipients' => $n, 'status' => $status, 'error' => mb_substr($error, 0, 500, 'UTF-8'), 'created_at' => date('Y-m-d H:i:s')]);
    }

    /** @return list<array> dernières alertes */
    public static function logs(int $limit = 50): array
    {
        return Db::all('SELECT * FROM alert_logs ORDER BY id DESC LIMIT ' . max(1, min(500, $limit)));
    }

    /** Ménage : journal gardé 90 jours. */
    public static function purge(): void
    {
        Db::exec('DELETE FROM alert_logs WHERE created_at < ?', [date('Y-m-d H:i:s', time() - 90 * 86400)]);
    }

    /**
     * Après un import (appelé par l'Importer) : échec / blocage, produits désactivés, baisse du nombre de produits.
     * @return list<string> événements déclenchés (pour les tests)
     */
    public static function afterImport(array $source, string $type, string $status, string $message, array $report): array
    {
        if ($type === 'scores') {
            return [];
        }
        $project = (string) (\DeepFind\Project::current()['name'] ?? '');
        $where = 'Projet : ' . $project . "\nSource : " . $source['code'] . ' (' . ($source['lang'] ?? '') . ")\nImport : " . ($type === 'full' ? 'complet' : 'delta')
            . "\nDate : " . date('d/m/Y H:i');
        $keyBase = \DeepFind\Project::id() . ':' . $source['code'];
        $fired = [];
        if ($status !== 'success') {
            $fired[] = 'import_failed';
            self::notify('import_failed', 'import_failed:' . $keyBase, ($status === 'aborted' ? 'Import bloqué' : 'Import en échec') . ' : ' . $source['code'] . ' (' . $project . ')',
                $where . "\n\n" . ($status === 'aborted' ? 'L\'import a été bloqué par un garde-fou ; le catalogue en ligne n\'a pas changé.' : 'L\'import a échoué ; le catalogue en ligne n\'a pas changé.')
                . "\nMotif : " . $message . "\n\nÀ vérifier : Catalogues › Sources, historique des imports.");
            return $fired;
        }
        if (($source['kind'] ?? 'products') !== 'products') {
            return $fired;
        }
        // base : produits vendables avant l'import (complet) ou produits en ligne (delta)
        if ($type === 'full') {
            $base = (int) ($report['previous_documents'] ?? 0);
            $disabled = (int) ($report['auto_disabled'] ?? 0);
            $after = (int) ($report['sellable_documents'] ?? 0);
        } else {
            $base = (int) ($report['live_documents'] ?? 0);
            $disabled = (int) ($report['deleted'] ?? 0) + (int) ($report['went_unavailable'] ?? 0);
            $after = $base - $disabled;
        }
        if ($base <= 0) {
            return $fired;
        }
        $pctOff = $disabled * 100 / $base;
        $limitOff = self::setting('alert_disabled_percent');
        if ($limitOff > 0 && $disabled > 0 && $pctOff >= $limitOff) {
            $fired[] = 'products_disabled';
            self::notify('products_disabled', 'products_disabled:' . $keyBase, sprintf('%s %% des produits désactivés : %s (%s)', self::pct($pctOff), $source['code'], $project),
                $where . "\n\n" . sprintf('%d produit(s) sur %d (%s %%) sont devenus indisponibles avec cet import (seuil d\'alerte : %d %%).', $disabled, $base, self::pct($pctOff), $limitOff)
                . ($type === 'full' ? "\nProduits absents du flux : ils restent dans l'index comme non vendables (désactivés auto)." : "\nProduits supprimés ou passés hors stock par le flux delta.")
                . "\n\nÀ vérifier : le flux (export incomplet ?) puis Catalogues › Sources, historique des imports.");
        }
        $drop = $type === 'full' ? ($base - $after) * 100 / $base : 0;
        $limitDrop = self::setting('alert_drop_percent');
        if ($type === 'full' && $limitDrop > 0 && $after < $base && $drop >= $limitDrop) {
            $fired[] = 'products_drop';
            self::notify('products_drop', 'products_drop:' . $keyBase, sprintf('Catalogue en baisse de %s %% : %s (%s)', self::pct($drop), $source['code'], $project),
                $where . "\n\n" . sprintf('Produits vendables en ligne : %d (avant : %d), soit une baisse de %s %% (seuil d\'alerte : %d %%).', $after, $base, self::pct($drop), $limitDrop)
                . "\nL'import a été appliqué : au-delà du seuil d'import (Paramètres, « Import bloqué si le catalogue baisse de plus de N % »), il aurait été bloqué."
                . "\n\nÀ vérifier : le flux puis Catalogues › Sources, historique des imports.");
        }
        return $fired;
    }

    private static function pct(float $v): string
    {
        return str_replace('.', ',', (string) round($v, 1));
    }

    /**
     * Sécurité (lancé par schedule:run, au plus toutes les 5 minutes) : requêtes bloquées et connexions refusées
     * à l'extranet sur la dernière heure. @return list<string> événements déclenchés
     */
    public static function checkSecurity(bool $force = false): array
    {
        $store = \DeepFind\Store\Store::get();
        if (!$force && $store->get('alerts:secu') !== null) {
            return [];
        }
        $store->set('alerts:secu', 1, 290);
        if (self::emailsFor('security') === []) {
            return [];
        }
        $since = date('Y-m-d H:i:s', time() - 3600);
        $rows = Db::all('SELECT reason, COUNT(*) AS n, COUNT(DISTINCT ip_hash) AS ips FROM bot_events WHERE created_at >= ? GROUP BY reason ORDER BY n DESC', [$since]);
        $total = 0;
        $logins = 0;
        foreach ($rows as $r) {
            $total += (int) $r['n'];
            if (str_starts_with((string) $r['reason'], 'admin_')) {
                $logins += (int) $r['n'];
            }
        }
        $limitAll = self::setting('alert_security_per_hour');
        $limitLogin = self::setting('alert_login_per_hour');
        $hitAll = $limitAll > 0 && $total - $logins >= $limitAll;
        $hitLogin = $limitLogin > 0 && $logins >= $limitLogin;
        if (!$hitAll && !$hitLogin) {
            return [];
        }
        $lines = array_map(static fn ($r) => sprintf('- %s : %d (%d adresse(s) IP)', \DeepFind\Admin\SecurityController::REASONS[$r['reason']] ?? $r['reason'], $r['n'], $r['ips']), $rows);
        $subject = $hitLogin ? sprintf('%d connexion(s) refusée(s) à l\'extranet en 1 h', $logins) : sprintf('%d requête(s) bloquée(s) en 1 h', $total - $logins);
        self::notify('security', 'security:' . ($hitLogin ? 'login' : 'blocked'), $subject,
            "Dernière heure (jusqu'à " . date('d/m/Y H:i') . ") :\n" . implode("\n", $lines)
            . sprintf("\n\nSeuils d'alerte : %d requêtes bloquées / h, %d connexions refusées à l'extranet / h.", $limitAll, $limitLogin)
            . "\n\nÀ vérifier : Sécurité › Journal de sécurité (et IP & plages bloquées).");
        return ['security'];
    }
}
