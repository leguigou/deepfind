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
     * Cherche la référence dans un fichier.
     * @return array{found:bool, timeout:bool, position:int, element:string, matches:list<string>, xml:string, lines:list<int>, truncated:bool}
     */
    public static function search(string $file, array $mapping, string $kind, string $q, float $deadline): array
    {
        $res = ['found' => false, 'timeout' => false, 'position' => 0, 'element' => '', 'matches' => [], 'xml' => '', 'lines' => [], 'truncated' => false];
        if ($q === '' || !self::contains($file, $q, $deadline, $res['timeout'])) {
            return $res;
        }
        $mapper = new Mapper($mapping, $kind);
        $names = [$mapper->itemElement(), $mapper->deleteElement()];
        $uri = XmlItemReader::isGzip($file) ? 'compress.zlib://' . $file : $file;
        $prev = libxml_use_internal_errors(true);
        $r = new XMLReader();
        if (!$r->open($uri, 'UTF-8', LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE)) {
            libxml_use_internal_errors($prev);
            return $res;
        }
        $n = 0;
        try {
            $ok = $r->read();
            while ($ok) {
                if ($r->nodeType === XMLReader::ELEMENT && in_array($r->localName, $names, true)) {
                    $n++;
                    if (($n & 255) === 0 && microtime(true) > $deadline) {
                        $res['timeout'] = true;
                        return $res;
                    }
                    $outer = $r->readOuterXml();
                    if ($outer !== '' && mb_stripos($outer, $q, 0, 'UTF-8') !== false && ($hit = self::match($outer, $q)) !== null) {
                        return ['found' => true, 'timeout' => false, 'position' => $n, 'element' => $r->localName] + $hit;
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
        return $res;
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
     * L'élément contient-il la référence comme valeur exacte (texte d'une balise ou d'un attribut, sans tenir compte de la casse) ?
     * @return ?array{matches:list<string>, xml:string, lines:list<int>, truncated:bool}
     */
    private static function match(string $outer, string $q): ?array
    {
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $dom->preserveWhiteSpace = false;
        if (!@$dom->loadXML($outer, LIBXML_NONET | LIBXML_PARSEHUGE)) {
            return null;
        }
        $want = mb_strtolower($q, 'UTF-8');
        $paths = [];
        $xp = new \DOMXPath($dom);
        foreach ($xp->query('//*[not(*)] | //@*') ?: [] as $node) {
            if (mb_strtolower(trim((string) $node->nodeValue), 'UTF-8') === $want) {
                $paths[] = self::path($node);
            }
        }
        if ($paths === []) {
            return null;
        }
        $dom->formatOutput = true;
        $xml = trim((string) $dom->saveXML($dom->documentElement));
        $all = explode("\n", $xml);
        $truncated = count($all) > self::MAX_FRAGMENT_LINES;
        $lines = [];
        foreach ($all as $i => $line) {
            if (preg_match('/>\s*' . preg_quote(htmlspecialchars($q, ENT_XML1), '/') . '\s*</iu', $line)
                || preg_match('/="\s*' . preg_quote(htmlspecialchars($q, ENT_XML1 | ENT_QUOTES), '/') . '\s*"/iu', $line)
                || preg_match('/<!\[CDATA\[\s*' . preg_quote($q, '/') . '\s*\]\]>/iu', $line)) {
                $lines[] = $i + 1;
            }
        }
        if ($truncated) {
            // on garde le début de l'élément et la zone autour de la première ligne trouvée
            $first = ($lines[0] ?? 1) - 1;
            $from = max(0, min($first - 100, count($all) - self::MAX_FRAGMENT_LINES));
            $keep = array_slice($all, $from, self::MAX_FRAGMENT_LINES, true);
            $all = $keep;
        }
        return ['matches' => array_values(array_unique($paths)), 'xml' => implode("\n", $all), 'lines' => $lines, 'truncated' => $truncated,
            'first_line' => (int) array_key_first($all) + 1];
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
