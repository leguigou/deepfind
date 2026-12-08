<?php

declare(strict_types=1);

namespace DeepFind\Import;

use DeepFind\Db;
use XMLReader;

/**
 * Catalogues › Imports › « Trouver un produit dans les flux » : cherche une référence (SKU parent ou enfant, EAN…) dans les
 * fichiers reçus par les derniers imports de chaque source (fichiers gardés, sinon dernier téléchargement) et renvoie
 * l'extrait XML de l'élément produit qui la contient, avec les lignes où elle apparaît.
 * Recherche en flux (mémoire constante) : pré-filtre texte rapide, puis lecture des seuls éléments qui contiennent le texte.
 */
final class FeedFinder
{
    public const MAX_FRAGMENT_LINES = 400;
    private const CHUNK = 1048576;

    /** Référence saisie : espaces retirés, 1 à 100 caractères, sans balise. */
    public static function clean(string $q): string
    {
        $q = trim(preg_replace('/\s+/u', ' ', $q) ?? '');
        return mb_strlen($q) <= 100 && !preg_match('/[<>]/', $q) ? $q : '';
    }

    /**
     * Fichiers à fouiller pour une source : dernier import complet et dernier delta réussis dont le fichier est gardé ;
     * sinon le dernier téléchargement de l'adresse actuelle.
     * @return list<array{label:string, path:string, run:?array}>
     */
    public static function files(array $source): array
    {
        $out = [];
        foreach (['full', 'delta'] as $type) {
            $runs = Db::all("SELECT id, type, finished_at FROM import_runs WHERE source_id = ? AND type = ? AND status = 'success' ORDER BY id DESC LIMIT 10",
                [(int) $source['id'], $type]);
            foreach ($runs as $r) {
                if (is_file(ImportArchive::feedPath((int) $r['id']))) {
                    $out[] = ['label' => ($type === 'full' ? 'Dernier import complet' : 'Dernier delta') . ' #' . $r['id'] . ' du ' . date('d/m/Y à H:i', (int) strtotime((string) $r['finished_at'])),
                        'path' => ImportArchive::feedPath((int) $r['id']), 'run' => $r];
                    break;
                }
            }
        }
        if ($out === []) {
            $last = FeedFetcher::lastFile($source, 'full');
            if ($last !== null && is_file($last)) {
                $out[] = ['label' => 'Dernier téléchargement du flux (' . date('d/m/Y à H:i', (int) filemtime($last)) . ')', 'path' => $last, 'run' => null];
            }
        }
        return $out;
    }

    /**
     * Cherche la référence dans un fichier, en deux temps :
     * 1. telle quelle dans le XML : valeur d'une balise ou d'un attribut, ou élément d'une liste (« A,B;C|D ») ;
     * 2. sinon, telle que le mapping la construit (préfixe, remplacement, liste de SKU enfants…) : chaque élément est passé au mapping.
     * @return array{found:bool, timeout:bool, position:int, element:string, matches:list<string>, xml:string, lines:list<int>, truncated:bool, mapped:bool, note:string}
     */
    public static function search(string $file, array $mapping, string $kind, string $q, float $deadline): array
    {
        $res = ['found' => false, 'timeout' => false, 'position' => 0, 'element' => '', 'matches' => [], 'xml' => '', 'lines' => [], 'truncated' => false, 'mapped' => false, 'note' => ''];
        if ($q === '') {
            return $res;
        }
        $mapper = new Mapper($mapping, $kind);
        $names = [$mapper->itemElement(), $mapper->deleteElement()];
        if (self::contains($file, $q, $deadline, $res['timeout'])) {
            $n = 0;
            foreach (self::outerItems($file, $names) as [$name, $outer]) {
                $n++;
                if (($n & 255) === 0 && microtime(true) > $deadline) {
                    $res['timeout'] = true;
                    return $res;
                }
                if (mb_stripos($outer, $q, 0, 'UTF-8') !== false && ($hit = self::textMatch($outer, $q)) !== null) {
                    return ['found' => true, 'position' => $n, 'element' => $name, 'mapped' => false, 'note' => ''] + $hit + $res;
                }
            }
        }
        if ($res['timeout'] || $kind !== 'products') {
            return $res;
        }
        return self::mappedSearch($file, $mapper, $q, $deadline) ?? $res;
    }

    /** Éléments recherchés du fichier, en XML brut (lecture en flux). @return \Generator<int, array{0:string, 1:string}> */
    private static function outerItems(string $file, array $names): \Generator
    {
        $uri = XmlItemReader::isGzip($file) ? 'compress.zlib://' . $file : $file;
        $prev = libxml_use_internal_errors(true);
        $r = new XMLReader();
        if (!$r->open($uri, 'UTF-8', LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE)) {
            libxml_use_internal_errors($prev);
            return;
        }
        try {
            $ok = $r->read();
            while ($ok) {
                if ($r->nodeType === XMLReader::ELEMENT && in_array($r->localName, $names, true)) {
                    $name = $r->localName;
                    $outer = $r->readOuterXml();
                    if ($outer !== '') {
                        yield [$name, $outer];
                    }
                    $ok = $r->next();
                    continue;
                }
                $ok = $r->read();
            }
        } finally {
            $r->close();
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
        }
    }

    /**
     * Deuxième passage : chaque élément produit passé au mapping (SKU du produit, des déclinaisons et liste de SKU enfants).
     * Retrouve une référence transformée (ex. préfixe « PC » ajouté au SKU parent) ; lignes surlignées : valeurs brutes d'origine.
     */
    private static function mappedSearch(string $file, Mapper $mapper, string $q, float $deadline): ?array
    {
        $want = mb_strtoupper($q, 'UTF-8');
        $map = $mapper->mapping();
        $n = 0;
        try {
            foreach (XmlItemReader::items($file, [$mapper->itemElement()]) as [, $el]) {
                $n++;
                if (($n & 127) === 0 && microtime(true) > $deadline) {
                    return ['found' => false, 'timeout' => true, 'position' => 0, 'element' => '', 'matches' => [], 'xml' => '', 'lines' => [], 'truncated' => false, 'mapped' => false, 'note' => ''];
                }
                $m = $mapper->mapProduct($el);
                $field = null;
                $raw = [];
                if (mb_strtoupper((string) ($m['fields']['sku'] ?? ''), 'UTF-8') === $want) {
                    $field = 'sku';
                    $raw = Mapper::values($el, self::confPath($map['fields']['sku'] ?? 'sku', 'sku'));
                } elseif (in_array($want, ProductBuilder::childSkus($m['fields']['child_skus'] ?? []), true)) {
                    $field = 'child_skus';
                    $raw = Mapper::values($el, self::confPath($map['fields']['child_skus'] ?? 'child_skus', 'child_skus'));
                } else {
                    foreach ($m['variants'] as $i => $v) {
                        if (mb_strtoupper((string) ($v['fields']['sku'] ?? ''), 'UTF-8') === $want) {
                            $field = 'variante n° ' . ($i + 1) . ' › sku';
                            $vnodes = Mapper::nodes($el, (string) ($map['variants']['path'] ?? ''));
                            $raw = isset($vnodes[$i]) ? Mapper::values($vnodes[$i], self::confPath($map['variants']['fields']['sku'] ?? 'sku', 'sku')) : [];
                            break;
                        }
                    }
                }
                if ($field === null) {
                    continue;
                }
                $conf = $field === 'child_skus' ? ($map['fields']['child_skus'] ?? 'child_skus') : ($field === 'sku' ? ($map['fields']['sku'] ?? 'sku') : ($map['variants']['fields']['sku'] ?? 'sku'));
                $transforms = is_array($conf) ? implode(', ', (array) ($conf['transform'] ?? [])) : '';
                $outer = (string) $el->asXML();
                $render = self::render($outer, array_values(array_filter(array_map('trim', $raw), 'strlen')), [], true);
                if ($render === null) {
                    return null;
                }
                return ['found' => true, 'timeout' => false, 'position' => $n, 'element' => $mapper->itemElement(), 'mapped' => true,
                    'note' => 'La référence n\'est pas écrite telle quelle dans le fichier : c\'est le mapping qui la construit (champ « ' . $field . ' », chemin '
                        . self::confPath($conf, 'sku') . ($transforms !== '' ? ', transformations : ' . $transforms : '') . '). Lignes surlignées : valeur d\'origine.']
                    + $render;
            }
        } catch (\RuntimeException $e) {
            return null;
        }
        return null;
    }

    private static function confPath(mixed $conf, string $default): string
    {
        return is_array($conf) ? (string) ($conf['path'] ?? $default) : (string) $conf;
    }

    /** Pré-filtre : le texte apparaît-il quelque part dans le fichier (décompressé à la volée) ? */
    private static function contains(string $file, string $q, float $deadline, bool &$timeout): bool
    {
        $fh = XmlItemReader::isGzip($file) ? gzopen($file, 'rb') : fopen($file, 'rb');
        if ($fh === false) {
            return false;
        }
        $gz = XmlItemReader::isGzip($file);
        $needle = mb_strtolower($q, 'UTF-8');
        $keep = strlen($needle) + 8;
        $tail = '';
        try {
            while (!($gz ? gzeof($fh) : feof($fh))) {
                $chunk = $gz ? gzread($fh, self::CHUNK) : fread($fh, self::CHUNK);
                if ($chunk === false || $chunk === '') {
                    break;
                }
                $buf = $tail . $chunk;
                if (str_contains(mb_strtolower($buf, 'UTF-8'), $needle)) {
                    return true;
                }
                $tail = substr($buf, -$keep);
                if (microtime(true) > $deadline) {
                    $timeout = true;
                    return false;
                }
            }
        } finally {
            $gz ? gzclose($fh) : fclose($fh);
        }
        return false;
    }

    /**
     * L'élément contient-il la référence comme valeur d'une balise ou d'un attribut, ou dans une liste « A,B;C|D » (casse ignorée) ?
     * @return ?array{matches:list<string>, xml:string, lines:list<int>, truncated:bool, first_line:int}
     */
    private static function textMatch(string $outer, string $q): ?array
    {
        $dom = new \DOMDocument('1.0', 'UTF-8');
        if (!@$dom->loadXML($outer, LIBXML_NONET | LIBXML_PARSEHUGE)) {
            return null;
        }
        $want = mb_strtolower($q, 'UTF-8');
        $paths = [];
        foreach ((new \DOMXPath($dom))->query('//*[not(*)] | //@*') ?: [] as $node) {
            $v = mb_strtolower(trim((string) $node->nodeValue), 'UTF-8');
            if ($v === $want) {
                $paths[] = self::path($node);
            } elseif (preg_match('/[,;|\s]/', $v) && in_array($want, array_map('trim', preg_split('/[,;|\s]+/u', $v) ?: []), true)) {
                $paths[] = self::path($node) . ' (dans une liste)';
            }
        }
        return $paths === [] ? null : self::render($outer, [$q], array_values(array_unique($paths)), false);
    }

    /**
     * Mise en forme de l'élément (indenté), lignes où apparaît l'une des valeurs (mot entier), extrait limité autour de la première.
     * @param list<string> $needles
     * @param list<string> $paths
     */
    private static function render(string $outer, array $needles, array $paths, bool $mapped): ?array
    {
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $dom->preserveWhiteSpace = false;
        if (!@$dom->loadXML($outer, LIBXML_NONET | LIBXML_PARSEHUGE)) {
            return null;
        }
        $dom->formatOutput = true;
        $all = explode("\n", trim((string) $dom->saveXML($dom->documentElement)));
        $lines = [];
        foreach ($all as $i => $line) {
            foreach ($needles as $nd) {
                $alts = array_unique([preg_quote($nd, '/'), preg_quote(htmlspecialchars($nd, ENT_XML1 | ENT_QUOTES), '/')]);
                // valeur entière : seule dans une balise, un attribut, un CDATA ou une liste (« A,B ») ; pas au milieu d'une adresse ou d'un texte
                if (preg_match('/(?<=[>"\',;|\[])\s*(?:' . implode('|', $alts) . ')\s*(?=[<"\',;|\]])/iu', $line)) {
                    $lines[] = $i + 1;
                    break;
                }
            }
        }
        $truncated = count($all) > self::MAX_FRAGMENT_LINES;
        if ($truncated) {
            // zone autour de la première ligne trouvée
            $first = ($lines[0] ?? 1) - 1;
            $from = max(0, min($first - 100, count($all) - self::MAX_FRAGMENT_LINES));
            $all = array_slice($all, $from, self::MAX_FRAGMENT_LINES, true);
        }
        return ['matches' => $paths, 'xml' => implode("\n", $all), 'lines' => $lines, 'truncated' => $truncated, 'first_line' => (int) array_key_first($all) + 1];
    }

    /** Chemin lisible d'un nœud dans l'élément produit, ex. product/variants/variant[2]/sku ou product/ean/@type. */
    private static function path(\DOMNode $node): string
    {
        $parts = [];
        if ($node instanceof \DOMAttr) {
            $parts[] = '@' . $node->name;
            $node = $node->ownerElement;
        }
        while ($node instanceof \DOMElement) {
            $i = 1;
            $same = 0;
            foreach ($node->parentNode instanceof \DOMElement ? $node->parentNode->childNodes : [] as $sib) {
                if ($sib instanceof \DOMElement && $sib->nodeName === $node->nodeName) {
                    $same++;
                    if ($sib->isSameNode($node)) {
                        $i = $same;
                    }
                }
            }
            $parts[] = $node->nodeName . ($same > 1 ? '[' . $i . ']' : '');
            $node = $node->parentNode;
        }
        return implode('/', array_reverse($parts));
    }

    /**
     * Le produit dans l'index de recherche (référence parent ou enfant), ou null.
     * @return ?array{sku:string, name:string, child:bool, available:bool, in_stock:bool, absent_since:?int}
     */
    public static function indexed(string $lang, string $q): ?array
    {
        $up = mb_strtoupper($q, 'UTF-8');
        try {
            $res = \DeepFind\Meili\MeiliClient::search()->multiSearch([['indexUid' => \DeepFind\Config::productIndex($lang), 'q' => '',
                'filter' => [[\DeepFind\Search\Filter::eq('all_skus', $up), \DeepFind\Search\Filter::eq('all_eans', $q)]], 'limit' => 1,
                'attributesToRetrieve' => ['sku', 'name', 'available', 'in_stock', 'absent_since', 'url']]]);
        } catch (\Throwable $e) {
            return null;
        }
        $h = $res[0]['hits'][0] ?? null;
        if ($h === null) {
            return null;
        }
        return ['sku' => (string) ($h['sku'] ?? ''), 'name' => (string) ($h['name'] ?? ''), 'child' => mb_strtoupper((string) ($h['sku'] ?? ''), 'UTF-8') !== $up,
            'available' => (int) ($h['available'] ?? 1) !== 0, 'in_stock' => !empty($h['in_stock']), 'absent_since' => isset($h['absent_since']) ? (int) $h['absent_since'] : null,
            'url' => (string) ($h['url'] ?? '')];
    }

    /**
     * État du produit (référence parent) dans la liste de chaque import gardé de la source, du plus récent au plus ancien.
     * @return list<array{run:int, type:string, date:string, row:?array}>
     */
    public static function history(array $source, string $parentSku, int $limit = 15): array
    {
        $out = [];
        $up = mb_strtoupper($parentSku, 'UTF-8');
        foreach (Db::all("SELECT id, type, finished_at FROM import_runs WHERE source_id = ? AND type IN ('full','delta') AND status = 'success' ORDER BY id DESC LIMIT " . (int) $limit,
            [(int) $source['id']]) as $r) {
            if (ImportArchive::files((int) $r['id'])['list'] === null) {
                continue;
            }
            $row = null;
            foreach (ImportArchive::rows((int) $r['id']) as $x) {
                if (mb_strtoupper((string) $x['sku'], 'UTF-8') === $up) {
                    $row = $x;
                    break;
                }
            }
            $out[] = ['run' => (int) $r['id'], 'type' => (string) $r['type'], 'date' => (string) $r['finished_at'], 'row' => $row];
        }
        return $out;
    }
}
