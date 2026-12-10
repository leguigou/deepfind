<?php

declare(strict_types=1);

namespace DeepFind\Import;

use DeepFind\Db;
use DeepFind\Store\Store;

/**
 * Catalogues › Imports › « Historique des modifications » d'un produit : le produit (SKU parent ou enfant, EAN…) est relu dans
 * chaque fichier de flux gardé de la source, puis comparé d'un fichier à l'autre, balise par balise et attribut par attribut
 * (prix, tarif, dispo_produit, désactivation…), tel qu'il a été reçu.
 *  - Import complet : le produit absent du fichier est signalé (« absent du flux ») ; sa réapparition aussi.
 *  - Delta : seul ce que le delta contient est comparé (un champ absent d'un delta n'est pas « retiré »).
 *  - SKU enfant porté par une déclinaison (<variant>…) : seule cette déclinaison est suivie (les autres sont ignorées).
 * Les fichiers gardés ne changent pas : l'état du produit dans chacun est mémorisé (cache) pour les consultations suivantes.
 */
final class FeedHistory
{
    public const DEPTHS = [30, 60, 100];
    public const MAX_VALUE = 300;
    private const CACHE_TTL = 8 * 86400;
    /** attributs qui identifient un élément répété (ex. <attribute code="dispo_produit">) */
    private const KEYS = ['code', 'name', 'id', 'key', 'type', 'lang'];

    /**
     * Imports gardés de la source (fichier reçu encore disponible), du plus récent au plus ancien.
     * @return list<array{id:int, type:string, date:string}>
     */
    public static function runs(array $source, int $depth): array
    {
        $out = [];
        foreach (Db::all("SELECT id, type, finished_at FROM import_runs WHERE source_id = ? AND type IN ('full','delta') AND status = 'success' ORDER BY id DESC LIMIT 500",
            [(int) $source['id']]) as $r) {
            if (is_file(ImportArchive::feedPath((int) $r['id']))) {
                $out[] = ['id' => (int) $r['id'], 'type' => (string) $r['type'], 'date' => (string) $r['finished_at']];
                if (count($out) >= $depth) {
                    break;
                }
            }
        }
        return $out;
    }

    /**
     * Historique d'un produit dans les fichiers gardés d'une source.
     * @return array{runs:list<array>, events:list<array>, current:array<string, array{value:string, since:string, run:int}>, found:int,
     *               timeout:bool, unread:int, mapped:bool, variant:string, labels:array<string,string>, quiet:int, first:?array, last:?array}
     */
    public static function build(array $source, string $q, int $depth, float $deadline): array
    {
        $mapping = json_decode((string) ($source['mapping'] ?? ''), true) ?: [];
        $mapper = new Mapper($mapping, 'products');
        $runs = self::runs($source, $depth);
        $snaps = [];
        $mode = null; // 'raw' : référence écrite telle quelle dans le flux ; 'mapped' : construite par le mapping (préfixe…)
        $timeout = false;
        $unread = 0;
        foreach ($runs as $r) { // du plus récent au plus ancien
            if ($timeout || microtime(true) > $deadline) {
                $timeout = true;
                $unread++;
                continue;
            }
            $file = ImportArchive::feedPath($r['id']);
            $s = self::cached($r['id'], $file, $mapping, $q, 'raw', fn () => self::rawSnapshot($file, $mapper, $q, $deadline));
            if ($s['state'] === 'absent' && $mode !== 'raw') {
                $m = self::cached($r['id'], $file, $mapping, $q, 'mapped', fn () => self::mappedSnapshot($file, $mapper, $q, $deadline));
                if ($m['state'] !== 'absent') {
                    $s = $m;
                    $mode ??= $m['state'] === 'found' ? 'mapped' : null;
                }
            } elseif ($s['state'] === 'found' || $s['state'] === 'deleted') {
                $mode ??= 'raw';
            }
            if ($s['state'] === 'timeout') {
                $timeout = true;
                $unread++;
                continue;
            }
            $snaps[$r['id']] = $s;
        }

        // SKU enfant écrit dans une liste du produit parent (ex. <skus_enfants>A,B,C</skus_enfants>) : le parent est suivi ;
        // dans les fichiers où la référence n'apparaît pas, on cherche le parent pour savoir si elle a seulement quitté la liste
        $parent = '';
        $listPath = '';
        foreach ($snaps as $s) {
            if ($s['state'] === 'found' && ($s['list'] ?? '') !== '' && ($s['parent'] ?? '') !== '') {
                $parent = $s['parent'];
                $listPath = $s['list'];
                break;
            }
        }
        foreach ($snaps as $id => $s) {
            $snaps[$id]['child'] = $s['state'] === 'found';
            if ($parent === '' || $s['state'] !== 'absent' || microtime(true) > $deadline) {
                continue;
            }
            $file = ImportArchive::feedPath($id);
            $p = self::cached($id, $file, $mapping, $parent, 'parent', fn () => self::rawSnapshot($file, $mapper, $parent, $deadline));
            if ($p['state'] === 'found') {
                $snaps[$id] = ['child' => false] + $p;
            }
        }

        // du plus ancien au plus récent : comparaison avec le dernier état connu
        $events = [];
        $prev = null;      // derniers champs connus
        $absent = false;   // absent du dernier import complet
        $quiet = 0;        // imports lus sans changement
        $current = [];
        $found = 0;
        $variant = '';
        $first = null;
        $last = null;
        $presence = [];   // état de la référence dans chaque fichier lu
        $prevIn = null;   // référence présente dans le dernier état connu
        foreach (array_reverse($runs) as $r) {
            if (!isset($snaps[$r['id']])) {
                $presence[] = ['run' => $r['id'], 'type' => $r['type'], 'date' => $r['date'], 'state' => 'unread'];
                continue;
            }
            $s = $snaps[$r['id']];
            $presence[] = ['run' => $r['id'], 'type' => $r['type'], 'date' => $r['date'], 'state' => match ($s['state']) {
                'found' => $s['child'] ? 'in' : 'out', 'deleted' => 'deleted', default => $r['type'] === 'full' ? 'absent' : 'skip',
            }];
            $first ??= $r;
            $last = $r;
            $base = ['run' => $r['id'], 'type' => $r['type'], 'date' => $r['date']];
            if ($s['state'] === 'deleted') {
                $events[] = $base + ['kind' => 'deleted', 'changes' => []];
                $absent = true;
                $prevIn = false;
                continue;
            }
            if ($s['state'] === 'absent') {
                if ($r['type'] === 'full' && $prev !== null && !$absent) {
                    $events[] = $base + ['kind' => 'absent', 'changes' => []];
                    $absent = true;
                    $prevIn = false;
                } else {
                    $quiet++;
                }
                continue;
            }
            $found++;
            $variant = $s['variant'] !== '' ? $s['variant'] : $variant;
            $leaves = $s['leaves'];
            $in = (bool) $s['child'];
            if ($prev === null) {
                $events[] = $base + ['kind' => 'initial', 'changes' => [], 'count' => count($leaves), 'in' => $in];
                $prevIn = $in;
                foreach ($leaves as $p => $v) {
                    $current[$p] = ['value' => $v, 'since' => $r['date'], 'run' => $r['id'], 'initial' => true];
                }
                $prev = $leaves;
                $absent = false;
                continue;
            }
            $changes = self::diff($prev, $leaves, $r['type'] === 'delta');
            if ($absent) {
                $events[] = $base + ['kind' => 'back', 'changes' => $changes, 'in' => $in];
            } elseif ($prevIn !== null && $prevIn !== $in) {
                $events[] = $base + ['kind' => $in ? 'child_in' : 'child_out', 'changes' => $changes];
            } elseif ($changes !== []) {
                $events[] = $base + ['kind' => 'changed', 'changes' => $changes];
            } else {
                $quiet++;
            }
            $absent = false;
            $prevIn = $in;
            foreach ($changes as [$p, , $after]) {
                if ($after === null) {
                    unset($current[$p]);
                } else {
                    $current[$p] = ['value' => $after, 'since' => $r['date'], 'run' => $r['id'], 'initial' => false];
                }
            }
            $prev = $r['type'] === 'delta' ? $leaves + $prev : $leaves;
        }
        ksort($current, SORT_NATURAL);
        return ['runs' => $runs, 'events' => array_reverse($events), 'current' => $current, 'found' => $found, 'timeout' => $timeout, 'unread' => $unread,
            'mapped' => $mode === 'mapped', 'variant' => $variant, 'labels' => self::labels($mapping), 'quiet' => $quiet, 'first' => $first, 'last' => $last,
            'parent' => $parent, 'list' => $listPath, 'presence' => array_reverse($presence)];
    }

    /**
     * Champs modifiés entre deux états : [chemin, avant, après] (null = absent). Delta : les champs absents ne sont pas « retirés ».
     * @param array<string,string> $a
     * @param array<string,string> $b
     * @return list<array{0:string, 1:?string, 2:?string}>
     */
    public static function diff(array $a, array $b, bool $partial): array
    {
        $out = [];
        foreach ($b as $p => $v) {
            if (!array_key_exists($p, $a)) {
                $out[] = [$p, null, $v];
            } elseif ($a[$p] !== $v) {
                $out[] = [$p, $a[$p], $v];
            }
        }
        if (!$partial) {
            foreach ($a as $p => $v) {
                if (!array_key_exists($p, $b)) {
                    $out[] = [$p, $v, null];
                }
            }
        }
        // élément ajouté ou retiré : ses attributs (libellé, code…) ne font pas une ligne de plus
        $whole = [];
        foreach ($out as [$p, $before, $after]) {
            if ($before === null || $after === null) {
                $whole[$p . ($before === null ? '+' : '-')] = true;
            }
        }
        $out = array_values(array_filter($out, static function (array $c) use ($whole): bool {
            if (($c[1] !== null && $c[2] !== null) || !preg_match('#^(.*)/@[^/]+$#', $c[0], $m)) {
                return true;
            }
            return !isset($whole[$m[1] . ($c[1] === null ? '+' : '-')]);
        }));
        usort($out, static fn ($x, $y) => strnatcmp($x[0], $y[0]));
        return $out;
    }

    /** @param callable():array $compute */
    private static function cached(int $runId, string $file, array $mapping, string $q, string $mode, callable $compute): array
    {
        $key = 'ffh2:' . $runId . ':' . sha1($mode . '|' . mb_strtoupper($q, 'UTF-8') . '|' . (int) @filesize($file) . '|' . json_encode($mapping));
        try {
            $hit = Store::get()->get($key);
        } catch (\Throwable $e) {
            $hit = null;
        }
        if (is_array($hit) && isset($hit['state'])) {
            return $hit;
        }
        $s = $compute();
        if ($s['state'] !== 'timeout') {
            try {
                Store::get()->set($key, $s, self::CACHE_TTL);
            } catch (\Throwable $e) {
                // cache indisponible : recalculé la prochaine fois
            }
        }
        return $s;
    }

    /** @return array{state:string, leaves:array<string,string>, variant:string} */
    private static function rawSnapshot(string $file, Mapper $mapper, string $q, float $deadline): array
    {
        $none = ['state' => 'absent', 'leaves' => [], 'variant' => '', 'list' => '', 'parent' => ''];
        $timeout = false;
        if (!FeedFinder::contains($file, $q, $deadline, $timeout)) {
            return $timeout ? ['state' => 'timeout'] + $none : $none;
        }
        $want = mb_strtolower($q, 'UTF-8');
        $n = 0;
        foreach (FeedFinder::outerItems($file, [$mapper->itemElement(), $mapper->deleteElement()]) as [$name, $outer]) {
            if ((++$n & 255) === 0 && microtime(true) > $deadline) {
                return ['state' => 'timeout'] + $none;
            }
            if (mb_stripos($outer, $q, 0, 'UTF-8') === false) {
                continue;
            }
            $dom = new \DOMDocument('1.0', 'UTF-8');
            if (!@$dom->loadXML($outer, LIBXML_NONET | LIBXML_PARSEHUGE)) {
                continue;
            }
            $hit = null;
            foreach ((new \DOMXPath($dom))->query('//*[not(*)] | //@*') ?: [] as $node) {
                $v = mb_strtolower(trim((string) $node->nodeValue), 'UTF-8');
                if ($v === $want) {
                    $hit = ['node' => $node, 'list' => false];
                    break;
                }
                if ($hit === null && preg_match('/[,;|\s]/', $v) && in_array($want, array_map('trim', preg_split('/[,;|\s]+/u', $v) ?: []), true)) {
                    $hit = ['node' => $node, 'list' => true]; // dans une liste : on continue, une valeur seule est plus précise
                }
            }
            if ($hit === null) {
                continue;
            }
            if ($name !== $mapper->itemElement()) {
                return ['state' => 'deleted'] + $none;
            }
            $root = $dom->documentElement;
            $sel = $hit['list'] ? null : self::repeatedAncestor($hit['node'], $root);
            return ['state' => 'found', 'leaves' => self::leaves($root, $sel), 'variant' => $sel !== null ? self::segment($sel, false) : '',
                'list' => $hit['list'] ? self::relPath($hit['node'], $root) : '', 'parent' => $hit['list'] ? self::parentSku($mapper, $root) : ''];
        }
        return $none;
    }

    /** Référence construite par le mapping (préfixe, remplacement, liste de SKU enfants…) : chaque produit est passé au mapping. */
    private static function mappedSnapshot(string $file, Mapper $mapper, string $q, float $deadline): array
    {
        $none = ['state' => 'absent', 'leaves' => [], 'variant' => '', 'list' => '', 'parent' => ''];
        $want = mb_strtoupper($q, 'UTF-8');
        $map = $mapper->mapping();
        $n = 0;
        try {
            foreach (XmlItemReader::items($file, [$mapper->itemElement()]) as [, $el]) {
                if ((++$n & 127) === 0 && microtime(true) > $deadline) {
                    return ['state' => 'timeout'] + $none;
                }
                $m = $mapper->mapProduct($el);
                $sel = null;
                $ok = mb_strtoupper((string) ($m['fields']['sku'] ?? ''), 'UTF-8') === $want;
                $inList = !$ok && in_array($want, ProductBuilder::childSkus($m['fields']['child_skus'] ?? []), true);
                $ok = $ok || $inList;
                if (!$ok) {
                    foreach ($m['variants'] as $i => $v) {
                        if (mb_strtoupper((string) ($v['fields']['sku'] ?? ''), 'UTF-8') === $want) {
                            $vnodes = Mapper::nodes($el, (string) ($map['variants']['path'] ?? ''));
                            $sel = isset($vnodes[$i]) ? dom_import_simplexml($vnodes[$i]) : null;
                            $ok = true;
                            break;
                        }
                    }
                }
                if (!$ok) {
                    continue;
                }
                $root = dom_import_simplexml($el);
                $sel = $sel instanceof \DOMElement && $sel !== $root ? $sel : null;
                $cs = $map['fields']['child_skus'] ?? 'child_skus';
                return ['state' => 'found', 'leaves' => self::leaves($root, $sel), 'variant' => $sel !== null ? self::segment($sel, false) : '',
                    'list' => $inList ? (is_array($cs) ? (string) ($cs['path'] ?? 'child_skus') : (string) $cs) : '', 'parent' => $inList ? self::parentSku($mapper, $root) : ''];
            }
        } catch (\RuntimeException $e) {
            return $none;
        }
        return $none;
    }

    /** Valeur brute du SKU du produit (chemin du mapping), pour retrouver le parent dans les autres fichiers. */
    private static function parentSku(Mapper $mapper, \DOMElement $root): string
    {
        $conf = $mapper->mapping()['fields']['sku'] ?? 'sku';
        $path = is_array($conf) ? (string) ($conf['path'] ?? 'sku') : (string) $conf;
        $sx = simplexml_import_dom($root);
        foreach ($sx instanceof \SimpleXMLElement ? Mapper::values($sx, $path) : [] as $v) {
            if (trim($v) !== '') {
                return trim($v);
            }
        }
        return '';
    }

    /** Chemin d'un nœud sous l'élément produit, ex. skus_enfants ou attributes/attribute[code=enfants]. */
    private static function relPath(\DOMNode $node, \DOMElement $root): string
    {
        $parts = [];
        if ($node instanceof \DOMAttr) {
            $parts[] = '@' . $node->nodeName;
            $node = $node->ownerElement;
        }
        while ($node instanceof \DOMElement && !$node->isSameNode($root)) {
            $parts[] = self::segment($node, true);
            $node = $node->parentNode;
        }
        return implode('/', array_reverse($parts));
    }

    /** Plus proche élément répété (déclinaison…) qui contient la référence, sous l'élément produit. */
    private static function repeatedAncestor(\DOMNode $node, \DOMElement $root): ?\DOMElement
    {
        $el = $node instanceof \DOMAttr ? $node->ownerElement : $node;
        while ($el instanceof \DOMElement && !$el->isSameNode($root)) {
            if (self::sameSiblings($el) > 1) {
                return $el;
            }
            $el = $el->parentNode;
        }
        return null;
    }

    private static function sameSiblings(\DOMElement $el): int
    {
        $n = 0;
        foreach ($el->parentNode instanceof \DOMElement ? $el->parentNode->childNodes : [] as $sib) {
            $n += $sib instanceof \DOMElement && $sib->nodeName === $el->nodeName ? 1 : 0;
        }
        return $n;
    }

    /**
     * Valeurs de l'élément produit : chemin lisible => valeur (balises sans enfant et attributs).
     * Éléments répétés repérés par leur attribut code / name / id… (ex. attributes/attribute[code=dispo_produit]), sinon par leur rang.
     * $keep : seule déclinaison suivie (les autres éléments du même nom sont ignorés ; chemin sans rang).
     * @return array<string,string>
     */
    public static function leaves(\DOMElement $root, ?\DOMElement $keep = null): array
    {
        $out = [];
        self::walk($root, '', $keep, $out);
        ksort($out, SORT_NATURAL);
        return $out;
    }

    private static function walk(\DOMElement $el, string $path, ?\DOMElement $keep, array &$out): void
    {
        $skipAttr = '';
        if ($path !== '' && preg_match('/\[([a-z_]+)=[^\]]*\]$/', $path, $m)) {
            $skipAttr = $m[1]; // attribut déjà dans le chemin
        }
        foreach ($el->attributes ?? [] as $a) {
            if ($a->nodeName !== $skipAttr && !str_starts_with($a->nodeName, 'xmlns')) {
                $out[($path === '' ? '' : $path . '/') . '@' . $a->nodeName] = self::value((string) $a->nodeValue);
            }
        }
        $children = [];
        foreach ($el->childNodes as $c) {
            if ($c instanceof \DOMElement) {
                $children[] = $c;
            }
        }
        if ($children === []) {
            if ($path !== '' || trim((string) $el->textContent) !== '') {
                $out[$path === '' ? '.' : $path] = self::value((string) $el->textContent);
            }
            return;
        }
        foreach ($children as $c) {
            if ($keep !== null && !$c->isSameNode($keep) && $keep->parentNode !== null && $keep->parentNode->isSameNode($el) && $c->nodeName === $keep->nodeName) {
                continue; // autre déclinaison
            }
            $seg = $keep !== null && $c->isSameNode($keep) ? $c->nodeName : self::segment($c, true);
            self::walk($c, ($path === '' ? '' : $path . '/') . $seg, $keep, $out);
        }
    }

    /** Nom de l'élément, avec son identifiant s'il est répété : attribute[code=dispo_produit], image[2]. */
    private static function segment(\DOMElement $el, bool $withRank): string
    {
        if (self::sameSiblings($el) <= 1) {
            return $el->nodeName;
        }
        foreach (self::KEYS as $k) {
            $v = $el->getAttribute($k);
            if ($v === '' || mb_strlen($v) > 60) {
                continue;
            }
            $dup = 0;
            foreach ($el->parentNode->childNodes as $sib) {
                $dup += $sib instanceof \DOMElement && $sib->nodeName === $el->nodeName && $sib->getAttribute($k) === $v ? 1 : 0;
            }
            if ($dup === 1) {
                return $el->nodeName . '[' . $k . '=' . $v . ']';
            }
        }
        if (!$withRank) {
            return $el->nodeName;
        }
        $i = 0;
        foreach ($el->parentNode->childNodes as $sib) {
            if ($sib instanceof \DOMElement && $sib->nodeName === $el->nodeName) {
                $i++;
                if ($sib->isSameNode($el)) {
                    break;
                }
            }
        }
        return $el->nodeName . '[' . $i . ']';
    }

    private static function value(string $v): string
    {
        $v = trim(preg_replace('/\s+/u', ' ', $v) ?? '');
        return mb_strlen($v) > self::MAX_VALUE ? mb_substr($v, 0, self::MAX_VALUE) . '…' : $v;
    }

    /**
     * Champ DeepFind alimenté par chaque chemin du flux (d'après le mapping), pour l'afficher à côté du chemin.
     * @return array<string,string> chemin simple (sans rang ni identifiant) => champ
     */
    public static function labels(array $mapping): array
    {
        $out = [];
        foreach ((array) ($mapping['fields'] ?? []) as $field => $conf) {
            $p = is_array($conf) ? (string) ($conf['path'] ?? '') : (string) $conf;
            $p = preg_replace('#^\./#', '', trim($p)) ?? '';
            if ($p !== '' && preg_match('#^[\w:./@-]+$#u', $p)) {
                $out[$p] ??= (string) $field;
            }
        }
        return $out;
    }

    /** Chemin sans rang ni identifiant (pour retrouver le champ du mapping). */
    public static function plainPath(string $path): string
    {
        return preg_replace('/\[[^\]]*\]/', '', $path) ?? $path;
    }
}
