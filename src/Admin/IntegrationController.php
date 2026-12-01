<?php

declare(strict_types=1);

namespace DeepFind\Admin;

use DeepFind\Config;
use DeepFind\Db;
use DeepFind\Meili\MeiliClient;
use DeepFind\Search\IndexSettings;
use DeepFind\Widget\WidgetConfig;

/** Intégration du widget sur le site : layers (affichage), filtres, options de tri, code à ajouter au site. */
final class IntegrationController
{
    public const TABS = ['layers' => 'Layers', 'filters' => 'Filtres', 'sorts' => 'Options de tri'];

    public function index(): void
    {
        $tab = (string) ($_GET['tab'] ?? 'layers');
        $tab = isset(self::TABS[$tab]) ? $tab : 'layers';
        $lang = Auth::lang();
        $layers = WidgetConfig::layers();
        View::render('integration', [
            'active' => 'integration',
            'tab' => $tab,
            'lang' => $lang,
            'layers' => $layers,
            'filters' => WidgetConfig::filters($lang),
            'addable' => WidgetConfig::addableFilters($lang),
            'sorts' => WidgetConfig::sorts($lang),
            'sortItems' => WidgetConfig::sortItems($lang),
            // favori « Tester DeepFind » : clés actives (avec leurs domaines) et jeton d'aperçu de chaque layer
            'testKeys' => Db::all('SELECT name, public_key, allowed_origins FROM api_keys WHERE project_id = ? AND active = 1 ORDER BY id', [\DeepFind\Project::id()]),
            'previewTokens' => array_combine(array_column($layers, 'id'), array_map(static fn ($l) => WidgetConfig::previewToken($l['id']), $layers)) ?: [],
            'firstKey' => (string) (Db::value('SELECT public_key FROM api_keys WHERE project_id = ? AND active = 1 ORDER BY id LIMIT 1', [\DeepFind\Project::id()]) ?? ''),
            'appUrl' => rtrim((string) Config::get('APP_URL', ''), '/'),
        ], 'Intégration');
    }

    /** Paramètres d'un layer : options, identité de marque, personnalisation avancée. */
    public function layer(): void
    {
        $l = WidgetConfig::layer((int) ($_GET['id'] ?? 0));
        if ($l === null) {
            Auth::flash('error', 'Layer introuvable.');
            App::back('/admin/integration');
            return;
        }
        View::render('integration_layer', ['active' => 'integration', 'layer' => $l], 'Paramètres du layer');
    }

    public function createLayer(): void
    {
        $id = WidgetConfig::createLayer((string) ($_POST['name'] ?? ''), (string) ($_POST['type'] ?? 'below'));
        $l = WidgetConfig::layer($id);
        Auth::flash('ok', 'Layer « ' . ($l['name'] ?? '') . ' » créé' . (!empty($l['active']) ? ' et activé.' : '. Activez-le pour l\'utiliser sur le site.'));
        App::back('/admin/integration/layer', ['id' => $id]);
    }

    public function saveLayer(): void
    {
        $id = (int) ($_POST['id'] ?? 0);
        $l = WidgetConfig::layer($id);
        if ($l === null) {
            App::back('/admin/integration');
            return;
        }
        $settings = array_intersect_key($_POST, array_flip(['input', 'container', 'gap', 'max_width', 'max_width_unit', 'cols_desktop', 'cols_mobile', 'per_page_desktop', 'per_page_mobile', 'min_chars', 'logo', 'color_primary', 'color_contrast', 'color_text', 'css', 'css_mobile', 'card_template', 'card_template_mobile', 'card_link']));
        $settings['url_state'] = isset($_POST['url_state']);
        $type = isset(WidgetConfig::TYPES[$_POST['type'] ?? '']) ? (string) $_POST['type'] : $l['type'];
        if ($type === 'embedded' && trim((string) ($settings['container'] ?? '')) === '') {
            Auth::flash('error', 'Layer intégré : indiquez le sélecteur CSS du bloc du site dans lequel afficher les résultats.');
            App::back('/admin/integration/layer', ['id' => $id]);
            return;
        }
        $logo = trim((string) ($settings['logo'] ?? ''));
        WidgetConfig::saveLayer($id, (string) ($_POST['name'] ?? ''), $type, $settings);
        $saved = WidgetConfig::layer($id)['settings'];
        if ($logo !== '' && $saved['logo'] === '') {
            Auth::flash('error', 'Logo ignoré : indiquez une adresse complète en https://');
        }
        $changed = static fn (string $k) => trim((string) ($settings[$k] ?? '')) !== '' && $saved[$k] !== trim((string) $settings[$k]);
        if ($changed('card_template') || $changed('card_template_mobile')) {
            Auth::flash('warn', 'Modèle de carte produit : des balises ou attributs non autorisés (scripts, événements, liens javascript…) ont été retirés.');
        }
        $link = trim((string) ($settings['card_link'] ?? ''));
        if ($link !== '' && $link !== '{{url}}' && $saved['card_link'] === '') {
            Auth::flash('error', 'Lien de la carte refusé (lien par défaut {{url}} conservé) : il doit commencer par {{url}}, {{url_path}}, https:// ou /, '
                . 'sans espace ni guillemet, avec les seules variables {{url}}, {{url_path}}, {{sku}}, {{id}}.');
        }
        Auth::flash('ok', 'Layer enregistré (pris en compte sur le site sous 5 minutes).');
        App::back('/admin/integration/layer', ['id' => $id]);
    }

    public function activateLayer(): void
    {
        $id = (int) ($_POST['id'] ?? 0);
        $on = ($_POST['active'] ?? '') === '1';
        WidgetConfig::activateLayer($id, $on);
        Auth::flash('ok', $on ? 'Layer activé (pris en compte sur le site sous 5 minutes).'
            : 'Layer désactivé : le widget reprend l\'affichage par défaut (sous la barre de recherche).');
        App::backTo('/admin/integration');
    }

    public function deleteLayer(): void
    {
        WidgetConfig::deleteLayer((int) ($_POST['id'] ?? 0));
        Auth::flash('ok', 'Layer supprimé.');
        App::back('/admin/integration');
    }

    public function saveFilters(): void
    {
        $in = json_decode((string) ($_POST['payload'] ?? '[]'), true);
        WidgetConfig::saveFilters(Auth::lang(), is_array($in) ? $in : []);
        Auth::flash('ok', ($_POST['removed'] ?? '') !== '' ? 'Filtre retiré.' : 'Filtres enregistrés.');
        App::back('/admin/integration', ['tab' => 'filters']);
    }

    /** Fenêtre « Ajouter un filtre » : ajouté à la fin de la liste. */
    public function addFilter(): void
    {
        $lang = Auth::lang();
        $code = (string) ($_POST['code'] ?? '');
        if (!isset(WidgetConfig::addableFilters($lang)[$code])) {
            Auth::flash('error', 'Choisissez un champ disponible.');
            App::back('/admin/integration', ['tab' => 'filters']);
            return;
        }
        // les réglages des filtres existants sont gardés tels quels (valeurs masquées comprises)
        $list = array_map(static fn ($f) => ['code' => $f['code'], 'label' => $f['label'], 'visible' => $f['visible'], 'limit' => $f['limit'], 'open' => $f['open'], 'order' => $f['order'], 'hidden' => $f['hidden'] ?? []], WidgetConfig::filters($lang));
        $list[] = ['code' => $code, 'label' => (string) ($_POST['label'] ?? ''), 'visible' => isset($_POST['visible']), 'limit' => (int) ($_POST['limit'] ?? 0), 'open' => isset($_POST['open']), 'order' => (string) ($_POST['order'] ?? '')];
        WidgetConfig::saveFilters($lang, $list);
        Auth::flash('ok', 'Filtre ajouté.');
        App::back('/admin/integration', ['tab' => 'filters']);
    }

    /**
     * Fenêtre « Valeurs masquées » : valeurs proposées par un filtre (les plus fréquentes, 100 au plus) avec leur nombre de
     * produits, pour montrer en direct celles que les règles saisies masquent.
     */
    public function filterValues(): void
    {
        $lang = Auth::lang();
        $code = (string) ($_GET['code'] ?? '');
        $known = array_column(WidgetConfig::filters($lang), 'code');
        $field = $code === 'brand' ? 'brand' : ($code === 'category' ? 'category_names' : (str_starts_with($code, 'attr.') ? $code : ''));
        if ($field === '' || !in_array($code, $known, true)) {
            \DeepFind\Http\Response::json(['values' => [], 'truncated' => false]);
            return;
        }
        $values = [];
        try {
            $res = MeiliClient::search()->multiSearch([['indexUid' => Config::productIndex($lang), 'q' => '', 'limit' => 0, 'facets' => [$field]]]);
            foreach ($res[0]['facetDistribution'][$field] ?? [] as $v => $n) {
                $values[] = ['value' => (string) $v, 'count' => (int) $n];
            }
        } catch (\Throwable) {
            // index absent : la fenêtre fonctionne sans aperçu
        }
        usort($values, static fn ($a, $b) => $b['count'] <=> $a['count'] ?: strnatcasecmp($a['value'], $b['value']));
        \DeepFind\Http\Response::json(['values' => $values, 'truncated' => count($values) >= 100]);
    }

    public function saveSorts(): void
    {
        $in = json_decode((string) ($_POST['payload'] ?? '{}'), true);
        $in = is_array($in) ? $in : [];
        WidgetConfig::saveSorts(Auth::lang(), (string) ($in['relevance'] ?? ''), is_array($in['items'] ?? null) ? $in['items'] : []);
        $msg = 'Options de tri enregistrées.';
        // Les champs choisis doivent être triables dans le moteur : mis à jour tout de suite si besoin (sinon au prochain import complet)
        try {
            $meili = MeiliClient::admin();
            $updated = false;
            foreach (Auth::langs() as $l) {
                $uid = Config::productIndex($l);
                if ($meili->getIndex($uid) === null) {
                    continue;
                }
                $have = $meili->getSettings($uid)['sortableAttributes'] ?? [];
                if (array_diff(IndexSettings::SORTABLE, $have) !== []) {
                    $meili->updateSettings($uid, ['sortableAttributes' => IndexSettings::SORTABLE]);
                    $updated = true;
                }
            }
            if ($updated) {
                $msg .= ' Le moteur rend les nouveaux champs triables (quelques minutes sur un gros catalogue) ; d\'ici là, ces tris peuvent échouer.';
            }
        } catch (\Throwable $e) {
            Auth::flash('error', 'Le moteur n\'a pas pu être mis à jour (' . $e->getMessage() . ') : les nouveaux tris fonctionneront après le prochain import complet.');
        }
        Auth::flash('ok', $msg);
        App::back('/admin/integration', ['tab' => 'sorts']);
    }
}
