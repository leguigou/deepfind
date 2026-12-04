<?php

declare(strict_types=1);

namespace DeepFind\Admin;

use DeepFind\Db;
use DeepFind\Security\BotGuard;
use DeepFind\Security\ClientIp;
use DeepFind\Settings;
use DeepFind\Store\Store;
use DeepFind\Text;

/** Sécurité › Robots & limites : seuils, IP les plus actives, alertes ; blocage d'une IP ou d'une plage (aussi depuis IP & plages bloquées). */
final class BotsController
{
    public function index(): void
    {
        $hours = (int) ($_GET['hours'] ?? 24);
        $hours = in_array($hours, [1, 6, 24, 168], true) ? $hours : 24;
        $since = date('Y-m-d H:i:s', time() - $hours * 3600);
        $top = Db::all(
            'SELECT l.ip_hash, MAX(l.ip_masked) AS ip_masked, COUNT(*) AS n, COUNT(DISTINCT l.query_norm) AS uniq,
                    MAX(l.user_agent) AS ua, MIN(l.created_at) AS first_at, MAX(l.created_at) AS last_at,
                    (SELECT COUNT(*) FROM bot_events b WHERE b.ip_hash = l.ip_hash AND b.created_at >= ?) AS events,
                    (SELECT 1 FROM ip_blocks k WHERE k.ip_hash = l.ip_hash AND (k.blocked_until IS NULL OR k.blocked_until > NOW())) AS blocked
             FROM search_logs l WHERE l.created_at >= ?
             GROUP BY l.ip_hash ORDER BY n DESC LIMIT 50',
            [$since, $since]
        );
        $repeated = Db::all(
            'SELECT ip_hash, MAX(ip_masked) AS ip_masked, query_norm, COUNT(*) AS n FROM search_logs
             WHERE created_at >= ? GROUP BY ip_hash, query_norm HAVING n >= 20 ORDER BY n DESC LIMIT 30',
            [$since]
        );
        View::render('bots', [
            'active' => 'bots',
            'hours' => $hours,
            'top' => $top,
            'repeated' => $repeated,
            'activeBlocks' => (int) Db::value('SELECT COUNT(*) FROM ip_blocks WHERE blocked_until IS NULL OR blocked_until > NOW()') + count(BotGuard::ranges()),
            'groups' => SettingsController::ROBOT_GROUP,
            'blockedDisplay' => Settings::get('blocked_display') === 'native' ? 'native' : 'message',
            'blockedText' => \DeepFind\Widget\WidgetTexts::overrides(Auth::lang())['blocked'] ?? '',
            'blockedDefault' => \DeepFind\Widget\WidgetTexts::defaults(Auth::lang())['blocked'],
            'lang' => Auth::lang(),
            'values' => Settings::all(),
            'eventStats' => Db::all('SELECT reason, COUNT(*) AS n, COUNT(DISTINCT ip_hash) AS ips FROM bot_events WHERE created_at >= ? GROUP BY reason', [$since]),
            'thresholds' => [
                'Par minute' => Settings::int('rate_per_minute'),
                'Par heure' => Settings::int('rate_per_hour'),
                'Même requête / min' => Settings::int('same_query_per_minute'),
                'Blocage après (minutes en dépassement)' => Settings::int('violations_before_block'),
                'Durée de blocage (min)' => Settings::int('block_minutes'),
            ],
        ], 'Robots & limites');
    }

    /** Visiteur bloqué : message (texte du widget, propre au projet et à la langue) ou widget retiré (commun à tous les projets). */
    public function display(): void
    {
        $mode = ($_POST['blocked_display'] ?? '') === 'native' ? 'native' : 'message';
        Settings::set('blocked_display', $mode);
        if (array_key_exists('blocked_text', $_POST)) {
            $lang = Auth::lang();
            $text = trim(preg_replace('/\s+/u', ' ', (string) $_POST['blocked_text']) ?? '');
            \DeepFind\Widget\WidgetTexts::saveTexts($lang, ['blocked' => mb_substr($text, 0, 300)] + \DeepFind\Widget\WidgetTexts::overrides($lang));
        }
        Auth::flash('ok', $mode === 'native'
            ? 'Visiteur bloqué : le widget se retire et la recherche du site est utilisée.'
            : 'Visiteur bloqué : le message est affiché à la place des résultats.');
        App::back('/admin/bots');
    }

    public function settings(): void
    {
        SettingsController::saveGroups(SettingsController::ROBOT_GROUP);
        Auth::flash('ok', 'Limites enregistrées (prises en compte immédiatement).');
        App::back('/admin/bots');
    }

    public function block(): void
    {
        $guard = new BotGuard(Store::get());
        $minutes = max(0, (int) ($_POST['minutes'] ?? 1440));
        $reason = trim((string) ($_POST['reason'] ?? '')) ?: 'Blocage manuel';
        $hash = trim((string) ($_POST['ip_hash'] ?? ''));
        $ip = trim((string) ($_POST['ip'] ?? ''));
        if (str_contains($ip, '/')) {
            $this->blockRange($ip, $reason, $minutes);
            return;
        }
        if ($ip !== '') {
            if (!filter_var($ip, FILTER_VALIDATE_IP)) {
                Auth::flash('error', 'Adresse IP invalide. Pour une plage, écrivez-la avec sa taille, par ex. 203.0.113.0/24.');
                App::backTo('/admin/security/ips');
                return;
            }
            if ($ip === ClientIp::resolve($_SERVER)) {
                Auth::flash('warn', 'C\'est votre propre adresse IP : la recherche DeepFind sera coupée pour vous aussi (l\'extranet reste accessible).');
            }
            $guard->block(ClientIp::hash($ip), $ip, 'manual', $reason, $minutes);
        } elseif (preg_match('/^[a-f0-9]{16}$/', $hash)) {
            $masked = (string) (Db::value('SELECT ip_masked FROM search_logs WHERE ip_hash = ? ORDER BY id DESC LIMIT 1', [$hash]) ?? '');
            $guard->block($hash, '', 'manual', $reason, $minutes, $masked);
        } else {
            Auth::flash('error', 'IP ou empreinte manquante.');
            App::backTo('/admin/security/ips');
            return;
        }
        Auth::flash('ok', 'IP bloquée ' . ($minutes > 0 ? 'pour ' . $minutes . ' minutes' : 'définitivement') . '.');
        App::backTo('/admin/security/ips');
    }

    /** Plage d'IP (CIDR) : gardée dans un paramètre commun, vérifiée en mémoire à chaque appel (aucune lecture en base). */
    private function blockRange(string $input, string $reason, int $minutes): void
    {
        $cidr = BotGuard::normalizeCidr($input);
        if ($cidr === null) {
            Auth::flash('error', 'Plage invalide : écrivez l\'adresse de début suivie de la taille, par ex. 203.0.113.0/24 (IPv4 : /8 à /32 ; IPv6 : /16 à /128).');
            App::backTo('/admin/security/ips');
            return;
        }
        $allow = array_filter(array_map('trim', explode(',', Settings::get('ip_allowlist'))));
        $ranges = array_values(array_filter(BotGuard::ranges(), static fn (array $r): bool => $r['cidr'] !== $cidr));
        $ranges[] = ['cidr' => $cidr, 'reason' => Text::truncate($reason, 200), 'until' => $minutes > 0 ? time() + $minutes * 60 : 0, 'created_at' => time()];
        BotGuard::saveRanges($ranges);
        $msg = 'Plage ' . $cidr . ' bloquée ' . ($minutes > 0 ? 'pour ' . $minutes . ' minutes' : 'définitivement') . '.';
        if ($cidr !== $input) {
            $msg .= ' (Saisie « ' . $input . ' » ramenée au début de la plage.)';
        }
        Auth::flash('ok', $msg);
        if (ClientIp::inCidr(ClientIp::resolve($_SERVER), $cidr)) {
            Auth::flash('warn', 'Votre propre adresse IP fait partie de cette plage : la recherche DeepFind sera coupée pour vous aussi (l\'extranet reste accessible).');
        }
        foreach ($allow as $a) {
            if ($a === $cidr || (!str_contains($a, '/') && ClientIp::inCidr($a, $cidr))) {
                Auth::flash('warn', 'Attention : « ' . $a . ' » est dans les IP jamais limitées (Robots & limites) ; elle reste autorisée malgré ce blocage.');
                break;
            }
        }
        App::backTo('/admin/security/ips');
    }

    public function unblock(): void
    {
        $hash = (string) ($_POST['ip_hash'] ?? '');
        if (preg_match('/^[a-f0-9]{16}$/', $hash)) {
            (new BotGuard(Store::get()))->unblock($hash);
            Auth::flash('ok', 'IP débloquée.');
        }
        App::backTo('/admin/security/ips');
    }
}
