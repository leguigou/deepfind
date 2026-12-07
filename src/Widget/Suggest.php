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

    public static function queryMode(): string
    {
        $m = Settings::get('widget_focus_queries');
        return isset(self::QUERY_MODES[$m]) ? $m : 'off';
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

    /** Filtre par page (Optimisations › Filtres par page) de l'adresse visitée, si l'option est active. */
    public static function pageRule(string $lang, string $page): ?array
    {
        if (Settings::int('widget_focus_page_rule') !== 1 || trim($page) === '') {
            return null;
        }
        return \DeepFind\Rules\PageRules::match($lang, $page);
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

    /** Ce que le widget doit demander au clic dans le champ vide (envoyé avec /config). @return array{queries:bool,products:bool}|false */
    public static function widgetConfig(): array|false
    {
        if (!\DeepFind\Project::isActive()) {
            return false;
        }
        $q = self::queryMode() !== 'off';
        $p = self::productCount() > 0;
        return $q || $p ? ['queries' => $q, 'products' => $p] : false;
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

    /** Réponse de /api/v1/suggest (offset > 0 : produits suivants seulement ; $path = adresse de la page visitée). @return array{queries: list<string>, products: list<array>, more: bool, display: string} */
    public static function forWidget(string $lang, int $offset = 0, string $path = ''): array
    {
        $page = self::productsPage($lang, $offset, $path);
        return ['queries' => $offset === 0 ? self::queries($lang) : [], 'products' => $page['products'], 'more' => $page['more'], 'display' => self::display()];
    }
}
