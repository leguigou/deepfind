<?php

declare(strict_types=1);

namespace DeepFind\Admin;

use DeepFind\Rules\Banners;
use DeepFind\Rules\PageRules;
use DeepFind\Rules\SiteBanners;

/**
 * Recommandations › Bannières du site : liste (recherche, statut selon les dates, vues / clics / CTR, ordre), fiche,
 * duplication, téléversement d'images (même stockage que les bannières de recherche).
 */
final class SiteBannersController
{
    private const DAYS = [7 => '7 jours', 30 => '30 jours', 90 => '90 jours'];

    public function index(): void
    {
        $lang = Auth::lang();
        $days = (int) ($_GET['days'] ?? 30);
        $days = isset(self::DAYS[$days]) ? $days : 30;
        $q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100, 'UTF-8');
        $status = (string) ($_GET['status'] ?? '');
        $status = isset(SiteBanners::STATUSES[$status]) ? $status : '';
        $list = SiteBanners::search($lang, $q, $status);
        View::render('site_banners', [
            'active' => 'site_banners', 'lang' => $lang, 'list' => $list, 'days' => $days, 'dayChoices' => self::DAYS,
            'slotNames' => array_column(\DeepFind\Rules\SiteBannerSlots::all(), 'name', 'id'),
            'q' => $q, 'status' => $status, 'counts' => SiteBanners::counts($lang),
            'stats' => SiteBanners::stats(array_column($list, 'id'), $days),
            // glisser-déposer seulement sur la liste complète (un ordre partiel mélangerait les rangs)
            'sortable' => $q === '' && $status === '',
        ], 'Bannières du site');
    }

    public function edit(): void
    {
        $lang = Auth::lang();
        $id = (int) ($_GET['id'] ?? 0);
        $b = $id > 0 ? SiteBanners::find($id, $lang) : null;
        if ($id > 0 && $b === null) {
            Auth::flash('error', 'Bannière introuvable.');
            App::back('/admin/site-banners');
            return;
        }
        $b ??= SiteBanners::blank();
        View::render('site_banner_edit', [
            'active' => 'site_banners', 'b' => $b, 'maxKb' => (int) (Banners::MAX_UPLOAD / 1024), 'urlOps' => PageRules::URL_OPS,
            'slots' => \DeepFind\Rules\SiteBannerSlots::all(),
            'stats' => $b['id'] ? SiteBanners::stats([$b['id']], 30)[$b['id']] : null,
            'daily' => $b['id'] ? SiteBanners::daily($b['id'], 30) : [],
        ], $b['id'] ? 'Bannière du site « ' . $b['name'] . ' »' : 'Nouvelle bannière du site');
    }

    public function save(): void
    {
        $lang = Auth::lang();
        $in = json_decode((string) ($_POST['payload'] ?? ''), true);
        [$b, $errors] = is_array($in) ? SiteBanners::sanitize($in) : [null, ['Formulaire illisible : rechargez la page.']];
        $id = is_array($in) ? (int) ($in['id'] ?? 0) : 0;
        if ($b === null) {
            Auth::flash('error', implode(' ', $errors));
            App::back('/admin/site-banners/edit', $id ? ['id' => $id] : []);
            return;
        }
        $id = SiteBanners::save($lang, $b, $id > 0 ? $id : null);
        $notes = [];
        if ($b['mode'] === 'code' && trim((string) ($in['html'] ?? '')) !== $b['html']) {
            $notes[] = 'Le code HTML a été nettoyé (scripts, événements et liens non sûrs retirés).';
        }
        if (trim((string) ($in['custom_css'] ?? '')) !== $b['custom_css']) {
            $notes[] = 'Le CSS a été nettoyé (balises, imports et expressions retirés).';
        }
        $st = SiteBanners::status(SiteBanners::find($id, $lang) ?? $b + ['id' => $id]);
        $when = ['live' => ' (visible sur le site d\'ici quelques minutes)', 'scheduled' => ', programmée', 'ended' => ', période terminée', 'off' => ', désactivée'][$st];
        Auth::flash('ok', sprintf('Bannière « %s » enregistrée%s.', $b['name'], $when) . ($notes ? ' ' . implode(' ', $notes) : ''));
        App::back('/admin/site-banners/edit', ['id' => $id]);
    }

    public function duplicate(): void
    {
        $lang = Auth::lang();
        $new = SiteBanners::duplicate((int) ($_POST['id'] ?? 0), $lang);
        if ($new === null) {
            Auth::flash('error', 'Bannière introuvable.');
            App::back('/admin/site-banners');
            return;
        }
        Auth::flash('ok', 'Copie créée, désactivée : vérifiez-la puis activez-la.');
        App::back('/admin/site-banners/edit', ['id' => $new]);
    }

    public function toggle(): void
    {
        $lang = Auth::lang();
        $b = SiteBanners::find((int) ($_POST['id'] ?? 0), $lang);
        if ($b !== null) {
            SiteBanners::setActive($b['id'], $lang, !$b['active']);
        }
        App::backTo('/admin/site-banners');
    }

    public function reorder(): void
    {
        SiteBanners::reorder(Auth::lang(), array_map('intval', explode(',', (string) ($_POST['ids'] ?? ''))));
        Auth::flash('ok', 'Ordre enregistré : à un même emplacement, les bannières s\'affichent dans cet ordre.');
        App::back('/admin/site-banners');
    }

    public function delete(): void
    {
        SiteBanners::delete((int) ($_POST['id'] ?? 0), Auth::lang());
        Auth::flash('ok', 'Bannière supprimée.');
        App::back('/admin/site-banners');
    }

    /** Téléversement d'une image (JSON : url ou erreur) ; même stockage que les bannières de recherche. */
    public function upload(): void
    {
        [$url, $error] = Banners::storeUpload($_FILES['image'] ?? []);
        \DeepFind\Http\Response::json($url !== null ? ['url' => $url] : ['error' => $error], $url !== null ? 200 : 422);
    }
}
