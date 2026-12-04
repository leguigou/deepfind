<?php

declare(strict_types=1);

namespace DeepFind\Admin;

use DeepFind\Db;
use DeepFind\Security\AdminAccess;
use DeepFind\Security\BotGuard;
use DeepFind\Security\ClientIp;
use DeepFind\Security\WidgetCheck;
use DeepFind\Settings;
use DeepFind\Store\Store;

/** Menu Sécurité : IP & plages bloquées, contrôle du widget, accès à l'extranet, journal (Robots & limites : BotsController). */
final class SecurityController
{
    /** Motifs des alertes (table bot_events) */
    public const REASONS = [
        'rate_minute' => 'Trop de requêtes / minute',
        'rate_hour' => 'Trop de requêtes / heure',
        'same_query' => 'Même requête répétée',
        'user_agent' => 'User-agent de robot',
        'ip_range' => 'IP d\'une plage bloquée',
        'not_widget' => 'Appel hors widget refusé',
        'admin_login' => 'Connexion à l\'extranet refusée (jeton faux)',
        'admin_login_locked' => 'Connexion bloquée (trop de tentatives)',
        'admin_ip' => 'Extranet ouvert depuis une IP non autorisée',
    ];

    public function ips(): void
    {
        $store = Store::get();
        $day = date('Ymd');
        $ranges = array_map(static function (array $r) use ($store, $day): array {
            $r['today'] = (int) ($store->get('rng:' . md5($r['cidr']) . ':' . $day) ?? 0);
            $r['size'] = self::rangeSize($r['cidr']);
            return $r;
        }, BotGuard::ranges());
        View::render('security_ips', [
            'active' => 'ip_blocks',
            'ranges' => $ranges,
            'blocks' => Db::all('SELECT * FROM ip_blocks WHERE blocked_until IS NULL OR blocked_until > NOW() ORDER BY created_at DESC'),
            'myIp' => ClientIp::resolve($_SERVER),
        ], 'IP & plages bloquées');
    }

    public function deleteRange(): void
    {
        $cidr = (string) ($_POST['cidr'] ?? '');
        $before = BotGuard::ranges(true);
        $after = array_values(array_filter($before, static fn (array $r): bool => $r['cidr'] !== $cidr));
        if (count($after) !== count($before)) {
            BotGuard::saveRanges(array_values(array_filter($after, static fn (array $r): bool => $r['until'] === 0 || $r['until'] > time())));
            Auth::flash('ok', 'Plage ' . $cidr . ' débloquée.');
        }
        App::back('/admin/security/ips');
    }

    public function widget(): void
    {
        $store = Store::get();
        View::render('security_widget', [
            'active' => 'widget_check',
            'mode' => WidgetCheck::mode(),
            'today' => WidgetCheck::counters($store),
            'yesterday' => WidgetCheck::counters($store, date('Ymd', strtotime('-1 day'))),
            'store' => $store->name(),
        ], 'Contrôle du widget');
    }

    public function saveWidget(): void
    {
        $mode = (string) ($_POST['widget_check'] ?? '');
        if (!in_array($mode, WidgetCheck::MODES, true)) {
            Auth::flash('error', 'Mode inconnu.');
        } else {
            Settings::set('widget_check', $mode);
            Auth::flash('ok', match ($mode) {
                'off' => 'Contrôle du widget désactivé.',
                'observe' => 'Contrôle du widget en observation : les appels sont comptés, aucun n\'est refusé.',
                'block' => 'Contrôle du widget actif : les appels sans jeton valable sont refusés.',
            });
        }
        App::back('/admin/security/widget');
    }

    public function access(): void
    {
        View::render('security_access', [
            'active' => 'admin_access',
            'value' => Settings::get('admin_ip_allowlist'),
            'entries' => AdminAccess::entries(),
            'myIp' => ClientIp::resolve($_SERVER),
            'bypass' => \DeepFind\Config::get('ADMIN_IP_BYPASS', '') === '1',
        ], 'Accès à l\'extranet');
    }

    public function saveAccess(): void
    {
        $text = (string) ($_POST['admin_ip_allowlist'] ?? '');
        [$ok, $bad] = AdminAccess::parse($text);
        if ($bad !== []) {
            Auth::flash('error', 'Rien n\'a été enregistré : entrée(s) invalide(s) « ' . implode(' », « ', array_slice($bad, 0, 5)) . ' ». Une IP (203.0.113.10) ou une plage (203.0.113.0/24) par ligne.');
            App::back('/admin/security/access');
            return;
        }
        $me = ClientIp::resolve($_SERVER);
        if ($ok !== [] && !ClientIp::inList($me, $ok)) {
            // garde-fou : on ne peut pas s'enfermer dehors
            Auth::flash('error', 'Rien n\'a été enregistré : votre adresse actuelle (' . $me . ') ne fait pas partie de la liste, vous perdriez l\'accès à l\'extranet. Ajoutez-la (ou sa plage), puis enregistrez.');
            App::back('/admin/security/access');
            return;
        }
        // une entrée par ligne, commentaires après « # » conservés pour l'affichage
        $lines = [];
        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $line) {
            if (trim($line) !== '') {
                $lines[] = trim($line);
            }
        }
        Settings::set('admin_ip_allowlist', implode("\n", $lines));
        Auth::flash('ok', $ok === [] ? 'Restriction supprimée : l\'extranet est accessible depuis toutes les adresses.' : 'Accès à l\'extranet limité à ' . count($ok) . ' adresse(s) ou plage(s).');
        App::back('/admin/security/access');
    }

    public function journal(): void
    {
        $days = (int) ($_GET['days'] ?? 7);
        $days = in_array($days, [1, 7, 30], true) ? $days : 7;
        $reason = (string) ($_GET['reason'] ?? '');
        $reason = isset(self::REASONS[$reason]) ? $reason : '';
        $since = date('Y-m-d H:i:s', time() - $days * 86400);
        $where = 'created_at >= ?' . ($reason !== '' ? ' AND reason = ?' : '');
        $params = $reason !== '' ? [$since, $reason] : [$since];
        View::render('security_journal', [
            'active' => 'security_log',
            'days' => $days,
            'reason' => $reason,
            'reasons' => self::REASONS,
            'stats' => Db::all('SELECT reason, COUNT(*) AS n, COUNT(DISTINCT ip_hash) AS ips FROM bot_events WHERE created_at >= ? GROUP BY reason ORDER BY n DESC', [$since]),
            'events' => Db::all("SELECT * FROM bot_events WHERE $where ORDER BY id DESC LIMIT 200", $params),
            'blocks' => Db::all('SELECT * FROM ip_blocks WHERE created_at >= ? ORDER BY created_at DESC LIMIT 100', [$since]),
        ], 'Journal de sécurité');
    }

    /** Nombre d'adresses d'une plage, en clair (IPv4) ou en ordre de grandeur (IPv6). */
    public static function rangeSize(string $cidr): string
    {
        [$net, $bits] = explode('/', $cidr) + [1 => '32'];
        $total = str_contains($net, ':') ? 128 : 32;
        $free = $total - (int) $bits;
        if ($free <= 24) {
            return fmt_n(2 ** $free) . ' adresse' . ($free > 0 ? 's' : '');
        }
        return '2^' . $free . ' adresses';
    }
}
