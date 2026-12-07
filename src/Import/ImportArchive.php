<?php

declare(strict_types=1);

namespace DeepFind\Import;

use DeepFind\Config;
use DeepFind\Settings;

/**
 * Historique des fichiers d'import, gardés N jours sur le serveur (Paramètres › Imports du catalogue) :
 *  - run-<id>.xml.gz : le flux tel que reçu (compressé), téléchargeable ;
 *  - run-<id>.csv.gz : la liste des produits de l'import (SKU, nom, marque, prix, stock, statut), pour comparer deux imports
 *    et retrouver les produits disparus ou désactivés (export CSV séparé par des points-virgules).
 * Jamais bloquant : une erreur d'écriture n'arrête pas l'import.
 */
final class ImportArchive
{
    /** colonnes de la liste interne (et de l'export CSV) */
    public const COLUMNS = ['sku', 'name', 'brand', 'price', 'in_stock', 'status', 'reason', 'url', 'category'];

    public const STATUS = [
        'ok' => 'indexé',
        'updated' => 'mis à jour',
        'deleted' => 'supprimé par le delta',
        'rejected' => 'rejeté',
        'excluded' => 'exclu par le mapping',
    ];

    /** @var resource|null */
    private static $out = null;

    private static int $count = 0;

    private static string $path = '';

    public static function days(): int
    {
        return max(0, min(90, Settings::int('import_archive_days')));
    }

    public static function dir(): string
    {
        return Config::varDir('imports');
    }

    public static function feedPath(int $runId): string
    {
        return self::dir() . '/run-' . $runId . '.xml.gz';
    }

    public static function listPath(int $runId): string
    {
        return self::dir() . '/run-' . $runId . '.csv.gz';
    }

    /** Début d'un import : purge des anciens fichiers, copie compressée du flux, ouverture de la liste des produits. */
    public static function start(int $runId, string $file, bool $products): void
    {
        self::close();
        try {
            self::purge();
            if ($runId <= 0 || self::days() === 0) {
                return;
            }
            self::compress($file, self::feedPath($runId));
            // empreinte du fichier reçu : deux imports du même fichier sont signalés « identiques » dans la comparaison
            @file_put_contents(self::dir() . '/run-' . $runId . '.sha1', (string) hash_file('sha1', $file));
            if ($products) {
                $fh = gzopen(self::listPath($runId), 'wb6');
                if ($fh !== false) {
                    self::$out = $fh;
                    self::$count = 0;
                    self::$path = self::listPath($runId);
                    self::write(self::COLUMNS);
                }
            }
        } catch (\Throwable) {
            self::close();
        }
    }

    /** Ajoute un produit à la liste de l'import en cours. @param array<string,mixed> $doc */
    public static function product(array $doc, string $status = 'ok', string $reason = ''): void
    {
        if (self::$out === null) {
            return;
        }
        self::$count++;
        self::write([
            (string) ($doc['sku'] ?? ''),
            (string) ($doc['name'] ?? ''),
            (string) ($doc['brand'] ?? ''),
            isset($doc['final_price']) ? number_format((float) $doc['final_price'], 2, '.', '') : '',
            isset($doc['in_stock']) ? (string) (int) $doc['in_stock'] : '',
            $status,
            $reason,
            (string) ($doc['url'] ?? ''),
            (string) (($doc['category_paths'] ?? [])[0] ?? ''),
        ]);
    }

    public static function close(): void
    {
        if (self::$out !== null) {
            @gzclose(self::$out);
            self::$out = null;
            if (self::$count === 0) {
                @unlink(self::$path); // import arrêté avant la lecture des produits : pas de liste vide
            }
        }
    }

    /** @param list<string> $row */
    private static function write(array $row): void
    {
        $line = implode(';', array_map(static function (string $v): string {
            $v = str_replace(["\r", "\n"], ' ', $v);
            return preg_match('/[;"]/', $v) === 1 ? '"' . str_replace('"', '""', $v) . '"' : $v;
        }, $row)) . "\n";
        @gzwrite(self::$out, $line);
    }

    private static function compress(string $src, string $dest): void
    {
        $in = @fopen($src, 'rb');
        $out = @gzopen($dest . '.part', 'wb6');
        if ($in === false || $out === false) {
            return;
        }
        while (!feof($in)) {
            gzwrite($out, (string) fread($in, 1048576));
        }
        fclose($in);
        gzclose($out);
        rename($dest . '.part', $dest);
    }

    /** Supprime les fichiers plus anciens que la durée de conservation (tous, si la conservation est désactivée). */
    public static function purge(): int
    {
        $limit = time() - self::days() * 86400;
        $n = 0;
        foreach (glob(self::dir() . '/run-*') ?: [] as $f) {
            if (self::days() === 0 || filemtime($f) < $limit) {
                $n += @unlink($f) ? 1 : 0;
            }
        }
        return $n;
    }

    /** @return array{feed:int|null, list:int|null} taille des fichiers gardés (octets), null si absent */
    public static function files(int $runId): array
    {
        return [
            'feed' => is_file(self::feedPath($runId)) ? (int) filesize(self::feedPath($runId)) : null,
            'list' => is_file(self::listPath($runId)) ? (int) filesize(self::listPath($runId)) : null,
        ];
    }

    /** Empreinte du fichier reçu (null si inconnue). */
    public static function hash(int $runId): ?string
    {
        $f = self::dir() . '/run-' . $runId . '.sha1';
        $h = is_file($f) ? trim((string) file_get_contents($f)) : '';
        return $h !== '' ? $h : null;
    }

    /** @return array{products:int, ok:int, rejected:int, excluded:int, deleted:int} nombre de lignes de la liste, par statut */
    public static function counts(int $runId): array
    {
        $c = ['products' => 0, 'ok' => 0, 'rejected' => 0, 'excluded' => 0, 'deleted' => 0];
        foreach (self::rows($runId) as $r) {
            $c['products']++;
            $k = $r['status'] === 'updated' ? 'ok' : $r['status'];
            if (isset($c[$k])) {
                $c[$k]++;
            }
        }
        return $c;
    }

    /** Lignes de la liste d'un import. @return \Generator<int, array<string,string>> */
    public static function rows(int $runId): \Generator
    {
        $fh = is_file(self::listPath($runId)) ? gzopen(self::listPath($runId), 'rb') : false;
        if ($fh === false) {
            return;
        }
        $head = null;
        while (($line = gzgets($fh)) !== false) {
            $cells = str_getcsv(rtrim($line, "\n"), ';', '"', '');
            if ($head === null) {
                $head = $cells;
                continue;
            }
            if (count($cells) === count($head)) {
                yield array_combine($head, $cells);
            }
        }
        gzclose($fh);
    }

    /**
     * Compare deux imports (A = le plus ancien, B = le plus récent), par SKU.
     * @return array<string, list<array{sku:string, name:string, brand:string, before:string, after:string, url:string, category:string}>>
     */
    public static function compare(int $a, int $b): array
    {
        $old = [];
        foreach (self::rows($a) as $r) {
            $old[mb_strtoupper($r['sku'], 'UTF-8')] = $r;
        }
        $out = ['gone' => [], 'rejected' => [], 'out_of_stock' => [], 'price' => [], 'back' => [], 'new' => []];
        $label = static fn (array $r): string => self::describe($r);
        $line = static fn (array $r, array $prev, array $cur): array => ['sku' => $r['sku'], 'name' => $r['name'], 'brand' => $r['brand'],
            'before' => $prev === [] ? '—' : $label($prev), 'after' => $cur === [] ? '—' : $label($cur), 'url' => $r['url'], 'category' => $r['category']];
        $seen = [];
        foreach (self::rows($b) as $r) {
            $k = mb_strtoupper($r['sku'], 'UTF-8');
            $seen[$k] = true;
            $p = $old[$k] ?? null;
            $okNow = in_array($r['status'], ['ok', 'updated'], true);
            $okBefore = $p !== null && in_array($p['status'], ['ok', 'updated'], true);
            if ($p === null) {
                $out[$okNow ? 'new' : 'rejected'][] = $line($r, [], $r);
            } elseif ($okBefore && !$okNow) {
                $out['rejected'][] = $line($r, $p, $r);
            } elseif (!$okBefore && $okNow) {
                $out['back'][] = $line($r, $p, $r);
            } elseif ($okNow && $p['in_stock'] === '1' && $r['in_stock'] === '0') {
                $out['out_of_stock'][] = $line($r, $p, $r);
            } elseif ($okNow && $p['in_stock'] === '0' && $r['in_stock'] === '1') {
                $out['back'][] = $line($r, $p, $r);
            } elseif ($okNow && $p['price'] !== '' && $r['price'] !== '' && abs((float) $p['price'] - (float) $r['price']) >= 0.01) {
                $out['price'][] = $line($r, $p, $r);
            }
        }
        foreach ($old as $k => $p) {
            if (!isset($seen[$k]) && in_array($p['status'], ['ok', 'updated'], true)) {
                $out['gone'][] = $line($p, $p, []);
            }
        }
        return $out;
    }

    public const GROUPS = [
        'gone' => ['Disparus du flux', 'Présents dans le premier fichier, absents du second : désactivés automatiquement (non vendables).'],
        'rejected' => ['Rejetés ou exclus', 'Présents dans le second fichier mais refusés (prix manquant, URL manquante…) ou exclus par la règle du mapping.'],
        'out_of_stock' => ['Passés hors stock', 'Toujours dans le flux, mais en rupture dans le second fichier.'],
        'price' => ['Prix modifié', 'Prix de vente différent entre les deux fichiers.'],
        'back' => ['De retour', 'Rejetés ou hors stock dans le premier fichier, de nouveau vendables dans le second.'],
        'new' => ['Nouveaux', 'Absents du premier fichier.'],
    ];

    /** « 49,90 € · en stock » / « rejeté : prix manquant » */
    public static function describe(array $r): string
    {
        if (!in_array($r['status'], ['ok', 'updated'], true)) {
            return (self::STATUS[$r['status']] ?? $r['status']) . ($r['reason'] !== '' ? ' : ' . $r['reason'] : '');
        }
        $parts = [];
        if ($r['price'] !== '') {
            $parts[] = number_format((float) $r['price'], 2, ',', ' ') . ' €';
        }
        if ($r['in_stock'] !== '') {
            $parts[] = $r['in_stock'] === '1' ? 'en stock' : 'hors stock';
        }
        return implode(' · ', $parts) ?: (self::STATUS[$r['status']] ?? $r['status']);
    }
}
