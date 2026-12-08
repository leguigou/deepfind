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

    /**
     * Sélecteur de produit de l'éditeur (gabarits « Produit ») : recherche par nom, SKU, SKU enfant ou EAN dans le catalogue de la langue.
     * JSON : items [{ref (référence à enregistrer), sku, child (SKU enfant trouvé), name, brand, image, url, price, final_price, …}].
     */
    public function products(): void
    {
        session_write_close();
        $q = trim(preg_replace('/\s+/u', ' ', (string) ($_GET['q'] ?? '')) ?? '');
        if ($q === '' || mb_strlen($q) > 100) {
            Response::json(['items' => []]);
            return;
        }
        $lang = Auth::lang();
        $up = mb_strtoupper($q, 'UTF-8');
        $fields = ['sku', 'name', 'brand', 'image', 'url', 'price', 'final_price', 'has_price_range', 'on_sale', 'discount_percent', 'in_stock', 'is_new',
            'rating', 'reviews_count', 'available', 'all_skus', 'all_eans'];
        try {
            $res = \DeepFind\Meili\MeiliClient::search()->multiSearch([
                ['indexUid' => \DeepFind\Config::productIndex($lang), 'q' => '', 'limit' => 1, 'attributesToRetrieve' => $fields,
                    'filter' => [[\DeepFind\Search\Filter::eq('all_skus', $up), \DeepFind\Search\Filter::eq('all_eans', $q)]]],
                ['indexUid' => \DeepFind\Config::productIndex($lang), 'q' => $q, 'limit' => 8, 'attributesToRetrieve' => $fields],
            ]);
        } catch (\Throwable $e) {
            Response::json(['items' => [], 'error' => 'Recherche du catalogue indisponible pour le moment.']);
            return;
        }
        $items = [];
        foreach ([...($res[0]['hits'] ?? []), ...($res[1]['hits'] ?? [])] as $h) {
            $sku = (string) ($h['sku'] ?? '');
            if ($sku === '' || isset($items[$sku])) {
                continue;
            }
            $skus = array_map(static fn ($s) => mb_strtoupper((string) $s, 'UTF-8'), (array) ($h['all_skus'] ?? []));
            // référence saisie = SKU enfant de ce produit : c'est elle qui est enregistrée (même produit, déclinaison précise)
            $child = $up !== mb_strtoupper($sku, 'UTF-8') && in_array($up, $skus, true) ? $up : '';
            $items[$sku] = ['ref' => $child !== '' ? $child : $sku, 'sku' => $sku, 'child' => $child,
                'name' => (string) ($h['name'] ?? ''), 'brand' => (string) ($h['brand'] ?? ''), 'image' => (string) ($h['image'] ?? ''), 'url' => (string) ($h['url'] ?? ''),
                'price' => (float) ($h['price'] ?? 0), 'final_price' => (float) ($h['final_price'] ?? 0), 'has_price_range' => !empty($h['has_price_range']),
                'on_sale' => !empty($h['on_sale']), 'discount_percent' => (int) ($h['discount_percent'] ?? 0), 'in_stock' => !empty($h['in_stock']),
                'is_new' => !empty($h['is_new']), 'rating' => (float) ($h['rating'] ?? 0), 'reviews_count' => (int) ($h['reviews_count'] ?? 0),
                'available' => (int) ($h['available'] ?? 1) !== 0];
        }
        Response::json(['items' => array_values($items)]);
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
