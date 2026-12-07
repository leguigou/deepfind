<?php

declare(strict_types=1);

namespace DeepFind\Rules;

use DeepFind\Db;
use DeepFind\Security\HtmlSanitizer;
use DeepFind\Store\Store;
use DeepFind\Text;

/**
 * Bannières du site (Recommandations › Bannières du site) : bannière insérée par le widget dans les pages du site,
 * à distinguer des bannières de recherche (Banners, en haut des résultats selon les mots recherchés).
 *   - emplacement : choisi par son nom parmi les emplacements créés dans Paramètres (SiteBannerSlots), ou « Autre » :
 *     sélecteur CSS + position saisis (comme les carrousels) ; classe(s) CSS et CSS personnalisé ;
 *   - pages : toutes, ou au choix (accueil, adresses ; adresses exclues), appareil, provenance du visiteur ;
 *   - période : en continu ou dates (statut : en ligne, programmée, terminée, désactivée) ;
 *   - contenu : image ordinateur / mobile + lien (même onglet ou nouvel onglet) ou HTML nettoyé (HtmlSanitizer) ;
 *   - suivi : site_banner_stats (vues = au moins à moitié visible à l'écran, une fois par page ; clics), agrégé par jour.
 * Le choix des bannières de la page se fait dans le widget (liste reçue avec /api/v1/config : aucune requête de plus par page).
 */
final class SiteBanners
{
    public const DEVICES = Popins::DEVICES;
    public const INSERTS = Carousels::INSERTS;
    public const TARGETS = ['_self' => 'Même onglet (_self)', '_blank' => 'Nouvel onglet (_blank)'];
    public const STATUSES = ['live' => 'En ligne', 'scheduled' => 'Programmée', 'ended' => 'Terminée', 'off' => 'Désactivée'];
    public const EVENTS = ['v' => 'views', 'c' => 'clicks'];
    public const MAX_WIDGET = 50;

    /** @return list<array> bannières du projet et de la langue, dans l'ordre de la liste */
    public static function all(string $lang): array
    {
        return array_map([self::class, 'decode'], Db::all('SELECT * FROM site_banners WHERE project_id = ? AND lang = ? ORDER BY position, id',
            [\DeepFind\Project::id(), $lang]));
    }

    public static function find(int $id, string $lang): ?array
    {
        $row = Db::one('SELECT * FROM site_banners WHERE id = ? AND project_id = ? AND lang = ?', [$id, \DeepFind\Project::id(), $lang]);
        return $row ? self::decode($row) : null;
    }

    public static function blank(): array
    {
        return [
            'id' => 0, 'name' => '', 'active' => true, 'position' => 0, 'starts_at' => null, 'ends_at' => null,
            'pages' => 'all', 'home' => false, 'urls' => [], 'exclude_urls' => [], 'segments' => Segments::sanitize([]), 'device' => 'all',
            'slot_id' => null, 'selector' => '', 'insert_mode' => 'prepend', 'css_class' => '', 'custom_css' => '',
            'mode' => 'visual', 'image_desktop' => '', 'image_mobile' => '', 'alt' => '', 'link_url' => '', 'link_target' => '_self', 'html' => '',
            'created_at' => null, 'updated_at' => null,
        ];
    }

    private static function decode(array $r): array
    {
        $pick = static fn (array $choices, mixed $v, string $def) => isset($choices[(string) $v]) ? (string) $v : $def;
        return [
            'id' => (int) $r['id'], 'name' => (string) $r['name'], 'active' => (int) $r['active'] === 1, 'position' => (int) $r['position'],
            'starts_at' => $r['starts_at'] ?: null, 'ends_at' => $r['ends_at'] ?: null,
            'pages' => $r['pages'] === 'custom' ? 'custom' : 'all', 'home' => (int) $r['home'] === 1,
            'urls' => json_decode((string) $r['urls'], true) ?: [], 'exclude_urls' => json_decode((string) $r['exclude_urls'], true) ?: [],
            'segments' => Segments::sanitize(json_decode((string) ($r['segments'] ?? ''), true) ?: []),
            'device' => $pick(self::DEVICES, $r['device'], 'all'),
            'slot_id' => isset($r['slot_id']) ? (int) $r['slot_id'] : null,
            'selector' => (string) $r['selector'], 'insert_mode' => $pick(self::INSERTS, $r['insert_mode'], 'prepend'),
            'css_class' => (string) $r['css_class'], 'custom_css' => (string) ($r['custom_css'] ?? ''),
            'mode' => $r['mode'] === 'code' ? 'code' : 'visual', 'image_desktop' => (string) $r['image_desktop'], 'image_mobile' => (string) $r['image_mobile'],
            'alt' => (string) $r['alt'], 'link_url' => (string) $r['link_url'], 'link_target' => $pick(self::TARGETS, $r['link_target'], '_self'),
            'html' => (string) $r['html'], 'created_at' => $r['created_at'] ?? null, 'updated_at' => $r['updated_at'] ?? null,
        ];
    }

    /** Statut affiché dans la liste : désactivée, programmée (début à venir), terminée (fin passée) ou en ligne. */
    public static function status(array $b, ?string $today = null): string
    {
        if (!$b['active']) {
            return 'off';
        }
        return match (CustomResults::period($b, $today)) {
            'scheduled' => 'scheduled',
            'expired' => 'ended',
            default => 'live',
        };
    }

    /**
     * Liste filtrée de l'extranet : texte (nom, emplacement, lien, classe) et statut.
     * @return list<array>
     */
    public static function search(string $lang, string $q = '', string $status = ''): array
    {
        $q = mb_strtolower(trim($q), 'UTF-8');
        $today = date('Y-m-d');
        $slots = array_column(SiteBannerSlots::all(), 'name', 'id');
        return array_values(array_filter(self::all($lang), static function (array $b) use ($q, $status, $today, $slots) {
            if ($status !== '' && self::status($b, $today) !== $status) {
                return false;
            }
            if ($q === '') {
                return true;
            }
            $hay = mb_strtolower(implode(' ', [$b['name'], $slots[$b['slot_id']] ?? '', $b['selector'], $b['link_url'], $b['css_class'], $b['alt'], '#' . $b['id']]), 'UTF-8');
            return str_contains($hay, $q);
        }));
    }

    /** @return array<string,int> nombre de bannières par statut (onglets de la liste) */
    public static function counts(string $lang): array
    {
        $out = array_fill_keys(array_keys(self::STATUSES), 0);
        $today = date('Y-m-d');
        foreach (self::all($lang) as $b) {
            $out[self::status($b, $today)]++;
        }
        return $out;
    }

    /**
     * Bannières en ligne aujourd'hui, prêtes pour le widget (sans nom ni dates). Cache invalidé par CacheVersion ; date du jour dans la clé.
     * @return list<array>
     */
    public static function forWidget(string $lang): array
    {
        $today = date('Y-m-d');
        $store = Store::get();
        $key = 'sitebanners:' . \DeepFind\Project::id() . ':' . $lang . ':' . $today . ':' . \DeepFind\CacheVersion::get();
        $cached = $store->get($key);
        if (is_array($cached)) {
            return $cached;
        }
        $list = [];
        $slots = [];
        foreach (SiteBannerSlots::all() as $s) {
            $slots[$s['id']] = $s;
        }
        foreach (self::all($lang) as $b) {
            if (self::status($b, $today) === 'live' && count($list) < self::MAX_WIDGET) {
                $list[] = self::payload($b, $slots[(int) ($b['slot_id'] ?? 0)] ?? null);
            }
        }
        $store->set($key, $list, 300);
        return $list;
    }

    /** @param ?array $slot emplacement nommé : ses classes et son CSS s'ajoutent à ceux de la bannière */
    public static function payload(array $b, ?array $slot = null): array
    {
        $class = trim(($slot !== null ? 'df-slot-' . $slot['id'] . ' ' . $slot['css_class'] : '') . ' ' . $b['css_class']);
        $css = trim(($slot !== null ? Carousels::scope($slot['custom_css'], '.df-slot-' . $slot['id']) : '') . "\n" . Carousels::scope($b['custom_css'], '.df-site-banner-' . $b['id']));
        $out = [
            'id' => $b['id'], 'pages' => $b['pages'], 'home' => $b['home'], 'urls' => $b['urls'], 'exclude' => $b['exclude_urls'],
            'segments' => Segments::isEmpty($b['segments'] ?? null) ? null : $b['segments'],
            'device' => $b['device'], 'selector' => $b['selector'], 'insert' => $b['insert_mode'],
            'class' => $class, 'css' => $css, 'mode' => $b['mode'],
        ];
        return $out + ($b['mode'] === 'code'
            ? ['html' => $b['html'], 'target' => $b['link_target']]
            : ['desktop' => $b['image_desktop'], 'mobile' => $b['image_mobile'] ?: $b['image_desktop'], 'alt' => $b['alt'], 'link' => $b['link_url'],
                'new_window' => $b['link_target'] === '_blank']);
    }

    /**
     * Valide une bannière envoyée par le formulaire.
     * @return array{0:?array, 1:list<string>}
     */
    public static function sanitize(array $in): array
    {
        $errors = [];
        $name = mb_substr(trim((string) ($in['name'] ?? '')), 0, 190, 'UTF-8');
        if ($name === '') {
            $errors[] = 'Le nom est obligatoire.';
        }
        $start = $end = null;
        if (($in['duration'] ?? 'always') === 'period') {
            $start = self::date($in['starts_at'] ?? '');
            $end = self::date($in['ends_at'] ?? '');
            if ($start === null && $end === null) {
                $errors[] = 'Indiquez au moins une date (début et/ou fin) ou choisissez « En continu ».';
            } elseif ($start !== null && $end !== null && $end < $start) {
                $errors[] = 'La date de fin est antérieure à la date de début.';
            }
        }
        $pages = ($in['pages'] ?? 'all') === 'custom' ? 'custom' : 'all';
        $home = !empty($in['home']);
        $urls = PageRules::sanitizeUrls((array) ($in['urls'] ?? []));
        if ($pages === 'custom' && !$home && $urls === []) {
            $errors[] = 'Choisissez les pages : la page d\'accueil et/ou au moins une adresse (ex. contient « /nautisme/ »).';
        }
        // emplacement choisi par son nom (Paramètres › Emplacements) ou « Autre » : sélecteur et position saisis
        $slotId = (int) ($in['slot_id'] ?? 0);
        $slot = $slotId > 0 ? SiteBannerSlots::find($slotId) : null;
        if ($slotId > 0 && $slot === null) {
            $errors[] = 'Cet emplacement n\'existe plus : choisissez-en un autre.';
            $selector = '';
        } else {
            $selector = $slot !== null ? $slot['selector'] : Carousels::selector((string) ($in['selector'] ?? ''));
        }
        if ($slotId > 0 && $slot === null) {
            // erreur déjà signalée
        } elseif ($selector === '') {
            $errors[] = 'Choisissez l\'emplacement de la bannière (ou, en « Autre », le sélecteur CSS du bloc de la page, ex. #content).';
        } elseif ($selector === null) {
            $errors[] = 'Emplacement : sélecteur CSS non valide (accolades, point-virgule, « < » et guillemets non fermés refusés).';
        }
        $mode = ($in['mode'] ?? '') === 'code' ? 'code' : 'visual';
        $url = static fn ($v) => mb_substr(trim((string) $v), 0, 500, 'UTF-8');
        $desktop = $url($in['image_desktop'] ?? '');
        $mobile = $url($in['image_mobile'] ?? '');
        $link = $url($in['link_url'] ?? '');
        $html = '';
        if ($mode === 'visual') {
            if ($desktop === '') {
                $errors[] = 'Ajoutez au moins l\'image « Ordinateur ».';
            }
            foreach (['Image ordinateur' => $desktop, 'Image mobile' => $mobile, 'Lien cible' => $link] as $label => $u) {
                if ($u !== '' && !preg_match('#^https?://#i', $u)) {
                    $errors[] = $label . ' : adresse complète attendue (https://…).';
                }
            }
        } else {
            $html = HtmlSanitizer::clean((string) ($in['html'] ?? ''));
            if ($html === '') {
                $errors[] = 'Saisissez le code HTML de la bannière.';
            }
        }
        if ($errors !== []) {
            return [null, $errors];
        }
        $pick = static fn (array $choices, string $k, string $def) => isset($choices[(string) ($in[$k] ?? '')]) ? (string) $in[$k] : $def;
        return [[
            'name' => $name, 'active' => !empty($in['active']), 'starts_at' => $start, 'ends_at' => $end,
            'pages' => $pages, 'home' => $pages === 'custom' && $home, 'urls' => $pages === 'custom' ? $urls : [],
            'exclude_urls' => PageRules::sanitizeUrls((array) ($in['exclude_urls'] ?? [])),
            'segments' => Segments::sanitize($in['segments'] ?? []),
            'device' => $pick(self::DEVICES, 'device', 'all'), 'slot_id' => $slot !== null ? $slot['id'] : null,
            'selector' => (string) $selector, 'insert_mode' => $slot !== null ? $slot['insert_mode'] : $pick(self::INSERTS, 'insert_mode', 'prepend'),
            'css_class' => Carousels::classes((string) ($in['css_class'] ?? '')), 'custom_css' => Carousels::css((string) ($in['custom_css'] ?? '')),
            'mode' => $mode, 'image_desktop' => $mode === 'visual' ? $desktop : '', 'image_mobile' => $mode === 'visual' ? $mobile : '',
            'alt' => mb_substr(trim((string) ($in['alt'] ?? '')), 0, 190, 'UTF-8'), 'link_url' => $mode === 'visual' ? $link : '',
            'link_target' => $pick(self::TARGETS, 'link_target', '_self'), 'html' => $html,
        ], []];
    }

    private static function date(mixed $v): ?string
    {
        $v = trim((string) $v);
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false ? $v : null;
    }

    /** @return int identifiant */
    public static function save(string $lang, array $b, ?int $id): int
    {
        $row = [
            'name' => $b['name'], 'active' => $b['active'] ? 1 : 0, 'starts_at' => $b['starts_at'], 'ends_at' => $b['ends_at'],
            'pages' => $b['pages'], 'home' => $b['home'] ? 1 : 0, 'urls' => Text::json($b['urls']), 'exclude_urls' => Text::json($b['exclude_urls']),
            'segments' => Segments::isEmpty($b['segments'] ?? null) ? null : Text::json($b['segments']),
            'device' => $b['device'], 'slot_id' => $b['slot_id'] ?? null, 'selector' => $b['selector'], 'insert_mode' => $b['insert_mode'],
            'css_class' => $b['css_class'], 'custom_css' => $b['custom_css'],
            'mode' => $b['mode'], 'image_desktop' => $b['image_desktop'], 'image_mobile' => $b['image_mobile'], 'alt' => $b['alt'],
            'link_url' => $b['link_url'], 'link_target' => $b['link_target'], 'html' => $b['html'], 'updated_at' => date('Y-m-d H:i:s'),
        ];
        $pid = \DeepFind\Project::id();
        if ($id !== null && self::find($id, $lang) !== null) {
            Db::update('site_banners', $row, 'id = ? AND project_id = ? AND lang = ?', [$id, $pid, $lang]);
        } else {
            $pos = (int) Db::value('SELECT COALESCE(MAX(position), 0) + 1 FROM site_banners WHERE project_id = ? AND lang = ?', [$pid, $lang]);
            $id = Db::insert('site_banners', $row + ['project_id' => $pid, 'lang' => $lang, 'position' => $pos, 'created_at' => $row['updated_at']]);
        }
        \DeepFind\CacheVersion::bump();
        return $id;
    }

    /**
     * Copie d'une bannière : « (copie) » ajouté au nom, désactivée (à vérifier avant mise en ligne), placée juste après l'originale.
     * Les statistiques ne sont pas copiées. @return int|null identifiant de la copie
     */
    public static function duplicate(int $id, string $lang): ?int
    {
        $b = self::find($id, $lang);
        if ($b === null) {
            return null;
        }
        $b['name'] = mb_substr($b['name'] . ' (copie)', 0, 190, 'UTF-8');
        $b['active'] = false;
        $new = self::save($lang, $b, null);
        // juste après l'originale dans la liste
        $ids = array_column(self::all($lang), 'id');
        $ids = array_values(array_diff($ids, [$new]));
        array_splice($ids, (int) array_search($id, $ids, true) + 1, 0, [$new]);
        self::reorder($lang, $ids);
        return $new;
    }

    public static function setActive(int $id, string $lang, bool $on): void
    {
        Db::exec('UPDATE site_banners SET active = ?, updated_at = ? WHERE id = ? AND project_id = ? AND lang = ?',
            [$on ? 1 : 0, date('Y-m-d H:i:s'), $id, \DeepFind\Project::id(), $lang]);
        \DeepFind\CacheVersion::bump();
    }

    /** Nouvel ordre (identifiants dans l'ordre voulu ; les autres gardent leur rang, après). */
    public static function reorder(string $lang, array $ids): void
    {
        $known = array_column(self::all($lang), 'id');
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn ($i) => in_array($i, $known, true))));
        $order = [...$ids, ...array_values(array_diff($known, $ids))];
        foreach ($order as $pos => $id) {
            Db::exec('UPDATE site_banners SET position = ? WHERE id = ? AND project_id = ?', [$pos + 1, $id, \DeepFind\Project::id()]);
        }
        \DeepFind\CacheVersion::bump();
    }

    public static function delete(int $id, string $lang): void
    {
        if (Db::exec('DELETE FROM site_banners WHERE id = ? AND project_id = ? AND lang = ?', [$id, \DeepFind\Project::id(), $lang]) > 0) {
            Db::exec('DELETE FROM site_banner_stats WHERE banner_id = ? AND project_id = ?', [$id, \DeepFind\Project::id()]);
        }
        \DeepFind\CacheVersion::bump();
    }

    /** Compte une vue (v) ou un clic (c) envoyé par le widget ; seules les bannières en ligne sont comptées. */
    public static function record(string $lang, int $id, string $event): bool
    {
        $col = self::EVENTS[$event] ?? null;
        if ($col === null || !in_array($id, array_column(self::forWidget($lang), 'id'), true)) {
            return false;
        }
        Db::exec("INSERT INTO site_banner_stats (project_id, banner_id, day, `$col`) VALUES (?, ?, ?, 1) ON DUPLICATE KEY UPDATE `$col` = `$col` + 1",
            [\DeepFind\Project::id(), $id, date('Y-m-d')]);
        return true;
    }

    /** @return array<int, array{views:int, clicks:int, ctr:?float}> sur les $days derniers jours (aujourd'hui compris) */
    public static function stats(array $ids, int $days): array
    {
        $out = [];
        foreach ($ids as $id) {
            $out[(int) $id] = ['views' => 0, 'clicks' => 0, 'ctr' => null];
        }
        if ($out === []) {
            return $out;
        }
        $in = implode(',', array_fill(0, count($out), '?'));
        $since = date('Y-m-d', time() - (max(1, $days) - 1) * 86400);
        foreach (Db::all("SELECT banner_id, SUM(views) AS v, SUM(clicks) AS c FROM site_banner_stats
                WHERE project_id = ? AND day >= ? AND banner_id IN ($in) GROUP BY banner_id", [\DeepFind\Project::id(), $since, ...array_keys($out)]) as $r) {
            $out[(int) $r['banner_id']] = ['views' => (int) $r['v'], 'clicks' => (int) $r['c'], 'ctr' => null];
        }
        foreach ($out as &$s) {
            $s['ctr'] = $s['views'] > 0 ? round(100 * $s['clicks'] / $s['views'], 1) : null;
        }
        unset($s);
        return $out;
    }

    /** Vues et clics jour par jour d'une bannière (fiche). @return list<array{day:string, views:int, clicks:int}> */
    public static function daily(int $id, int $days): array
    {
        $since = date('Y-m-d', time() - (max(1, $days) - 1) * 86400);
        $rows = [];
        foreach (Db::all('SELECT day, views, clicks FROM site_banner_stats WHERE project_id = ? AND banner_id = ? AND day >= ?',
            [\DeepFind\Project::id(), $id, $since]) as $r) {
            $rows[(string) $r['day']] = ['views' => (int) $r['views'], 'clicks' => (int) $r['clicks']];
        }
        $out = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $d = date('Y-m-d', time() - $i * 86400);
            $out[] = ['day' => $d] + ($rows[$d] ?? ['views' => 0, 'clicks' => 0]);
        }
        return $out;
    }

    /** Résumé lisible des pages : « Toutes les pages », « Page d'accueil ou contient « /nautisme/ » ». */
    public static function describePages(array $b): string
    {
        return Popins::describePages($b);
    }

    /** Résumé de la période : « En continu », « Du 01/12/2026 au 31/12/2026 », « À partir du … », « Jusqu'au … ». */
    public static function describePeriod(array $b): string
    {
        $f = static fn (?string $d) => $d ? date('d/m/Y', (int) strtotime($d)) : '';
        return match (true) {
            $b['starts_at'] && $b['ends_at'] => 'Du ' . $f($b['starts_at']) . ' au ' . $f($b['ends_at']),
            (bool) $b['starts_at'] => 'À partir du ' . $f($b['starts_at']),
            (bool) $b['ends_at'] => 'Jusqu\'au ' . $f($b['ends_at']),
            default => 'En continu',
        };
    }
}
