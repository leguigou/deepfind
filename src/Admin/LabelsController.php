<?php

declare(strict_types=1);

namespace DeepFind\Admin;

use DeepFind\Config;
use DeepFind\Meili\MeiliClient;
use DeepFind\Rules\BoostRules;
use DeepFind\Rules\Labels;

/**
 * Recommandations › Libellés produits : liste par emplacement, priorité (glisser-déposer) et nombre maximum par emplacement,
 * fiche d'un libellé (texte, conditions, emplacement sur la grille 3 × 3, style CSS avec aperçu en direct).
 */
final class LabelsController
{
    /** Produits d'exemple de l'aperçu (avec image). */
    private const SAMPLES = 24;

    public function index(): void
    {
        $lang = Auth::lang();
        View::render('labels', [
            'active' => 'labels', 'lang' => $lang, 'list' => Labels::all($lang), 'maxes' => Labels::maxes($lang), 'inset' => Labels::inset($lang),
        ], 'Libellés produits');
    }

    public function edit(): void
    {
        $lang = Auth::lang();
        $id = (int) ($_GET['id'] ?? 0);
        $l = $id > 0 ? Labels::find($lang, $id) : null;
        if ($id > 0 && $l === null) {
            Auth::flash('error', 'Libellé introuvable.');
            App::back('/admin/labels');
            return;
        }
        $l ??= ['id' => 0, 'name' => '', 'text' => '', 'css' => Labels::DEFAULT_CSS, 'position' => 'tl', 'active' => true, 'starts_at' => null, 'ends_at' => null,
            'match_all' => true, 'conditions' => []];
        $fields = [];
        foreach (BoostRules::fields($lang) as $code => [$label, $type]) {
            $fields[] = ['code' => $code, 'label' => $label, 'type' => $type, 'static' => BoostRules::STATIC_VALUES[$code] ?? null];
        }
        // autres libellés : affichables dans l'aperçu pour voir les chevauchements
        $others = array_values(array_filter(Labels::all($lang), static fn ($o) => $o['id'] !== $l['id'] && $o['active']));
        View::render('label_edit', [
            'active' => 'labels', 'lang' => $lang, 'l' => $l, 'fields' => $fields, 'others' => $others,
            'samples' => $this->samples($lang, $l, $matched), 'matched' => $matched, 'maxes' => Labels::maxes($lang), 'inset' => Labels::inset($lang),
        ], $l['id'] ? 'Libellé « ' . $l['name'] . ' »' : 'Nouveau libellé');
    }

    /**
     * Produits d'exemple pour l'aperçu : ceux qui portent déjà ce libellé d'abord (conditions enregistrées).
     * @return list<array{name:string, brand:string, image:string, price:float, discount:int, match:bool}>
     */
    private function samples(string $lang, array $l, ?int &$matched = null): array
    {
        $matched = 0;
        try {
            // 1000 produits les plus vendus parcourus : ceux qui remplissent les conditions passent en premier
            $res = MeiliClient::search()->multiSearch([['indexUid' => Config::productIndex($lang), 'q' => '', 'limit' => 1000,
                'filter' => ['available != 0'], 'sort' => ['biz_score:desc'],
                'attributesToRetrieve' => ['id', 'image', 'price', ...BoostRules::DOC_FIELDS]]]);
        } catch (\Throwable) {
            return [];
        }
        $match = [];
        $other = [];
        foreach ($res[0]['hits'] ?? [] as $h) {
            if (empty($h['image'])) {
                continue;
            }
            $ok = $l['conditions'] !== [] && Labels::forDoc([$l + ['active' => true]], $h, 1) !== [];
            $p = ['name' => (string) ($h['name'] ?? ''), 'brand' => (string) ($h['brand'] ?? ''), 'image' => (string) $h['image'],
                'price' => (float) ($h['final_price'] ?? 0), 'discount' => (int) round((float) ($h['discount_percent'] ?? 0)), 'match' => $ok,
                'attr' => is_array($h['attr'] ?? null) ? $h['attr'] : (object) []];
            if ($ok) {
                $matched++;
                $match[] = $p;
            } else {
                $other[] = $p;
            }
        }
        return array_slice([...array_slice($match, 0, self::SAMPLES), ...$other], 0, self::SAMPLES);
    }

    /** Aperçu en direct : produits d'exemple selon les conditions en cours de saisie (pas encore enregistrées). */
    public function samplesLive(): void
    {
        $lang = Auth::lang();
        $in = json_decode((string) ($_POST['payload'] ?? ''), true);
        $in = is_array($in) ? $in : [];
        $errors = [];
        $conds = BoostRules::sanitizeConditions((array) ($in['conditions'] ?? []), $lang, $errors);
        $l = ['id' => 0, 'active' => true, 'text' => mb_substr((string) ($in['text'] ?? ''), 0, 60, 'UTF-8'), 'position' => 'tl',
            'match_all' => ($in['match'] ?? 'all') !== 'any', 'conditions' => $conds];
        $samples = $this->samples($lang, $l, $matched);
        \DeepFind\Http\Response::json(['samples' => $samples, 'matched' => $matched, 'conditions' => count($conds)]);
    }

    public function save(): void
    {
        $lang = Auth::lang();
        $in = json_decode((string) ($_POST['payload'] ?? ''), true);
        [$l, $errors] = is_array($in) ? Labels::sanitize($in, $lang) : [null, ['Formulaire illisible : rechargez la page.']];
        $id = is_array($in) ? (int) ($in['id'] ?? 0) : 0;
        if ($l === null) {
            Auth::flash('error', implode(' ', $errors));
            App::back('/admin/labels/edit', $id ? ['id' => $id] : []);
            return;
        }
        if ($id > 0 && Labels::find($lang, $id) === null) {
            Auth::flash('error', 'Libellé introuvable.');
            App::back('/admin/labels');
            return;
        }
        $raw = trim((string) ($in['css'] ?? ''));
        $id = Labels::save($lang, $l, $id > 0 ? $id : null);
        if ($raw !== '' && preg_replace('/\s+/', '', $raw) !== preg_replace('/\s+/', '', $l['css'])) {
            Auth::flash('error', 'Une partie du style a été retirée : seules les déclarations CSS sont acceptées (ex. « color: #fff; »), '
                . 'sans accolade, sans @, et url() uniquement en https://.');
        }
        Auth::flash('ok', sprintf('Libellé « %s » enregistré%s.', $l['name'], $l['active'] ? ' (visible sur le site d\'ici quelques minutes)' : ', inactif'));
        App::back('/admin/labels/edit', ['id' => $id]);
    }

    public function toggle(): void
    {
        $lang = Auth::lang();
        $l = Labels::find($lang, (int) ($_POST['id'] ?? 0));
        if ($l !== null) {
            Labels::setActive($lang, $l['id'], !$l['active']);
        }
        App::backTo('/admin/labels');
    }

    public function reorder(): void
    {
        Labels::reorder(Auth::lang(), explode(',', (string) ($_POST['ids'] ?? '')));
        Auth::flash('ok', 'Priorité enregistrée : si un produit a plus de libellés à un emplacement que son maximum, les premiers sont affichés.');
        App::back('/admin/labels');
    }

    public function settings(): void
    {
        $lang = Auth::lang();
        if (isset($_POST['inset'])) {
            Labels::setInset($lang, (int) $_POST['inset']);
            Auth::flash('ok', sprintf('Marge autour des libellés : %d px.', Labels::inset($lang)));
            App::back('/admin/labels');
            return;
        }
        $pos = (string) ($_POST['position'] ?? '');
        if (!isset(Labels::POSITIONS[$pos])) {
            Auth::flash('error', 'Emplacement inconnu.');
            App::back('/admin/labels');
            return;
        }
        Labels::setMax($lang, $pos, (int) ($_POST['max'] ?? Labels::MAX_DEFAULT));
        Auth::flash('ok', sprintf('%s : au plus %d libellé(s) par produit.', Labels::POSITIONS[$pos], Labels::maxes($lang)[$pos]));
        App::back('/admin/labels');
    }

    public function delete(): void
    {
        $lang = Auth::lang();
        $l = Labels::find($lang, (int) ($_POST['id'] ?? 0));
        if ($l !== null) {
            Labels::delete($lang, $l['id']);
            Auth::flash('ok', sprintf('Libellé « %s » supprimé.', $l['name']));
        }
        App::back('/admin/labels');
    }
}
