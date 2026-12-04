<?php

declare(strict_types=1);

/* Fonctions utilitaires des gabarits de l'extranet. */

function e(mixed $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path, array $query = []): string
{
    $base = rtrim((string) DeepFind\Config::get('APP_BASE_PATH', ''), '/');
    return $base . $path . ($query ? '?' . http_build_query($query) : '');
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(DeepFind\Admin\Auth::csrf()) . '">';
}

function fmt_dt(?string $dt): string
{
    if ($dt === null || $dt === '') {
        return '—';
    }
    $t = strtotime($dt);
    return $t ? date('d/m/Y H:i', $t) : e($dt);
}

function fmt_n(int|float|string|null $n, int $dec = 0): string
{
    return number_format((float) $n, $dec, ',', "\u{202F}");
}

/** Taille lisible : 512 o, 12,3 Ko, 4,5 Mo, 1,2 Go. */
function human_bytes(int $b): string
{
    return $b >= 1073741824 ? fmt_n($b / 1073741824, 1) . ' Go' : ($b >= 1048576 ? fmt_n($b / 1048576, 1) . ' Mo' : ($b >= 1024 ? fmt_n($b / 1024, 1) . ' Ko' : fmt_n($b) . ' o'));
}

/** Navigateur et système en clair (« Chrome · Windows », « Safari · iPhone », « Robot ») ; le user-agent complet reste en infobulle. */
function ua_short(string $ua): string
{
    if ($ua === '') {
        return '—';
    }
    if (preg_match('~bot|crawl|spider|slurp|curl|wget|python|headless|monitor~i', $ua)) {
        return 'Robot';
    }
    $browser = match (true) {
        (bool) preg_match('~Edg(e|A|iOS)?/~', $ua) => 'Edge',
        (bool) preg_match('~OPR/|Opera~', $ua) => 'Opera',
        (bool) preg_match('~SamsungBrowser~', $ua) => 'Samsung Internet',
        (bool) preg_match('~Firefox/|FxiOS~', $ua) => 'Firefox',
        (bool) preg_match('~Chrome/|CriOS~', $ua) => 'Chrome',
        (bool) preg_match('~Safari/~', $ua) => 'Safari',
        default => 'Autre',
    };
    $os = match (true) {
        str_contains($ua, 'iPhone') => 'iPhone',
        str_contains($ua, 'iPad') => 'iPad',
        str_contains($ua, 'Android') => 'Android',
        str_contains($ua, 'Windows') => 'Windows',
        str_contains($ua, 'Mac OS X') || str_contains($ua, 'Macintosh') => 'Mac',
        str_contains($ua, 'CrOS') => 'Chromebook',
        str_contains($ua, 'Linux') => 'Linux',
        default => '',
    };
    return $os !== '' ? $browser . ' · ' . $os : $browser;
}

function badge(string $status): string
{
    $map = ['success' => 'ok', 'running' => 'info', 'queued' => 'info', 'failed' => 'ko', 'aborted' => 'warn', 'auto' => 'warn', 'manual' => 'info'];
    $labels = ['success' => 'Réussi', 'running' => 'En cours', 'queued' => 'En attente', 'failed' => 'Échec', 'aborted' => 'Bloqué', 'auto' => 'Auto', 'manual' => 'Manuel'];
    return '<span class="badge badge-' . ($map[$status] ?? 'info') . '">' . e($labels[$status] ?? $status) . '</span>';
}

/**
 * Liste déroulante des chemins détectés dans le flux (mapping visuel).
 * @param list<array{value:string, group:string, sample:string, coverage:int}> $options
 */
function select_paths(string $name, array $options, string $selected, string $empty = '— non mappé —', string $extraAttrs = '', bool $interpretBool = false): string
{
    $html = '<select name="' . e($name) . '" data-sample-select ' . $extraAttrs . '><option value="">' . e($empty) . '</option>';
    $values = array_column($options, 'value');
    if ($selected !== '' && !in_array($selected, $values, true)) {
        $html .= '<option value="' . e($selected) . '" selected data-sample="">' . e($selected) . ' (actuel, introuvable dans ce fichier)</option>';
    }
    $byGroup = [];
    foreach ($options as $o) {
        $byGroup[$o['group']][] = $o;
    }
    foreach ($byGroup as $group => $opts) {
        $html .= '<optgroup label="' . e($group) . '">';
        foreach ($opts as $o) {
            $label = $o['value'] . (!empty($o['empty']) ? ' (toujours vide)' : ($o['coverage'] >= 0 && $o['coverage'] < 100 ? ' (' . $o['coverage'] . ' %)' : ''));
            $interp = '';
            if ($interpretBool && $o['sample'] !== '') {
                // Montre comment chaque valeur d'exemple sera comprise (ex. in_stock → oui, out_of_stock → non)
                $interp = implode(', ', array_map(static fn ($v) => trim($v) . ' = ' . (DeepFind\Import\Mapper::toBool(trim($v)) ? 'oui' : 'non'), explode('|', $o['sample'])));
            }
            $html .= '<option value="' . e($o['value']) . '" data-sample="' . e($o['sample']) . '"' . ($interp !== '' ? ' data-interpret="' . e($interp) . '"' : '') . ($o['value'] === $selected ? ' selected' : '') . '>' . e($label) . '</option>';
        }
        $html .= '</optgroup>';
    }
    return $html . '</select>';
}

/** @param list<string> $values */
function select_simple(string $name, array $values, string $selected, string $empty = '— aucun —', string $extraAttrs = ''): string
{
    $html = '<select name="' . e($name) . '" ' . $extraAttrs . '>' . ($empty !== '' ? '<option value="">' . e($empty) . '</option>' : '');
    foreach ($values as $v => $label) {
        $v = is_int($v) ? $label : $v;
        $html .= '<option value="' . e((string) $v) . '"' . ((string) $v === $selected ? ' selected' : '') . '>' . e((string) $label) . '</option>';
    }
    return $html . '</select>';
}

/** Logo DeepFind : loupe à anneaux concentriques (dégradé rose → corail). */
function logo_svg(int $size = 28, string $class = 'brand-mark'): string
{
    $id = 'dfg' . random_int(1000, 9999);
    return '<svg class="' . e($class) . '" width="' . $size . '" height="' . $size . '" viewBox="0 0 32 32" aria-hidden="true" focusable="false">'
        . '<defs><linearGradient id="' . $id . '" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#ff4f8b"/><stop offset="1" stop-color="#ff6a5c"/></linearGradient></defs>'
        . '<circle cx="13.5" cy="13.5" r="10" fill="none" stroke="url(#' . $id . ')" stroke-width="3.4"/>'
        . '<circle cx="13.5" cy="13.5" r="5.6" fill="none" stroke="url(#' . $id . ')" stroke-width="1.6" opacity=".6"/>'
        . '<circle cx="13.5" cy="13.5" r="2.4" fill="url(#' . $id . ')"/>'
        . '<path d="M21.2 21.2 27.6 27.6" stroke="url(#' . $id . ')" stroke-width="4.2" stroke-linecap="round"/></svg>';
}

/** URL d'un fichier de public/ avec sa date de modification en version (?v=…) : le navigateur recharge après chaque mise à jour. */
function asset(string $path): string
{
    $file = APP_ROOT . '/public' . $path;
    return url($path) . '?v=' . (is_file($file) ? filemtime($file) : '1');
}

/** Pictogramme décoratif du sprite Tabler, coloré comme son libellé. */
function admin_icon(string $name, string $class = ''): string
{
    $href = asset('/assets/admin-icons.svg') . '#' . $name;
    return '<svg class="admin-icon ' . e($class) . '" width="18" height="18" viewBox="0 0 24 24"'
        . ' fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"'
        . ' aria-hidden="true" focusable="false"><use href="' . e($href) . '"/></svg>';
}

function admin_theme_icons(): string
{
    return admin_icon('moon', 'theme-icon-dark') . admin_icon('sun-high', 'theme-icon-light');
}

/** Texte échappé avec les mots de la recherche surlignés (<mark>), sans tenir compte des accents ni de la casse. */
function highlight(string $text, array $words): string
{
    if ($words === []) {
        return e($text);
    }
    $html = '';
    foreach (preg_split('/([\p{L}\p{N}]+)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [] as $i => $part) {
        $hit = $i % 2 === 1 && DeepFind\Search\Relevance::matchesAny($words, DeepFind\Text::normalize($part));
        $html .= $hit ? '<mark>' . e($part) . '</mark>' : e($part);
    }
    return $html;
}

/**
 * Champ d'envoi de fichier stylisé : zone cliquable et glisser-déposer, puis nom et taille du fichier choisi (assets/admin.js).
 * Le vrai champ reste dans le formulaire (validation « required » du navigateur conservée), masqué visuellement.
 */
function file_field(string $name, string $accept, string $hint = '', bool $required = true): string
{
    static $n = 0;
    $id = 'ff-' . (++$n);
    return '<div class="file-drop" data-file-drop>'
        . '<input type="file" class="vh" id="' . $id . '" name="' . e($name) . '" accept="' . e($accept) . '"' . ($required ? ' required' : '') . '>'
        . '<label for="' . $id . '" class="file-drop-zone" data-file-zone>'
        . '<span class="file-drop-ico" aria-hidden="true">⇪</span>'
        . '<span class="file-drop-text"><strong>Glissez votre fichier ici</strong><span>ou <u>parcourez vos fichiers</u></span></span>'
        . ($hint !== '' ? '<small class="muted">' . e($hint) . '</small>' : '')
        . '</label>'
        . '<div class="file-drop-chosen" data-file-chosen hidden><span class="file-drop-ico" aria-hidden="true">✓</span>'
        . '<span class="file-drop-text"><strong data-file-name></strong><small class="muted" data-file-size></small></span>'
        . '<label for="' . $id . '" class="btn btn-sm btn-light">Changer</label>'
        . '<button type="button" class="icon-btn" data-file-clear aria-label="Retirer le fichier">✕</button></div>'
        . '<p class="file-drop-error" data-file-error hidden></p>'
        . '</div>';
}

/**
 * Bouton « Importer une image » relié au champ d'adresse $field du formulaire (data-push-upload, data-csrf) :
 * le fichier est téléversé (JPG, PNG, GIF, WebP, 500 Ko au plus) et son adresse remplit le champ. Géré par push-admin.js.
 */
function push_upload_button(string $field): string
{
    return '<div class="pu-row" data-pu="' . e($field) . '">'
        . '<input type="file" class="vh" accept="image/jpeg,image/png,image/gif,image/webp" data-pu-file tabindex="-1" aria-hidden="true">'
        . '<button type="button" class="btn btn-sm btn-light" data-pu-pick>⇪ Importer une image…</button>'
        . '<img class="pu-thumb" data-pu-thumb alt="" hidden>'
        . '<small class="muted" data-pu-msg aria-live="polite">JPG, PNG, GIF ou WebP · ' . (int) (\DeepFind\Rules\Banners::MAX_UPLOAD / 1024) . ' Ko maximum</small></div>';
}
