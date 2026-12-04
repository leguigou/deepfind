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
    public const MAX_QUERIES = 12;
    public const MAX_PRODUCTS = 24;

    public static function queryMode(): string
    {
        $m = Settings::get('widget_focus_queries');
        return isset(self::QUERY_MODES[$m]) ? $m : 'off';
    }

    public static function productCount(): int
    {
        return max(0, min(self::MAX_PRODUCTS, Settings::int('widget_focus_count')));
    }

    public static function sort(): string
    {
        $s = Settings::get('widget_focus_sort');
        return isset(self::SORTS[$s]) ? $s : 'relevance';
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
        $key = 'suggest:' . \DeepFind\Project::id() . ':' . $lang . ':' . $n . ':' . \DeepFind\CacheVersion::get();
        $cached = $store->get($key);
        if (is_array($cached)) {
            return $cached;
        }
        $out = self::popular($lang, $n);
        $store->set($key, $out, 600);
        return $out;
    }

    /**
     * Recherches les plus fréquentes des 30 derniers jours : recherches finales, avec des résultats exacts,
     * faites par au moins MIN_VISITORS visiteurs ; écrites comme les visiteurs les tapent le plus souvent.
     * @return list<string>
     */
    public static function popular(string $lang, int $n): array
    {
        $since = date('Y-m-d H:i:s', time() - 30 * 86400);
        $rows = Db::all('SELECT query_norm, COUNT(DISTINCT ip_hash) v FROM search_logs WHERE project_id = ? AND lang = ? AND created_at >= ?
            AND is_final = 1 AND results > 0 AND approx = 0 GROUP BY query_norm HAVING v >= ? ORDER BY v DESC, query_norm LIMIT ' . ($n * 2),
            [\DeepFind\Project::id(), $lang, $since, self::MIN_VISITORS]);
        $out = [];
        foreach ($rows as $r) {
            $norm = (string) $r['query_norm'];
            // donnée personnelle possible (e-mail, téléphone, carte…) : jamais proposée
            if (Journeys::mask($norm) !== $norm || mb_strlen($norm) > 60) {
                continue;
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
    public static function products(string $lang): array
    {
        $n = self::productCount();
        if ($n === 0) {
            return [];
        }
        $stock = Settings::int('widget_focus_in_stock') === 1;
        $store = Store::get();
        $key = 'suggestp:' . \DeepFind\Project::id() . ':' . $lang . ':' . $n . ':' . self::sort() . ':' . (int) $stock . ':' . \DeepFind\CacheVersion::get()
            . ':' . \DeepFind\Rules\RulesRepository::version();
        $cached = $store->get($key);
        if (is_array($cached)) {
            return $cached;
        }
        $req = SearchRequest::fromArray(['q' => '', 'lang' => $lang, 'limit' => $n, 'sort' => self::sort(), 'posts' => '0', 'in_stock' => $stock ? '1' : '']);
        $req->limit = $n; // indépendant de « Produits max. par page »
        $data = (new SearchService(MeiliClient::search()))->search($req);
        $list = array_slice(array_values((array) ($data['products'] ?? [])), 0, $n);
        $store->set($key, $list, 300);
        return $list;
    }

    /** Réponse de /api/v1/suggest. @return array{queries: list<string>, products: list<array>} */
    public static function forWidget(string $lang): array
    {
        return ['queries' => self::queries($lang), 'products' => self::products($lang)];
    }
}
