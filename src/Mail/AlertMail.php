<?php

declare(strict_types=1);

namespace DeepFind\Mail;

use DeepFind\Config;

/**
 * Mise en forme des e-mails d'alerte : version HTML (tableaux et styles en ligne, lisible dans Outlook, Gmail, sur mobile
 * et en mode sombre) et version texte. Message décrit par :
 *   title, level (danger | warning | info | success), lead, facts (liste de [libellé, valeur]),
 *   paragraphs (liste de textes), action ([libellé, chemin de l'extranet ou adresse]), reason (pourquoi on reçoit l'e-mail).
 * Toutes les valeurs sont échappées (aucun HTML venant des données).
 */
final class AlertMail
{
    private const LEVELS = [
        'danger' => ['#d92d4b', '#fdecef', 'Alerte'],
        'warning' => ['#c2620a', '#fff4e5', 'Attention'],
        'info' => ['#3a5bd9', '#eef2ff', 'Information'],
        'success' => ['#15803d', '#ecfdf3', 'Test'],
    ];

    public static function text(array $m): string
    {
        $lines = [(string) ($m['title'] ?? ''), str_repeat('=', min(60, mb_strlen((string) ($m['title'] ?? ''), 'UTF-8'))), ''];
        if (($m['lead'] ?? '') !== '') {
            $lines[] = (string) $m['lead'];
            $lines[] = '';
        }
        foreach ($m['facts'] ?? [] as [$label, $value]) {
            $lines[] = $label . ' : ' . $value;
        }
        if (($m['facts'] ?? []) !== []) {
            $lines[] = '';
        }
        foreach ($m['paragraphs'] ?? [] as $p) {
            $lines[] = (string) $p;
            $lines[] = '';
        }
        if (isset($m['action'])) {
            $lines[] = $m['action'][0] . ' : ' . self::url((string) $m['action'][1]);
            $lines[] = '';
        }
        $lines[] = '—';
        $lines[] = 'DeepFind' . (self::url('/admin') !== '' ? ' · ' . self::url('/admin') : '');
        if (($m['reason'] ?? '') !== '') {
            $lines[] = (string) $m['reason'];
        }
        return implode("\n", $lines);
    }

    public static function html(array $m): string
    {
        $e = static fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        [$color, $soft, $badge] = self::LEVELS[$m['level'] ?? 'info'] ?? self::LEVELS['info'];
        $badge = $m['badge'] ?? $badge;
        $font = "font-family:-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;";
        $facts = '';
        foreach ($m['facts'] ?? [] as $i => [$label, $value]) {
            $border = $i > 0 ? 'border-top:1px solid #eceaf3;' : '';
            $facts .= '<tr><td style="' . $font . $border . 'padding:10px 14px;color:#6b6880;font-size:13px;width:38%;vertical-align:top;">' . $e($label) . '</td>'
                . '<td style="' . $font . $border . 'padding:10px 14px;color:#1d1b2e;font-size:14px;font-weight:600;vertical-align:top;">' . nl2br($e($value)) . '</td></tr>';
        }
        $paras = '';
        foreach ($m['paragraphs'] ?? [] as $p) {
            $paras .= '<p style="' . $font . 'margin:0 0 14px;color:#3d3a52;font-size:14px;line-height:1.6;">' . nl2br($e($p)) . '</p>';
        }
        $button = '';
        if (isset($m['action']) && self::url((string) $m['action'][1]) !== '') {
            $button = '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:8px 0 4px;"><tr>'
                . '<td style="border-radius:999px;background:#ff4f8b;background-image:linear-gradient(135deg,#ff4f8b 0%,#ff6a5c 100%);">'
                . '<a href="' . $e(self::url((string) $m['action'][1])) . '" style="' . $font . 'display:inline-block;padding:12px 24px;color:#ffffff;font-size:14px;font-weight:700;text-decoration:none;border-radius:999px;">'
                . $e($m['action'][0]) . ' &rarr;</a></td></tr></table>';
        }
        $admin = self::url('/admin');
        return '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<meta name="color-scheme" content="light only"><title>' . $e($m['title'] ?? '') . '</title></head>'
            . '<body style="margin:0;padding:0;background:#f4f2fa;">'
            . '<div style="display:none;max-height:0;overflow:hidden;opacity:0;">' . $e($m['lead'] ?? '') . '</div>'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f4f2fa;"><tr><td align="center" style="padding:28px 12px;">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;">'
            // en-tête
            . '<tr><td style="background:#1e1238;background-image:linear-gradient(135deg,#2a1450 0%,#1e1238 60%,#3b1650 100%);border-radius:16px 16px 0 0;padding:22px 28px;">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>'
            . '<td style="' . $font . 'color:#ffffff;font-size:20px;font-weight:800;letter-spacing:.2px;">Deep<span style="color:#ff6a9a;font-weight:400;">Find</span></td>'
            . '<td align="right"><span style="' . $font . 'display:inline-block;padding:5px 12px;border-radius:999px;background:' . $color . ';color:#ffffff;font-size:12px;font-weight:700;">' . $e($badge) . '</span></td>'
            . '</tr></table></td></tr>'
            // bandeau de couleur + titre
            . '<tr><td style="background:#ffffff;border-left:1px solid #e7e4f0;border-right:1px solid #e7e4f0;padding:0;">'
            . '<div style="height:4px;background:' . $color . ';line-height:4px;font-size:0;">&nbsp;</div></td></tr>'
            . '<tr><td style="background:#ffffff;border-left:1px solid #e7e4f0;border-right:1px solid #e7e4f0;padding:26px 28px 8px;">'
            . '<h1 style="' . $font . 'margin:0 0 10px;color:#1d1b2e;font-size:21px;line-height:1.3;">' . $e($m['title'] ?? '') . '</h1>'
            . (($m['lead'] ?? '') !== '' ? '<p style="' . $font . 'margin:0 0 18px;color:#3d3a52;font-size:15px;line-height:1.55;">' . $e($m['lead']) . '</p>' : '')
            . ($facts !== '' ? '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:' . $soft . ';border-radius:12px;margin:0 0 20px;">' . $facts . '</table>' : '')
            . $paras . $button
            . '</td></tr>'
            // pied
            . '<tr><td style="background:#ffffff;border:1px solid #e7e4f0;border-top:0;border-radius:0 0 16px 16px;padding:18px 28px 24px;">'
            . '<p style="' . $font . 'margin:0;padding-top:16px;border-top:1px solid #eceaf3;color:#8a87a0;font-size:12px;line-height:1.5;">'
            . $e($m['reason'] ?? '') . ($admin !== '' ? '<br><a href="' . $e($admin) . '" style="color:#e8336f;text-decoration:none;">' . $e($admin) . '</a>' : '')
            . '</p></td></tr>'
            . '</table></td></tr></table></body></html>';
    }

    /** Chemin de l'extranet (« /admin/sources ») → adresse complète d'après APP_URL ; adresse http(s) gardée. */
    public static function url(string $path): string
    {
        if (preg_match('~^https?://~i', $path)) {
            return $path;
        }
        $base = rtrim((string) Config::get('APP_URL', ''), '/');
        return $base === '' ? '' : $base . '/' . ltrim($path, '/');
    }
}
