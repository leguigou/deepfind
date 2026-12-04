<?php

declare(strict_types=1);

namespace DeepFind\Widget;

use DeepFind\Db;
use DeepFind\Logging\Journeys;
use DeepFind\Rules\Carousels;
use DeepFind\Rules\Labels;
use DeepFind\Settings;
use DeepFind\Store\Store;

/**
 * Clic dans le champ de recherche vide : recherches populaires (automatiques ou liste choisie) et produits d'un carrousel
 * (ses sources : sélection manuelle, tendances, meilleures ventes, campagne, historique du visiteur…).
 * Le carrousel peut rester désactivé : il sert alors seulement de source.
 */
final class Suggest
{
    public const QUERY_MODES = ['off' => 'Ne pas afficher', 'auto' => 'Les plus fréquentes (automatique)', 'list' => 'Liste choisie'];
    /** Recherches automatiques : faites par au moins N visiteurs différents (évite les fautes de frappe et les recherches personnelles). */
    public const MIN_VISITORS = 3;
    public const MAX_QUERIES = 12;
    public const MAX_PRODUCTS = 12;

    public static function queryMode(): string
    {
        $m = Settings::get('widget_focus_queries');
        return isset(self::QUERY_MODES[$m]) ? $m : 'off';
    }

    /** Carrousel source des produits (null : pas de produits). */
    public static function carousel(string $lang): ?array
    {
        $id = (int) Settings::get('widget_focus_products');
        return $id > 0 ? Carousels::find($id, $lang) : null;
    }

    /** Ce que le widget doit demander au clic dans le champ vide (envoyé avec /config). @return array{queries:bool,products:bool}|false */
    public static function widgetConfig(string $lang): array|false
    {
        if (!\DeepFind\Project::isActive()) {
            return false;
        }
        $q = self::queryMode() !== 'off';
        $p = self::carousel($lang) !== null;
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
     * Réponse de /api/v1/suggest. $history : produits vus par le visiteur (avec consentement), pour les carrousels personnalisés.
     * @return array{queries: list<string>, products: list<array>, title: string, carousel_id: int}
     */
    public static function forWidget(string $lang, ?array $history = null): array
    {
        $c = self::carousel($lang);
        $products = [];
        if ($c !== null) {
            $c['max_items'] = min(self::MAX_PRODUCTS, max(1, (int) $c['max_items']));
            $hist = Carousels::personalAllowed() && $history !== null ? Carousels::cleanIds($history) : null;
            $products = Carousels::products($lang, $c, null, $hist, true, null);
            if ($products !== []) {
                $products = Labels::attach($lang, [$products])[0];
            }
        }
        return [
            'queries' => self::queries($lang),
            'products' => $products,
            'title' => $c !== null ? (string) $c['title'] : '',
            'carousel_id' => $c !== null ? (int) $c['id'] : 0,
        ];
    }
}
