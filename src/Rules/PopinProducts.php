<?php

declare(strict_types=1);

namespace DeepFind\Rules;

use DeepFind\Search\Filter;
use DeepFind\Settings;
use DeepFind\Store\Store;

/**
 * Produits dans les popins (gabarits « Produit ») : un bloc <div class="df-pf"> contient la référence saisie dans
 * <span class="df-pf-sku">REF</span> ; le widget remplit les champs (df-pf-name, df-pf-price, df-pf-img…) avec les données
 * du produit telles qu'elles sont dans l'index (donc dans le dernier import du flux) : le prix suit les mises à jour du flux.
 * Produit introuvable, masqué ou en rupture : la popin n'est pas envoyée au widget.
 */
final class PopinProducts
{
    public const MAX_PER_POPIN = 4;
    /** Données envoyées au widget pour chaque produit (aucun champ interne). */
    private const FIELDS = ['sku', 'name', 'brand', 'url', 'image', 'price', 'final_price', 'has_price_range', 'on_sale', 'discount_percent',
        'in_stock', 'is_new', 'rating', 'reviews_count'];

    /** Références des blocs produit d'un contenu HTML (majuscules, sans doublon, 4 au plus). @return list<string> */
    public static function skus(string $html): array
    {
        if (!str_contains($html, 'df-pf-sku')) {
            return [];
        }
        $doc = new \DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><body>' . $html . '</body>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $out = [];
        foreach ((new \DOMXPath($doc))->query("//*[contains(concat(' ', normalize-space(@class), ' '), ' df-pf-sku ')]") ?: [] as $n) {
            $sku = self::clean($n->textContent);
            if ($sku !== '' && mb_strlen($sku) <= 64 && !preg_match('/[<>"]/', $sku) && !in_array($sku, $out, true)) {
                $out[] = $sku;
            }
        }
        return array_slice($out, 0, self::MAX_PER_POPIN);
    }

    /** Texte de la référence : espaces retirés, « Réf. » / « Ref : » saisi devant ignoré, majuscules. */
    public static function clean(string $text): string
    {
        $t = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        $t = preg_replace('/^r[ée]f(?:[ée]rence)?(?:(?:\s*[.:])+\s*|\s+)/iu', '', $t) ?? $t; // « REF-12 » reste intact
        return mb_strtoupper(trim($t), 'UTF-8');
    }

    /**
     * Données des produits vendables pour ces références (clé : référence demandée, en majuscules).
     * Cache court (60 s) : un prix modifié par un import est affiché au plus une minute plus tard.
     * @param list<string> $skus
     * @return array<string, array>
     */
    public static function lookup(string $lang, array $skus): array
    {
        $skus = array_values(array_unique(array_map(static fn ($s) => mb_strtoupper(trim((string) $s), 'UTF-8'), $skus)));
        if ($skus === []) {
            return [];
        }
        sort($skus);
        $store = Store::get();
        $key = 'popin-products:' . \DeepFind\Project::id() . ':' . $lang . ':' . sha1(implode("\n", $skus)) . ':' . \DeepFind\CacheVersion::get();
        $cached = $store->get($key);
        if (is_array($cached)) {
            return $cached;
        }
        $filter = [Filter::in('all_skus', $skus), 'in_stock = 1'];
        if (Settings::get('available_filter_' . $lang) === '1') {
            $filter[] = 'available != 0';
        }
        $hideAll = RulesRepository::compiled($lang)['hide_all'] ?? [];
        if ($hideAll !== []) {
            $filter[] = Filter::notIn('all_skus', array_values($hideAll));
        }
        try {
            $res = \DeepFind\Meili\MeiliClient::search()->multiSearch([['indexUid' => \DeepFind\Config::productIndex($lang), 'q' => '',
                'filter' => $filter, 'limit' => count($skus) * 2, 'attributesToRetrieve' => [...self::FIELDS, 'all_skus']]]);
        } catch (\Throwable $e) {
            error_log('[deepfind] popin produit : ' . $e->getMessage());
            return []; // pas de cache : nouvel essai à l'affichage suivant
        }
        $out = [];
        foreach ($res[0]['hits'] ?? [] as $h) {
            $all = array_map(static fn ($s) => mb_strtoupper((string) $s, 'UTF-8'), (array) ($h['all_skus'] ?? [$h['sku'] ?? '']));
            $data = array_intersect_key($h, array_flip(self::FIELDS));
            foreach ($skus as $s) {
                if (!isset($out[$s]) && in_array($s, $all, true)) {
                    $out[$s] = $data;
                }
            }
        }
        $store->set($key, $out, 60);
        return $out;
    }

    /**
     * Ajoute les produits aux popins du widget ; retire celles dont un produit est introuvable ou en rupture.
     * @param list<array> $list popins (Popins::payload) avec la clé « skus »
     * @return list<array>
     */
    public static function attach(string $lang, array $list): array
    {
        $all = [];
        foreach ($list as $p) {
            array_push($all, ...($p['skus'] ?? []));
        }
        $found = $all === [] ? [] : self::lookup($lang, $all);
        $out = [];
        foreach ($list as $p) {
            $skus = $p['skus'] ?? [];
            unset($p['skus']);
            if ($skus !== []) {
                $products = array_intersect_key($found, array_flip($skus));
                if (count($products) < count($skus)) {
                    continue;
                }
                $p['products'] = $products;
            }
            $out[] = $p;
        }
        return $out;
    }
}
