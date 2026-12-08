<?php

declare(strict_types=1);

namespace DeepFind\Admin;

use DeepFind\Http\Response;
use DeepFind\Rules\Banners;
use DeepFind\Rules\PageRules;
use DeepFind\Rules\PopinTemplates;
use DeepFind\Rules\Popins;

/** Recommandations › Popins : liste (priorité, affichages / clics / fermetures), édition, téléversement d'images. */
final class PopinsController
{
    private const DAYS = [7 => '7 jours', 30 => '30 jours', 90 => '90 jours'];

    public function index(): void
    {
        $lang = Auth::lang();
        $days = (int) ($_GET['days'] ?? 30);
        $days = isset(self::DAYS[$days]) ? $days : 30;
        $list = Popins::all($lang);
        View::render('popins', [
            'active' => 'popins', 'lang' => $lang, 'list' => $list, 'days' => $days, 'dayChoices' => self::DAYS,
            'stats' => Popins::stats(array_column($list, 'id'), $days),
        ], 'Popins');
    }

    public function edit(): void
    {
        $lang = Auth::lang();
        $id = (int) ($_GET['id'] ?? 0);
        $p = $id > 0 ? Popins::find($id, $lang) : null;
        if ($id > 0 && $p === null) {
            Auth::flash('error', 'Popin introuvable.');
            App::back('/admin/popins');
            return;
        }
        $p ??= Popins::blank();
        // nouvelle popin à partir d'un gabarit (page des gabarits, bouton « Créer une popin »)
        $tpl = $p['id'] ? null : PopinTemplates::get((string) ($_GET['template'] ?? ''));
        if ($tpl !== null) {
            $p = ['mode' => 'code', 'html' => $tpl['html'], 'max_width' => $tpl['max_width'], 'min_height' => $tpl['min_height']] + $p;
        }
        View::render('popin_edit', [
            'active' => 'popins', 'p' => $p, 'maxKb' => (int) (Banners::MAX_UPLOAD / 1024), 'urlOps' => PageRules::URL_OPS,
            'stats' => $p['id'] ? Popins::stats([$p['id']], 30)[$p['id']] : null, 'templates' => PopinTemplates::all(),
        ], $p['id'] ? 'Popin « ' . $p['name'] . ' »' : 'Nouvelle popin');
    }

    public function save(): void
    {
        $lang = Auth::lang();
        $in = json_decode((string) ($_POST['payload'] ?? ''), true);
        [$p, $errors] = is_array($in) ? Popins::sanitize($in) : [null, ['Formulaire illisible : rechargez la page.']];
        $id = is_array($in) ? (int) ($in['id'] ?? 0) : 0;
        if ($p === null) {
            Auth::flash('error', implode(' ', $errors));
            App::back('/admin/popins/edit', $id ? ['id' => $id] : []);
            return;
        }
        $id = Popins::save($lang, $p, $id > 0 ? $id : null);
        $notes = [];
        if ($p['mode'] === 'code' && trim((string) ($in['html'] ?? '')) !== $p['html']) {
            $notes[] = 'Le code HTML a été nettoyé (scripts, événements et liens non sûrs retirés).';
        }
        if ($p['reset_memory']) {
            $notes[] = 'Elle sera de nouveau proposée aux visiteurs qui l\'avaient fermée.';
        }
        $missing = [];
        if ($p['mode'] === 'code' && ($skus = \DeepFind\Rules\PopinProducts::skus((string) $p['html'])) !== []) {
            $missing = array_values(array_diff($skus, array_keys(\DeepFind\Rules\PopinProducts::lookup($lang, $skus))));
        }
        Auth::flash($missing ? 'warn' : 'ok', sprintf('Popin « %s » enregistrée%s.', $p['name'], $p['active'] ? ' (visible sur le site d\'ici quelques minutes)' : ', inactive')
            . ($notes ? ' ' . implode(' ', $notes) : '')
            . ($missing ? ' Attention : produit introuvable, masqué ou en rupture de stock (' . implode(', ', $missing) . ') : la popin ne s\'affichera pas tant que la référence n\'est pas vendable.' : ''));
        App::back('/admin/popins/edit', ['id' => $id]);
    }

    public function toggle(): void
    {
        $lang = Auth::lang();
        $p = Popins::find((int) ($_POST['id'] ?? 0), $lang);
        if ($p !== null) {
            Popins::setActive($p['id'], $lang, !$p['active']);
        }
        App::backTo('/admin/popins');
    }

    public function reorder(): void
    {
        Popins::reorder(Auth::lang(), array_map('intval', explode(',', (string) ($_POST['ids'] ?? ''))));
        Auth::flash('ok', 'Ordre enregistré : sur une page, la première popin de la liste qui correspond s\'affiche.');
        App::back('/admin/popins');
    }

    public function delete(): void
    {
        Popins::delete((int) ($_POST['id'] ?? 0), Auth::lang());
        Auth::flash('ok', 'Popin supprimée.');
        App::back('/admin/popins');
    }

    /** Aperçu direct : la popin du formulaire (non enregistrée), nettoyée comme à l'enregistrement, prête pour le widget. JSON. */
    public function preview(): void
    {
        $in = json_decode((string) ($_POST['payload'] ?? ''), true);
        if (is_array($in) && trim((string) ($in['name'] ?? '')) === '') {
            $in['name'] = 'Aperçu';
        }
        [$p, $errors] = is_array($in) ? Popins::sanitize($in) : [null, ['Formulaire illisible : rechargez la page.']];
        if ($p === null) {
            Response::json(['error' => implode(' ', $errors)], 422);
            return;
        }
        $item = Popins::payload(['id' => (int) ($in['id'] ?? 0) ?: 1, 'rev' => 1] + $p);
        $skus = $item['skus'] ?? [];
        unset($item['skus']);
        $note = '';
        if ($skus !== []) {
            // gabarits « Produit » : données du produit telles qu'elles sont dans le dernier import
            $item['products'] = \DeepFind\Rules\PopinProducts::lookup(Auth::lang(), $skus);
            $missing = array_values(array_diff($skus, array_keys($item['products'])));
            if ($missing !== []) {
                $note = 'Produit introuvable, masqué ou en rupture de stock : ' . implode(', ', $missing) . ' — la popin ne s\'affichera pas sur le site tant que la référence n\'est pas vendable.';
            }
        }
        Response::json(['item' => $item] + ($note !== '' ? ['note' => $note] : []));
    }

    /** Téléversement d'une image (JSON : url ou erreur) ; même stockage que les bannières. */
    public function upload(): void
    {
        [$url, $error] = Banners::storeUpload($_FILES['image'] ?? []);
        Response::json($url !== null ? ['url' => $url] : ['error' => $error], $url !== null ? 200 : 422);
    }
    // ---------------------------------------------------------------- Gabarits de popin

    public function templates(): void
    {
        View::render('popin_templates', ['active' => 'popins', 'templates' => PopinTemplates::all()], 'Gabarits de popin');
    }

    /** Création ou modification d'un gabarit enregistré ; ?from=<clé> : nouveau gabarit prérempli (copie d'un gabarit fourni ou enregistré). */
    public function templateEdit(): void
    {
        $id = (int) ($_GET['id'] ?? 0);
        $t = $id > 0 ? PopinTemplates::find($id) : null;
        if ($id > 0 && $t === null) {
            Auth::flash('error', 'Gabarit introuvable.');
            App::back('/admin/popins/templates');
            return;
        }
        if ($t === null) {
            $from = PopinTemplates::get((string) ($_GET['from'] ?? ''));
            $t = ['id' => 0, 'name' => $from ? PopinTemplates::copyName($from['name']) : '', 'html' => $from['html'] ?? '',
                'max_width' => $from['max_width'] ?? 600, 'min_height' => $from['min_height'] ?? 0];
        }
        View::render('popin_template_edit', ['active' => 'popins', 't' => $t, 'maxKb' => (int) (Banners::MAX_UPLOAD / 1024)],
            $t['id'] ? 'Gabarit « ' . $t['name'] . ' »' : 'Nouveau gabarit de popin');
    }

    /**
     * Enregistrement d'un gabarit : formulaire de la page du gabarit, ou appel JSON depuis l'éditeur d'une popin
     * (« Enregistrer comme gabarit » ; un gabarit du même nom n'est remplacé qu'avec replace=1).
     */
    public function templateSave(): void
    {
        $json = str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
        $id = (int) ($_POST['id'] ?? 0);
        [$t, $errors] = PopinTemplates::sanitize($_POST);
        $same = $t !== null ? PopinTemplates::idByName($t['name']) : null;
        if ($t !== null && $same !== null && $same !== $id) {
            if ($json && !empty($_POST['replace'])) {
                $id = $same;
            } else {
                $errors[] = sprintf('Un gabarit s\'appelle déjà « %s ».', $t['name']) . ($json ? '' : ' Choisissez un autre nom.');
                if ($json) {
                    Response::json(['error' => $errors[0], 'exists' => true]); // réponse normale : l'éditeur demande s'il faut le remplacer
                    return;
                }
                $t = null;
            }
        }
        if ($t === null) {
            if ($json) {
                Response::json(['error' => implode(' ', $errors)], 422);
                return;
            }
            Auth::flash('error', implode(' ', $errors));
            App::back('/admin/popins/templates/edit', $id ? ['id' => $id] : []);
            return;
        }
        $id = PopinTemplates::save($t, $id > 0 ? $id : null);
        if ($json) {
            Response::json(['item' => PopinTemplates::find($id)]);
            return;
        }
        Auth::flash('ok', sprintf('Gabarit « %s » enregistré : il est proposé dans le bouton « Gabarits » de l\'éditeur des popins.', $t['name']));
        App::back('/admin/popins/templates/edit', ['id' => $id]);
    }

    /** Copie d'un gabarit (fourni ou enregistré) dans « Mes gabarits ». */
    public function templateDuplicate(): void
    {
        $from = PopinTemplates::get((string) ($_POST['key'] ?? ''));
        if ($from === null) {
            Auth::flash('error', 'Gabarit introuvable.');
            App::back('/admin/popins/templates');
            return;
        }
        $id = PopinTemplates::save(['name' => PopinTemplates::copyName($from['name'])] + $from, null);
        Auth::flash('ok', 'Copie créée : modifiez-la puis enregistrez.');
        App::back('/admin/popins/templates/edit', ['id' => $id]);
    }

    public function templateDelete(): void
    {
        $t = PopinTemplates::find((int) ($_POST['id'] ?? 0));
        if ($t !== null && PopinTemplates::delete($t['id'])) {
            Auth::flash('ok', sprintf('Gabarit « %s » supprimé (les popins créées avec lui ne changent pas).', $t['name']));
        }
        App::back('/admin/popins/templates');
    }
}
