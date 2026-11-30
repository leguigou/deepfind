<?php

declare(strict_types=1);

namespace DeepFind\Search;

/**
 * Réglages Meilisearch des index produits / articles.
 */
final class IndexSettings
{
    private const LOCALES = ['fr' => 'fra', 'en' => 'eng', 'de' => 'deu', 'es' => 'spa', 'it' => 'ita', 'nl' => 'nld', 'pt' => 'por'];

    private const STOP_WORDS = [
        'fr' => ['le', 'la', 'les', 'l', 'de', 'des', 'du', 'd', 'un', 'une', 'et', 'pour', 'en', 'au', 'aux', 'a', 'avec', 'sur', 'par'],
        'en' => ['the', 'a', 'an', 'of', 'for', 'and', 'with', 'in', 'on', 'to'],
    ];

    /** @return list<string> */
    public static function stopWords(string $lang): array
    {
        return self::STOP_WORDS[$lang] ?? [];
    }

    /** Champs triables des produits : tris internes + champs des options de tri du widget (WidgetConfig::SORT_FIELDS). */
    public const SORTABLE = ['sort_price', 'final_price', 'created_ts', 'in_stock', 'margin_rate', 'biz_score', 'sales_30d', 'clicks_30d',
        'name', 'discount_percent', 'brand', 'rating', 'price', 'reviews_count', 'sku', 'type', 'on_sale', 'is_new'];

    /** @param list<string> $filterableAttrCodes */
    public static function products(string $lang, array $filterableAttrCodes, array $synonyms): array
    {
        $filterable = [
            'id', 'sku', 'all_skus', 'all_eans', 'brand', 'category_names', 'category_ids', 'in_stock', 'on_sale',
            'final_price', 'margin_rate', 'type', 'is_new', 'available', 'url_path',
        ];
        foreach ($filterableAttrCodes as $code) {
            $filterable[] = 'attr.' . $code;
        }
        $s = [
            // Ordre = importance (réglable dans l'extranet : Pertinence de la recherche)
            'searchableAttributes' => Relevance::searchableAttributes(),
            'filterableAttributes' => $filterable,
            'sortableAttributes' => self::SORTABLE,
            // "sort" après "words" : un tri demandé (prix, stock) ne fait pas passer un produit peu pertinent devant.
            // Position de biz_score selon l'importance choisie pour le score métier.
            'rankingRules' => Relevance::rankingRules(),
            'typoTolerance' => [
                'enabled' => true,
                'minWordSizeForTypos' => ['oneTypo' => 4, 'twoTypos' => 8],
                'disableOnAttributes' => ['sku', 'all_skus', 'all_eans'],
            ],
            'pagination' => ['maxTotalHits' => 1000],
            // 100 valeurs par filtre, choisies parmi celles qui ont le plus de produits (l'ordre affiché est appliqué ensuite
            // par SearchService::arrangeFacets) ; par défaut Meilisearch les choisirait par ordre alphabétique.
            'faceting' => ['maxValuesPerFacet' => 100, 'sortFacetValuesBy' => ['*' => 'count']],
            'proximityPrecision' => 'byAttribute',
            'stopWords' => self::STOP_WORDS[$lang] ?? [],
            'synonyms' => $synonyms === [] ? new \stdClass() : $synonyms,
        ];
        if (isset(self::LOCALES[$lang])) {
            $s['localizedAttributes'] = [['attributePatterns' => ['*'], 'locales' => [self::LOCALES[$lang]]]];
        }
        return $s;
    }

    public static function posts(string $lang, array $synonyms): array
    {
        $s = [
            'searchableAttributes' => ['title', 'tags', 'categories', 'excerpt', 'content'],
            'filterableAttributes' => ['related_skus', 'categories', 'tags'],
            'sortableAttributes' => ['published_ts'],
            'rankingRules' => ['words', 'typo', 'proximity', 'attribute', 'sort', 'exactness', 'manual_boost:desc', 'published_ts:desc'],
            'stopWords' => self::STOP_WORDS[$lang] ?? [],
            'synonyms' => $synonyms === [] ? new \stdClass() : $synonyms,
            'pagination' => ['maxTotalHits' => 200],
        ];
        if (isset(self::LOCALES[$lang])) {
            $s['localizedAttributes'] = [['attributePatterns' => ['*'], 'locales' => [self::LOCALES[$lang]]]];
        }
        return $s;
    }
}
