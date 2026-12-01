<?php

declare(strict_types=1);

namespace DeepFind\Import;

/**
 * Structure d'un flux (élément produit, balises présentes et leur taux de présence) mémorisée à l'enregistrement
 * du mapping, pour détecter qu'un nouveau fichier ne ressemble plus à celui qui a servi au mapping :
 * champs mappés disparus, élément produit renommé, nouvelles balises.
 */
final class FeedStructure
{
    private const MAX_PATHS = 3000;
    /** Au-dessus de ce taux de présence (%), une balise absente des premiers éléments d'un import est jugée disparue. */
    private const LIKELY = 50;

    /** @return array{item:string, total:int, paths:array<string,int>, codes:list<string>, at:string} */
    public static function fromInspection(array $insp): array
    {
        $total = max(1, (int) ($insp['total'] ?? $insp['scanned'] ?? 0));
        $scanned = max(1, (int) ($insp['scanned'] ?? 0));
        $paths = [];
        foreach ($insp['paths'] ?? [] as $p => $info) {
            $paths[(string) $p] = isset($info['full_n'])
                ? (int) min(100, max($info['full_n'] > 0 ? 1 : 0, round(100 * $info['full_n'] / $total)))
                : (int) round(100 * ($info['n'] ?? 0) / $scanned);
            if (count($paths) >= self::MAX_PATHS) {
                break;
            }
        }
        $codes = [];
        foreach ($insp['codes'] ?? [] as $p => $byAttr) {
            foreach ($byAttr as $attr => $list) {
                foreach (array_keys($list) as $code) {
                    $codes[] = $p . "[@$attr='$code']";
                }
            }
        }
        return ['item' => (string) ($insp['item'] ?? ''), 'total' => (int) ($insp['total'] ?? $insp['scanned'] ?? 0),
            'paths' => $paths, 'codes' => array_slice($codes, 0, self::MAX_PATHS), 'at' => date('Y-m-d H:i:s')];
    }

    public static function decode(mixed $json): ?array
    {
        $s = is_string($json) ? json_decode($json, true) : null;
        return is_array($s) && isset($s['paths']) && is_array($s['paths']) ? $s : null;
    }

    /**
     * Chemins lus par le mapping, avec un libellé lisible.
     * @return list<array{label:string, path:string, field:string}>
     */
    public static function mappedPaths(array $mapping, string $kind): array
    {
        $out = [];
        $add = static function (string $label, mixed $conf, string $field, string $base = '') use (&$out): void {
            if (is_array($conf) && isset($conf['value'])) {
                return; // valeur fixe : rien à lire dans le flux
            }
            $p = is_string($conf) ? $conf : (is_array($conf) ? (string) ($conf['path'] ?? '') : '');
            if ($p === '' || $p === '.') {
                return;
            }
            $out[] = ['label' => $label, 'path' => $base !== '' ? $base . '/' . $p : $p, 'field' => $field];
        };
        $g = FieldCatalog::groups($kind, 'flat');
        $catalog = $g['required'] + $g['secondary'];
        foreach ((array) ($mapping['fields'] ?? []) as $field => $conf) {
            $add((string) ($catalog[$field]['label'] ?? $field), $conf, (string) $field);
        }
        if ($kind === 'products') {
            $cat = $mapping['categories'] ?? null;
            if (is_array($cat)) {
                $add('Catégories', $cat['path'] ?? '', 'categories');
            }
            $attr = $mapping['attributes'] ?? null;
            if (is_array($attr)) {
                $add('Liste d\'attributs', $attr['path'] ?? '', 'attributes');
            }
            foreach ((array) ($mapping['extra_attributes'] ?? []) as $code => $c) {
                $add('Attribut « ' . (is_array($c) ? (string) ($c['label'] ?? $code) : $code) . ' »', $c, 'extra:' . $code);
            }
            $v = $mapping['variants'] ?? null;
            if (($mapping['variant_mode'] ?? 'nested') !== 'flat' && is_array($v) && ($v['path'] ?? '') !== '') {
                $vp = (string) $v['path'];
                $out[] = ['label' => 'Groupe des variantes', 'path' => $vp, 'field' => 'variants'];
                $vcat = FieldCatalog::variants();
                foreach ((array) ($v['fields'] ?? []) as $field => $conf) {
                    $add('Variante · ' . (string) ($vcat[$field]['label'] ?? $field), $conf, 'v:' . $field, $vp);
                }
                if (is_array($v['attributes'] ?? null)) {
                    $add('Variante · liste d\'attributs', $v['attributes']['path'] ?? '', 'v:attributes', $vp);
                }
                foreach ((array) ($v['extra_attributes'] ?? []) as $code => $c) {
                    $add('Variante · attribut « ' . (is_array($c) ? (string) ($c['label'] ?? $code) : $code) . ' »', $c, 'v:extra:' . $code, $vp);
                }
            }
        }
        return $out;
    }

    /**
     * Le chemin existe-t-il dans la structure ? null = impossible à dire (expression XPath avancée, non vérifiée).
     */
    public static function has(array $structure, string $path): ?bool
    {
        if (!self::isPlain($path)) {
            return null;
        }
        return isset($structure['paths'][$path]) || in_array($path, (array) ($structure['codes'] ?? []), true);
    }

    /** Chemin simple (balises, préfixes, @attribut, éventuellement [@code='x']) : vérifiable dans la structure. */
    public static function isPlain(string $path): bool
    {
        return (bool) preg_match('/^@?[\w\-.:]+(?:\/@?[\w\-.:]+)*(?:\[@[\w\-:]+=\'[^\']*\'\])?$/u', $path);
    }

    /**
     * Compare le flux actuel à la structure mémorisée et au mapping.
     * $sampleOnly : $now ne couvre que les premiers éléments (import) — une balise absente n'est signalée que si elle
     * était présente dans au moins la moitié des éléments du flux mémorisé.
     * @return array{item:?array{0:string,1:string}, missing:list<array{label:string,path:string,field:string}>, added:list<string>, removed:list<string>, changed:bool}
     */
    public static function compare(array $mapping, string $kind, ?array $saved, array $now, bool $sampleOnly = false): array
    {
        $wantedItem = (string) ($mapping['item_element'] ?? '');
        $item = $wantedItem !== '' && $now['item'] !== '' && $wantedItem !== $now['item'] ? [$wantedItem, $now['item']] : null;
        $missing = [];
        foreach (self::mappedPaths($mapping, $kind) as $m) {
            if (self::has($now, $m['path']) !== false) {
                continue;
            }
            if ($saved !== null && !$sampleOnly && self::has($saved, $m['path']) === false) {
                continue; // déjà absente du fichier du mapping : pas un changement de structure
            }
            if ($sampleOnly) {
                $before = $saved['paths'][$m['path']] ?? null;
                $wasCode = $saved !== null && in_array($m['path'], (array) ($saved['codes'] ?? []), true);
                if (!$wasCode && ($before === null || $before < self::LIKELY)) {
                    continue;
                }
            }
            $missing[] = $m;
        }
        $added = [];
        $removed = [];
        if ($saved !== null && $item === null && ($saved['item'] ?? '') === $now['item']) {
            foreach ($now['paths'] as $p => $cov) {
                if (!isset($saved['paths'][$p]) && $cov > 0) {
                    $added[] = (string) $p;
                }
            }
            if (!$sampleOnly) {
                foreach ($saved['paths'] as $p => $cov) {
                    if (!isset($now['paths'][$p]) && $cov > 0) {
                        $removed[] = (string) $p;
                    }
                }
            }
        }
        return ['item' => $item, 'missing' => $missing, 'added' => $added, 'removed' => $removed,
            'changed' => $item !== null || $missing !== [] || $added !== [] || $removed !== []];
    }
}
