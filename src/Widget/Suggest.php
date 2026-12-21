<?php

declare(strict_types=1);

namespace DeepFind\Widget;

use DeepFind\Db;
use DeepFind\Logging\Journeys;
use DeepFind\Meili\MeiliClient;
use DeepFind\Search\SearchRequest;
use DeepFind\Search\SearchService;
use DeepFind\Settings;
use DeepFind\Store\Store;

/**
 * Clic dans le champ de recherche vide (Paramètres › Moteur de recherche) : recherches populaires (automatiques ou liste choisie)
 * et les N premiers produits du catalogue, classés par le moteur avec les mêmes règles qu'une recherche
 * (score métier, règles de boost, produits désactivés exclus), ou selon un tri choisi.
 */
final class Suggest
{
    public const QUERY_MODES = ['off' => 'Ne pas afficher', 'auto' => 'Les plus fréquentes (automatique)', 'list' => 'Liste choisie'];
    /** Ordre des produits : « relevance » = ordre du moteur ; sinon tri « champ:ordre » (WidgetConfig::SORT_FIELDS). */
    public const SORTS = [
        'relevance' => 'Ordre du moteur (score métier et règles de boost, comme une recherche)',
        'sales:desc' => 'Meilleures ventes (30 jours)',
        'created:desc' => 'Nouveautés',
        'discount:desc' => 'Plus grosses remises',
        'rating:desc' => 'Mieux notés',
        'price:asc' => 'Prix croissant',
        'price:desc' => 'Prix décroissant',
    ];
    /** Recherches automatiques : faites par au moins N visiteurs différents (évite les fautes de frappe et les recherches personnelles). */
    public const MIN_VISITORS = 3;
    /** Jamais moins de 2 visiteurs : une recherche faite par une seule personne peut être personnelle. */
    public const MIN_VISITORS_FLOOR = 2;
    public const PERIODS = [7 => '7 derniers jours', 30 => '30 derniers jours', 90 => '90 derniers jours'];
    public const MAX_QUERIES = 12;
    public const MAX_PRODUCTS = 24;
    /** Total maximum avec le chargement au défilement. */
    public const MAX_TOTAL = 240;
    public const DISPLAYS = ['grid' => 'Grille (comme les résultats)', 'slider' => 'Slider (rangée qui défile, avec flèches)'];
    /** Colonne de gauche : blocs proposés, dans l'ordre par défaut. */
    public const SIDE_TYPES = [
        'recent' => 'Dernières recherches du visiteur',
        'popular' => 'Recherches populaires',
        'category' => 'Catégories',
        'attr' => 'Valeurs d\'un attribut',
        'posts' => 'Articles de blog',
    ];
    public const SIDE_MAX_ITEMS = 20;
    public const SIDE_MAX_RECENT = 10;

    public static function queryMode(): string
    {
        $m = Settings::get('widget_focus_queries');
        return isset(self::QUERY_MODES[$m]) ? $m : 'off';
    }

    /** Dernières recherches du visiteur en pastilles au-dessus des produits : nombre affiché (0 = non). */
    public static function recentTop(): int
    {
        return max(0, min(self::SIDE_MAX_RECENT, Settings::int('widget_focus_recent_top')));
    }

    public static function productCount(): int
    {
        return max(0, min(self::MAX_PRODUCTS, Settings::int('widget_focus_count')));
    }

    /** Chargement de la suite au défilement : total maximum (0 = pas de suite). */
    public static function maxTotal(): int
    {
        if (Settings::int('widget_focus_more') !== 1) {
            return 0;
        }
        return max(self::productCount(), min(self::MAX_TOTAL, Settings::int('widget_focus_max') ?: 96));
    }

    public static function display(): string
    {
        $d = Settings::get('widget_focus_display');
        return isset(self::DISPLAYS[$d]) ? $d : 'grid';
    }

    /**
     * Filtre par page (Optimisations › Filtres par page) de l'adresse visitée pour les produits proposés à l'ouverture :
     * les filtres « uniquement à l'ouverture » s'appliquent toujours, les filtres « partout » si l'option est active.
     */
    public static function pageRule(string $lang, string $page): ?array
    {
        if (trim($page) === '') {
            return null;
        }
        $rule = \DeepFind\Rules\PageRules::match($lang, $page, 'initial');
        if ($rule !== null && $rule['scope'] !== 'initial' && Settings::int('widget_focus_page_rule') !== 1) {
            return null;
        }
        return $rule;
    }

    /**
     * Réglage de la colonne de gauche : les 5 blocs dans l'ordre choisi, affichés ou non.
     * @return list<array{type: string, on: bool, title: string, count: int, code: string, values: list<string>, cat: string}>
     */
    public static function sideConfig(): array
    {
        return self::sanitizeSide(Settings::json('widget_focus_side'));
    }

    /** @return list<array{type: string, on: bool, title: string, count: int, code: string, values: list<string>, cat: string}> */
    public static function sanitizeSide(array $in): array
    {
        $out = [];
        foreach ($in as $b) {
            if (!is_array($b) || !isset(self::SIDE_TYPES[$b['type'] ?? '']) || isset($out[$b['type']])) {
                continue;
            }
            $out[$b['type']] = self::sideBlock($b);
        }
        foreach (array_keys(self::SIDE_TYPES) as $type) {
            $out[$type] ??= self::sideBlock(['type' => $type]);
        }
        return array_values($out);
    }

    private static function sideBlock(array $b): array
    {
        $type = (string) $b['type'];
        $max = $type === 'recent' ? self::SIDE_MAX_RECENT : self::SIDE_MAX_ITEMS;
        $values = [];
        foreach (is_array($b['values'] ?? null) ? $b['values'] : (preg_split('/[\r\n]+/', (string) ($b['values'] ?? '')) ?: []) as $v) {
            $v = mb_substr(trim((string) $v), 0, 190);
            if ($v !== '' && !in_array($v, $values, true)) {
                $values[] = $v;
            }
        }
        $code = (string) ($b['code'] ?? '');
        return [
            'type' => $type,
            'on' => !empty($b['on']),
            'title' => mb_substr(trim((string) ($b['title'] ?? '')), 0, 80),
            'count' => max(1, min($max, (int) ($b['count'] ?? 0) ?: ($type === 'recent' ? 5 : 8))),
            'code' => preg_match('/^[A-Za-z0-9_.-]{1,64}$/', $code) ? $code : '',
            'values' => in_array($type, ['category', 'attr'], true) ? array_slice($values, 0, self::SIDE_MAX_ITEMS) : [],
            'cat' => $type === 'posts' ? mb_substr(trim((string) ($b['cat'] ?? '')), 0, 190) : '',
        ];
    }

    /** Le bloc « Recherches populaires » est dans la colonne de gauche (sinon : boutons au-dessus des produits). */
    public static function popularInSide(): bool
    {
        foreach (self::sideConfig() as $b) {
            if ($b['type'] === 'popular') {
                return $b['on'];
            }
        }
        return false;
    }

    /**
     * Colonne de gauche envoyée au widget (blocs affichés, dans l'ordre) :
     * recent = le widget lit l'historique du visiteur (navigateur) ; facet = catégories ou valeurs d'attribut (clic : résultats filtrés).
     * @return list<array>
     */
    public static function side(string $lang): array
    {
        $conf = array_values(array_filter(self::sideConfig(), static fn ($b) => $b['on']));
        if ($conf === []) {
            return [];
        }
        $store = Store::get();
        $key = 'suggests:' . \DeepFind\Project::id() . ':' . $lang . ':' . md5((string) json_encode($conf)) . ':' . \DeepFind\CacheVersion::get();
        $cached = $store->get($key);
        if (!is_array($cached)) {
            $cached = [];
            $attrLabels = Settings::json('attr_labels_' . $lang);
            foreach ($conf as $b) {
                $title = $b['title'];
                if ($b['type'] === 'recent') {
                    $cached[] = ['type' => 'recent', 'title' => $title, 'count' => $b['count']];
                } elseif ($b['type'] === 'popular') {
                    $cached[] = ['type' => 'popular', 'title' => $title, 'items' => []]; // recherches ajoutées à chaque appel (cache propre)
                } elseif ($b['type'] === 'category' || ($b['type'] === 'attr' && isset($attrLabels[$b['code']]))) {
                    $code = $b['type'] === 'category' ? 'category' : 'attr.' . $b['code'];
                    $items = $b['values'] !== [] ? array_slice($b['values'], 0, $b['count']) : self::facetValues($lang, $code, $b['count']);
                    if ($items !== []) {
                        $cached[] = ['type' => 'facet', 'code' => $code, 'title' => $title !== '' ? $title : ($b['type'] === 'attr' ? (string) $attrLabels[$b['code']] : ''), 'items' => $items];
                    }
                } elseif ($b['type'] === 'posts') {
                    $items = self::latestPosts($lang, $b['count'], $b['cat']);
                    if ($items !== []) {
                        $cached[] = ['type' => 'posts', 'title' => $title, 'items' => $items];
                    }
                }
            }
            $store->set($key, $cached, 300);
        }
        $out = [];
        foreach ($cached as $b) {
            if ($b['type'] === 'popular') {
                $b['items'] = self::queries($lang);
                if ($b['items'] === []) {
                    continue;
                }
            }
            $out[] = $b;
        }
        return $out;
    }

    /** Valeurs les plus fournies d'un filtre (catégorie, attribut) sur tout le catalogue visible. @return list<string> */
    public static function facetValues(string $lang, string $code, int $n): array
    {
        try {
            $req = SearchRequest::fromArray(['q' => '', 'lang' => $lang, 'limit' => 1, 'posts' => '0']);
            $svc = new SearchService(MeiliClient::search());
            $svc->allFacets = true; // l'attribut n'a pas besoin d'être un filtre du layer pour être proposé dans la colonne
            $data = $svc->search($req);
        } catch (\Throwable $e) {
            error_log('[deepfind] champ vide, valeurs de ' . $code . ' : ' . $e->getMessage());
            return [];
        }
        foreach ((array) ($data['facets'] ?? []) as $f) {
            if (($f['code'] ?? '') === $code) {
                $values = (array) $f['values'];
                usort($values, static fn ($a, $b) => $b['count'] <=> $a['count'] ?: strnatcasecmp($a['value'], $b['value']));
                return array_slice(array_map(static fn ($v) => (string) $v['value'], array_filter($values, static fn ($v) => (int) $v['count'] > 0)), 0, $n);
            }
        }
        return [];
    }

    /**
     * Vérification d'un bloc de la colonne pour l'extranet : ce que le visiteur verra, ou pourquoi le bloc restera caché.
     * @return array{ok:bool, text:string}|null null = rien à vérifier (dernières recherches, recherches populaires)
     */
    public static function sideCheck(string $lang, array $b): ?array
    {
        $type = (string) ($b['type'] ?? '');
        if ($type === 'category' || $type === 'attr') {
            $labels = Settings::json('attr_labels_' . $lang);
            if ($type === 'attr' && ($b['code'] ?? '') === '') {
                return ['ok' => false, 'text' => 'Bloc caché : choisissez l\'attribut.'];
            }
            if ($type === 'attr' && !isset($labels[$b['code']])) {
                return ['ok' => false, 'text' => 'Bloc caché : l\'attribut « ' . $b['code'] . ' » n\'existe plus dans le mapping du flux.'];
            }
            if (($b['values'] ?? []) !== []) {
                return ['ok' => true, 'text' => 'Affiché : ' . count($b['values']) . ' valeur(s) choisie(s).'];
            }
            $vals = self::facetValues($lang, $type === 'category' ? 'category' : 'attr.' . $b['code'], (int) ($b['count'] ?? 8));
            return $vals === []
                ? ['ok' => false, 'text' => 'Bloc caché : aucune valeur trouvée dans le catalogue' . ($type === 'attr' ? ' pour cet attribut (est-il rempli dans le flux et filtrable ? relancez un import complet après l\'avoir ajouté au mapping).' : '.')]
                : ['ok' => true, 'text' => 'Affiché : ' . implode(', ', array_slice($vals, 0, 5)) . (count($vals) > 5 ? '…' : '') . '.'];
        }
        if ($type === 'posts') {
            $items = self::latestPosts($lang, (int) ($b['count'] ?? 4), (string) ($b['cat'] ?? ''));
            if ($items !== []) {
                return ['ok' => true, 'text' => 'Affiché : ' . implode(' · ', array_map(static fn ($p) => $p['title'], array_slice($items, 0, 3))) . (count($items) > 3 ? '…' : '') . '.'];
            }
            try {
                $res = MeiliClient::search()->multiSearch([['indexUid' => \DeepFind\Config::postIndex($lang), 'q' => '', 'limit' => 0]]);
                $total = (int) ($res[0]['estimatedTotalHits'] ?? $res[0]['totalHits'] ?? 0);
            } catch (\Throwable $e) {
                return ['ok' => false, 'text' => 'Bloc caché : aucun article de blog importé dans cette langue (Catalogues › Flux & mapping, flux des articles).'];
            }
            return ['ok' => false, 'text' => $total === 0 ? 'Bloc caché : aucun article de blog importé dans cette langue.'
                : (($b['cat'] ?? '') !== '' ? 'Bloc caché : aucun article dans la catégorie « ' . $b['cat'] . ' ».' : 'Bloc caché : les articles n\'ont pas d\'adresse utilisable (https://… ou /…) ou pas de titre.')];
        }
        return null;
    }

    /** Derniers articles publiés (catégorie du blog facultative). @return list<array{title: string, url: string, image: string}> */
    public static function latestPosts(string $lang, int $n, string $cat = ''): array
    {
        $search = ['indexUid' => \DeepFind\Config::postIndex($lang), 'q' => '', 'limit' => $n, 'sort' => ['published_ts:desc'],
            'attributesToRetrieve' => ['title', 'url', 'image']];
        if ($cat !== '') {
            $search['filter'] = [\DeepFind\Search\Filter::in('categories', [$cat])];
        }
        try {
            $res = MeiliClient::search()->multiSearch([$search]);
        } catch (\Throwable $e) {
            return []; // pas d'index du blog
        }
        $out = [];
        foreach ($res[0]['hits'] ?? [] as $p) {
            $url = (string) ($p['url'] ?? '');
            // adresse complète, ou relative au site (« /blog/article ») comme dans les résultats de recherche
            if (!preg_match('#^(https?://|/(?!/))#i', $url) || trim((string) ($p['title'] ?? '')) === '') {
                continue;
            }
            $img = (string) ($p['image'] ?? '');
            $out[] = ['title' => (string) $p['title'], 'url' => $url, 'image' => preg_match('#^https?://#i', $img) ? $img : ''];
        }
        return $out;
    }

    public static function sort(): string
    {
        $s = Settings::get('widget_focus_sort');
        return isset(self::SORTS[$s]) ? $s : 'relevance';
    }

    public static function queryDays(): int
    {
        $d = Settings::int('widget_focus_queries_days');
        return isset(self::PERIODS[$d]) ? $d : 30;
    }

    public static function queryMinVisitors(): int
    {
        return max(self::MIN_VISITORS_FLOOR, min(50, Settings::int('widget_focus_queries_min') ?: self::MIN_VISITORS));
    }

    /** Mots à exclure des recherches automatiques (une recherche qui en contient un n'est pas proposée). @return list<string> */
    public static function excludeWords(): array
    {
        $out = [];
        foreach (preg_split('/[\r\n,;]+/', Settings::get('widget_focus_queries_exclude')) ?: [] as $w) {
            $w = \DeepFind\Text::fold(trim($w));
            if ($w !== '' && mb_strlen($w) <= 60 && !in_array($w, $out, true)) {
                $out[] = $w;
            }
        }
        return array_slice($out, 0, 100);
    }

    /** Conditions sur les produits proposés (comme « Limiter aux produits qui… » des carrousels). @return array{match_all: bool, conditions: list<array>}|null */
    public static function rule(): ?array
    {
        $r = Settings::json('widget_focus_rule');
        $conds = array_values(array_filter((array) ($r['conditions'] ?? []), 'is_array'));
        return $conds === [] ? null : ['match_all' => ($r['match_all'] ?? true) !== false, 'conditions' => $conds];
    }

    /** Ce que le widget doit demander au clic dans le champ vide (envoyé avec /config). @return array{queries:bool,products:bool,side:bool,recent:bool}|false */
    public static function widgetConfig(?string $lang = null): array|false
    {
        if (!\DeepFind\Project::isActive()) {
            return false;
        }
        $q = self::queryMode() !== 'off';
        $p = self::productCount() > 0;
        $on = array_values(array_filter(self::sideConfig(), static fn ($b) => $b['on']));
        $s = $on !== [];
        $top = self::recentTop();
        // dernières recherches : le widget ne les garde dans le navigateur que si elles sont affichées (colonne ou pastilles)
        $recent = in_array('recent', array_column($on, 'type'), true) || $top > 0;
        // bannière cochée « Au clic dans le champ vide » (Recommandations › Bannières de recherche) : la fenêtre s'ouvre aussi pour elle seule
        $b = $lang !== null && \DeepFind\Features::on('search_banners') && \DeepFind\Rules\Banners::forFocus($lang) !== null;
        // dernières recherches gardées côté serveur (empreinte du jour) : le widget ne les écrit pas dans le navigateur
        $cfg = ['queries' => $q, 'products' => $p, 'side' => $s, 'recent' => $recent, 'recent_top' => $top, 'banner' => $b];
        if ($recent && RecentSearches::store() === 'server') {
            $cfg['recent_srv'] = true;
        }
        return $q || $p || $s || $top > 0 || $b ? $cfg : false;
    }

    /** Liste choisie : une recherche par ligne ou séparées par des virgules. @return list<string> */
    public static function parseList(string $text): array
    {
        $out = [];
        foreach (preg_split('/[\r\n,;]+/', $text) ?: [] as $q) {
            $q = trim((string) preg_replace('/\s+/u', ' ', $q));
            if ($q !== '' && mb_strlen($q) <= 60 && !in_array(mb_strtolower($q), array_map('mb_strtolower', $out), true)) {
                $out[] = $q;
            }
        }
        return array_slice($out, 0, self::MAX_QUERIES);
    }

    /** @return list<string> */
    public static function queries(string $lang): array
    {
        $mode = self::queryMode();
        if ($mode === 'off') {
            return [];
        }
        $n = max(1, min(self::MAX_QUERIES, Settings::int('widget_focus_queries_count') ?: 6));
        if ($mode === 'list') {
            return array_slice(self::parseList(Settings::get('widget_focus_queries_list')), 0, $n);
        }
        $store = Store::get();
        $key = 'suggest:' . \DeepFind\Project::id() . ':' . $lang . ':' . $n . ':' . self::queryDays() . ':' . self::queryMinVisitors() . ':'
            . md5(implode('|', self::excludeWords())) . ':' . \DeepFind\CacheVersion::get();
        $cached = $store->get($key);
        if (is_array($cached)) {
            return $cached;
        }
        $out = self::popular($lang, $n);
        $store->set($key, $out, 600);
        return $out;
    }

    /**
     * Recherches les plus fréquentes de la période choisie : recherches finales, avec des résultats exacts, faites par
     * au moins N visiteurs, sans mot exclu ; écrites comme les visiteurs les tapent le plus souvent.
     * @return list<string>
     */
    public static function popular(string $lang, int $n): array
    {
        $since = date('Y-m-d H:i:s', time() - self::queryDays() * 86400);
        $exclude = self::excludeWords();
        $rows = Db::all('SELECT query_norm, COUNT(DISTINCT ip_hash) v FROM search_logs WHERE project_id = ? AND lang = ? AND created_at >= ?
            AND is_final = 1 AND results > 0 AND approx = 0 GROUP BY query_norm HAVING v >= ? ORDER BY v DESC, query_norm LIMIT ' . ($n * 2 + count($exclude) * 3),
            [\DeepFind\Project::id(), $lang, $since, self::queryMinVisitors()]);
        $out = [];
        foreach ($rows as $r) {
            $norm = (string) $r['query_norm'];
            // donnée personnelle possible (e-mail, téléphone, carte…) : jamais proposée
            if (Journeys::mask($norm) !== $norm || mb_strlen($norm) > 60) {
                continue;
            }
            $folded = ' ' . \DeepFind\Text::fold($norm) . ' ';
            foreach ($exclude as $w) {
                if (str_contains($folded, $w)) {
                    continue 2;
                }
            }
            $shown = (string) Db::value('SELECT query FROM search_logs WHERE project_id = ? AND lang = ? AND query_norm = ? AND created_at >= ?
                GROUP BY query ORDER BY COUNT(*) DESC LIMIT 1', [\DeepFind\Project::id(), $lang, $norm, $since]);
            $shown = mb_strtolower(trim($shown) !== '' ? trim($shown) : $norm);
            if (Journeys::mask($shown) !== $shown) {
                $shown = $norm;
            }
            $out[] = $shown;
            if (count($out) >= $n) {
                break;
            }
        }
        return $out;
    }

    /**
     * Les N premiers produits pour une recherche sans mot : même moteur, mêmes règles qu'une recherche (pas de journal).
     * @return list<array> produits publics (avec leurs libellés)
     */
    public static function products(string $lang, string $page = ''): array
    {
        return self::productsPage($lang, 0, $page)['products'];
    }

    /**
     * Une page de produits proposés : la première (offset 0), puis les suivantes au défilement si l'option est active.
     * @return array{products: list<array>, more: bool}
     */
    public static function productsPage(string $lang, int $offset, string $page = ''): array
    {
        $n = self::productCount();
        $max = self::maxTotal();
        if ($n === 0 || $offset < 0 || ($offset > 0 && $offset >= $max)) {
            return ['products' => [], 'more' => false];
        }
        if ($offset > 0) {
            $n = min($n, $max - $offset);
        }
        $stock = Settings::int('widget_focus_in_stock') === 1;
        $pageRule = self::pageRule($lang, $page);
        $store = Store::get();
        // filtre par page + conditions sans aucun produit commun (ex. alimentation et prix ≥ 79 €) : produits proposés habituels
        // plutôt qu'une fenêtre vide (le filtre par page s'applique toujours dès que le visiteur tape une recherche)
        if ($pageRule !== null && self::pageRuleEmpty($lang, $pageRule, $stock)) {
            $pageRule = null;
        }
        // une entrée de cache par filtre par page (et non par adresse)
        $key = 'suggestp:' . \DeepFind\Project::id() . ':' . $lang . ':' . $n . ':' . $offset . ':' . $max . ':pr' . (int) ($pageRule['id'] ?? 0) . ':' . self::sort() . ':' . (int) $stock . ':' . \DeepFind\CacheVersion::get()
            . ':' . \DeepFind\Rules\RulesRepository::version() . ':' . md5((string) json_encode(self::rule()));
        $cached = $store->get($key);
        if (is_array($cached) && isset($cached['products'])) {
            return $cached;
        }
        $req = SearchRequest::fromArray(['q' => '', 'lang' => $lang, 'limit' => $n, 'sort' => self::sort(), 'posts' => '0', 'in_stock' => $stock ? '1' : '']);
        $req->limit = $n; // indépendant de « Produits max. par page »
        $req->offset = $offset;
        $rule = self::rule();
        if ($rule !== null) {
            // conditions imposées (comme « Limiter aux produits qui… » des carrousels)
            $f = \DeepFind\Rules\PageRules::filter($rule, $lang);
            if ($f !== null) {
                $req->extraFilters[] = $f;
            }
        }
        // page de catégorie… : mêmes produits que le filtre par page appliqué à la recherche (uniquement / pré-coché / exclure)
        $req->pageRule = $pageRule;
        $data = (new SearchService(MeiliClient::search()))->search($req);
        $list = array_slice(array_values((array) ($data['products'] ?? [])), 0, $n);
        $page = ['products' => $list, 'more' => $max > 0 && $offset + count($list) < $max && !empty($data['has_more']) && count($list) === $n];
        $store->set($key, $page, 300);
        return $page;
    }

    /** Le filtre par page de la page visitée, ajouté aux conditions des produits proposés, ne laisse-t-il aucun produit ? */
    public static function pageRuleEmpty(string $lang, array $pageRule, bool $stock): bool
    {
        $store = Store::get();
        $key = 'suggestpe:' . \DeepFind\Project::id() . ':' . $lang . ':' . (int) ($pageRule['id'] ?? 0) . ':' . (int) $stock . ':' . \DeepFind\CacheVersion::get()
            . ':' . \DeepFind\Rules\RulesRepository::version() . ':' . md5((string) json_encode(self::rule()));
        $hit = $store->get($key);
        if (is_bool($hit)) {
            return $hit;
        }
        $req = SearchRequest::fromArray(['q' => '', 'lang' => $lang, 'limit' => 1, 'posts' => '0', 'in_stock' => $stock ? '1' : '']);
        $req->limit = 1;
        $rule = self::rule();
        if ($rule !== null && ($f = \DeepFind\Rules\PageRules::filter($rule, $lang)) !== null) {
            $req->extraFilters[] = $f;
        }
        $req->pageRule = $pageRule;
        try {
            $empty = ((array) ((new SearchService(MeiliClient::search()))->search($req)['products'] ?? [])) === [];
        } catch (\Throwable $e) {
            return false;
        }
        $store->set($key, $empty, 300);
        return $empty;
    }

    /** Réponse de /api/v1/suggest (offset > 0 : produits suivants seulement ; $path = adresse de la page visitée). @return array{queries: list<string>, products: list<array>, more: bool, display: string, side: list<array>} */
    public static function forWidget(string $lang, int $offset = 0, string $path = ''): array
    {
        $page = self::productsPage($lang, $offset, $path);
        $side = $offset === 0 ? self::side($lang) : [];
        // recherches populaires dans la colonne de gauche : plus de boutons au-dessus des produits
        $queries = $offset === 0 && !self::popularInSide() ? self::queries($lang) : [];
        $banner = $offset === 0 && \DeepFind\Features::on('search_banners') ? \DeepFind\Rules\Banners::forFocus($lang) : null;
        return ['queries' => $queries, 'products' => $page['products'], 'more' => $page['more'], 'display' => self::display(), 'side' => $side,
            'banner' => $banner !== null ? \DeepFind\Rules\Banners::payload($banner) : null];
    }
}
