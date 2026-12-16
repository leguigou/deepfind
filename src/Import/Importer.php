<?php

declare(strict_types=1);

namespace DeepFind\Import;

use DeepFind\Config;
use DeepFind\Db;
use DeepFind\Meili\MeiliClient;
use DeepFind\Rules\RulesRepository;
use DeepFind\Search\IndexSettings;
use DeepFind\Settings;
use DeepFind\Text;

/**
 * Orchestration d'un import :
 *  - complet  : construction d'un index temporaire puis bascule instantanée (aucune coupure pour les visiteurs) ;
 *  - delta    : mise à jour stock/prix/suppressions directement dans l'index en ligne.
 */
final class Importer
{
    private const BATCH = 1000;

    /** @var callable(string):void */
    private $logger;

    private array $report = [];

    private int $runId = 0;
    private string $type = 'full';
    /** @var array<string,int|string> état d'avancement écrit dans import_runs */
    private array $prog = [];
    private float $progAt = 0.0;
    private int $progLogged = -1;

    public function __construct(private readonly MeiliClient $meili, ?callable $logger = null)
    {
        $this->logger = $logger ?? static function (string $m): void {
        };
    }

    public static function source(string $code): ?array
    {
        return Db::one('SELECT * FROM sources WHERE project_id = ? AND code = ?', [\DeepFind\Project::id(), $code]);
    }

    public static function queue(int $sourceId, string $type, string $trigger): int
    {
        return Db::insert('import_runs', [
            'source_id' => $sourceId, 'type' => $type, 'status' => 'queued', 'trigger_by' => $trigger,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /** Lance un import et retourne la ligne import_runs finale. */
    public function run(array $source, string $type, string $trigger = 'cli', ?int $runId = null): array
    {
        if (!in_array($type, ['full', 'delta', 'scores'], true)) {
            throw new \InvalidArgumentException('Type d\'import inconnu : ' . $type);
        }
        // L'import travaille dans le projet de sa source (index, paramètres, règles, boosts du projet)
        \DeepFind\Project::use((int) ($source['project_id'] ?? 1));
        $runId ??= self::queue((int) $source['id'], $type, $trigger);
        Db::update('import_runs', ['status' => 'running', 'started_at' => date('Y-m-d H:i:s')], 'id = ?', [$runId]);
        $lockName = 'deepfind_import_' . (int) ($source['project_id'] ?? 1) . '_' . $source['code'];
        $locked = (int) Db::value('SELECT GET_LOCK(?, 0)', [$lockName]) === 1;
        $this->report = ['rejects' => [], 'reject_samples' => [], 'read' => 0, 'indexed' => 0, 'rejected' => 0, 'skipped' => 0];
        $this->runId = $runId;
        $this->type = $type;
        $this->prog = ['phase' => 'download', 'items_total' => 0, 'bytes_done' => 0, 'bytes_total' => 0, 'tasks_done' => 0, 'tasks_total' => 0];
        $this->progLogged = -1;
        $start = microtime(true);
        $status = 'success';
        $message = '';
        try {
            if (!$locked) {
                throw new \RuntimeException('Un import est déjà en cours pour cette source.');
            }
            $this->log(sprintf('Import %s de la source %s (%s)', $type, $source['code'], $source['kind']));
            if ($type === 'scores') {
                $this->refreshScores((string) $source['lang']);
                throw new ScoresDone();
            }
            $this->progress('download', [], true);
            $file = FeedFetcher::fetch($source, $type, function (int $done, int $total): void {
                $this->progress('download', ['bytes_done' => $done, 'bytes_total' => $total]);
            });
            $size = (int) filesize($file);
            // historique : flux compressé + liste des produits, gardés N jours (Paramètres › Imports du catalogue)
            ImportArchive::start($runId, $file, $source['kind'] !== 'posts');
            $this->log('Flux : ' . basename($file) . ' (' . round($size / 1048576, 1) . ' Mo)');
            $mapping = json_decode((string) $source['mapping'], true);
            if (!is_array($mapping)) {
                throw new \RuntimeException('Mapping JSON invalide pour la source ' . $source['code']);
            }
            // Comptage préalable des éléments (lecture rapide sans décodage) : permet un pourcentage réel.
            $this->progress('count', ['bytes_done' => $size, 'bytes_total' => $size], true);
            $itemEl = (string) ($mapping['item_element'] ?? ($source['kind'] === 'posts' ? 'post' : 'product'));
            $total = XmlItemReader::count($file, [$itemEl]);
            $this->log(sprintf('%d élément(s) <%s> à traiter', $total, $itemEl));
            if ($type === 'full') {
                $this->checkStructure($source, $mapping, $file);
            }
            $this->progress('read', ['items_total' => $total], true);
            if ($source['kind'] === 'posts') {
                if ($type === 'delta') {
                    throw new \RuntimeException('Les articles de blog ne gèrent que l\'import complet.');
                }
                $this->fullPosts($source, $mapping, $file, $runId);
            } elseif ($type === 'full') {
                $this->fullProducts($source, $mapping, $file, $runId);
            } else {
                $this->deltaProducts($source, $mapping, $file);
            }
            $message = sprintf('%d lus, %d indexés, %d rejetés', $this->report['read'], $this->report['indexed'], $this->report['rejected'])
                . (!empty($this->report['excluded']) ? sprintf(', %d exclus', $this->report['excluded']) : '');
            $this->prog['phase'] = 'done';
        } catch (ScoresDone) {
            $message = sprintf('%d produits relus, %d scores mis à jour', $this->report['read'], $this->report['indexed']);
            $this->prog['phase'] = 'done';
        } catch (AbortImport $e) {
            $status = 'aborted';
            $message = $e->getMessage();
        } catch (\Throwable $e) {
            $status = 'failed';
            $message = $e->getMessage();
        } finally {
            if ($locked) {
                Db::value('SELECT RELEASE_LOCK(?)', [$lockName]);
            }
            Db::exec('DELETE FROM import_staging WHERE run_id = ?', [$runId]);
            ImportArchive::close();
        }
        $this->report['duration_s'] = round(microtime(true) - $start, 1);
        $this->report['memory_peak_mb'] = round(memory_get_peak_usage(true) / 1048576, 1);
        $this->log(strtoupper($status) . ' : ' . $message . ' (' . $this->report['duration_s'] . ' s)');
        Db::update('import_runs', [
            'status' => $status,
            'finished_at' => date('Y-m-d H:i:s'),
            'items_read' => $this->report['read'],
            'items_indexed' => $this->report['indexed'],
            'items_rejected' => $this->report['rejected'],
            'message' => Text::truncate($message, 2000),
            'report' => Text::json($this->report),
            'phase' => $status === 'success' ? 'done' : $this->prog['phase'],
            'progress_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [$runId]);
        // alertes e-mail (échec, produits désactivés, baisse du catalogue) : jamais bloquant
        try {
            \DeepFind\Alerts\Alerts::afterImport($source, $type, $status, $message, $this->report);
        } catch (\Throwable $e) {
            $this->log('Alerte e-mail : ' . $e->getMessage());
        }
        return Db::one('SELECT * FROM import_runs WHERE id = ?', [$runId]) ?? [];
    }

    /**
     * Le fichier ressemble-t-il encore à celui qui a servi au mapping ? Analyse des premiers éléments (rapide) comparée
     * à la structure relevée à l'enregistrement du mapping : élément produit renommé, champs mappés disparus, nouvelles balises.
     * Simple signalement dans le rapport : l'import continue (la protection du catalogue reste active).
     */
    private function checkStructure(array $source, array $mapping, string $file): void
    {
        try {
            $insp = FeedInspector::inspect($file, (string) ($mapping['item_element'] ?? ''), 300, false);
            $saved = FeedStructure::decode($source['feed_structure'] ?? null);
            $cmp = FeedStructure::compare($mapping, (string) $source['kind'], $saved, FeedStructure::fromInspection($insp), true);
        } catch (\Throwable $e) {
            $this->log('Vérification de la structure du flux impossible : ' . $e->getMessage());
            return;
        }
        if (!$cmp['changed']) {
            return;
        }
        $this->report['structure'] = [
            'item' => $cmp['item'],
            'missing' => $cmp['missing'],
            'added' => array_slice($cmp['added'], 0, 30),
            'added_count' => count($cmp['added']),
        ];
        if ($cmp['item'] !== null) {
            $this->log(sprintf('ATTENTION : élément <%s> absent du flux (le fichier contient <%s>) : vérifiez le mapping.', $cmp['item'][0], $cmp['item'][1]));
        }
        if ($cmp['missing'] !== []) {
            $this->log('ATTENTION : champs mappés introuvables dans le flux : ' . implode(', ', array_map(static fn ($m) => $m['label'] . ' (' . $m['path'] . ')', $cmp['missing'])) . '. Vérifiez le mapping.');
        }
        if ($cmp['added'] !== []) {
            $this->log(count($cmp['added']) . ' nouvelle(s) balise(s) dans le flux : ' . implode(', ', array_slice($cmp['added'], 0, 10)) . (count($cmp['added']) > 10 ? '…' : ''));
        }
    }

    // ================================================================== Produits : import complet

    private function fullProducts(array $source, array $mapping, string $file, int $runId): void
    {
        $lang = $source['lang'];
        $live = Config::productIndex($lang);
        $tmp = $live . '_tmp';
        $mapper = new Mapper($mapping, 'products');
        $builder = ProductBuilder::forLang($lang)->withKeepInStock($mapper->keepInStockRule());
        $synonyms = RulesRepository::meiliSynonyms($lang);

        // État de l'index en ligne avant l'import : vendables / désactivés auto (pour le comparatif et la réactivation)
        $previous = $this->liveAvailability($live);
        $seen = [];
        $excluded = []; // exclus par la règle d'exclusion du mapping : retirés de l'index (ni gardés « non vendables », ni comptés dans la baisse)

        $this->prepareTmpIndex($tmp, IndexSettings::products($lang, [], $synonyms));
        $tasks = [];
        $batch = [];
        $push = function (array|string $doc, string $sku) use (&$batch, &$tasks, $tmp, &$seen, &$excluded, $mapper): void {
            if (is_string($doc)) {
                $this->reject($doc, $sku);
                ImportArchive::product(['sku' => $sku], 'rejected', $doc);
                return;
            }
            if ($mapper->excludes($doc)) {
                ImportArchive::product($doc, 'excluded');
                $excluded[(string) $doc['id']] = true;
                $this->report['excluded'] = ($this->report['excluded'] ?? 0) + 1;
                if (count($this->report['excluded_samples'] ?? []) < 20) {
                    $this->report['excluded_samples'][] = $sku;
                }
                return;
            }
            $seen[(string) $doc['id']] = true;
            ImportArchive::product($doc);
            $batch[] = $doc;
            $this->report['indexed']++;
            if (count($batch) >= self::BATCH) {
                $tasks[] = $this->meili->addDocuments($tmp, $batch);
                $batch = [];
                $this->log('… ' . $this->report['indexed'] . ' produits envoyés');
            }
        };

        if ($mapper->variantMode() === 'nested') {
            foreach (XmlItemReader::items($file, [$mapper->itemElement()]) as [, $el]) {
                $this->report['read']++;
                $this->progress('read');
                $m = $mapper->mapProduct($el);
                $push($builder->build($m, $m['variants']), (string) ($m['fields']['sku'] ?? ''));
            }
        } else {
            $this->stageFlat($mapper, $file, $runId);
            $this->progress('group', [], true);
            $this->buildFromStaging($mapper, $builder, $runId, $push);
        }
        if ($batch !== []) {
            $tasks[] = $this->meili->addDocuments($tmp, $batch);
        }
        if ($excluded !== []) {
            $this->log(count($excluded) . ' produit(s) exclu(s) par la règle d\'exclusion du mapping (retirés de l\'index).');
            if ($previous !== null) {
                // exclusion voulue : ni gardés comme « désactivés auto », ni comptés dans la baisse du nombre de produits
                $previous['on'] = array_diff_key($previous['on'], $excluded);
                $previous['off'] = array_diff_key($previous['off'], $excluded);
            }
        }
        // Produits absents du flux (ou rejetés) : gardés dans l'index comme non vendables, réactivés s'ils reviennent
        $tasks = [...$tasks, ...$this->retainAbsent($live, $tmp, $previous, $seen)];
        $this->log('Attente de l\'indexation Meilisearch…');
        $this->waitTasks($tasks);

        $filterable = [];
        $labels = [];
        foreach ($builder->attributeMeta as $code => $meta) {
            $labels[$code] = $meta['label'];
            if ($meta['filterable']) {
                $filterable[] = $code;
            }
        }
        sort($filterable);
        if ($filterable !== []) {
            $this->meili->waitTask($this->meili->updateSettings($tmp, ['filterableAttributes' => IndexSettings::products($lang, $filterable, [])['filterableAttributes']]));
        }
        $this->report['filterable_attributes'] = $filterable;

        $this->swapIfSafe($live, $tmp, IndexSettings::products($lang, $filterable, $synonyms), count($seen), $previous === null ? null : count($previous['on']));
        Settings::set('attr_labels_' . $lang, Text::json(array_intersect_key($labels, array_flip($filterable))));
        // l'index en ligne connaît maintenant le champ « available » : les recherches peuvent filtrer dessus
        Settings::set('available_filter_' . $lang, '1');
        RulesRepository::bumpVersion();
    }

    /** Flux à plat (parents et enfants sur des lignes distinctes) : passage par une table de travail MySQL. */
    private function stageFlat(Mapper $mapper, string $file, int $runId): void
    {
        $rows = [];
        $flush = static function () use (&$rows): void {
            if ($rows === []) {
                return;
            }
            $sql = 'INSERT INTO import_staging (run_id, group_key, is_child, payload) VALUES ' . implode(',', array_fill(0, count($rows), '(?,?,?,?)'));
            Db::exec($sql, array_merge(...$rows));
            $rows = [];
        };
        $byKey = $mapper->parentMatch();
        foreach (XmlItemReader::items($file, [$mapper->itemElement()]) as [, $el]) {
            $this->report['read']++;
            $this->progress('read');
            $m = $mapper->mapProduct($el);
            $parent = trim((string) ($m['fields']['parent_id'] ?? ''));
            $own = trim((string) ($m['fields'][$byKey] ?? ''));
            $isChild = $parent !== '' && $parent !== $own;
            $groupKey = $isChild ? $parent : $own;
            if ($groupKey === '') {
                $this->reject($byKey === 'sku' ? 'SKU manquant' : 'identifiant manquant', (string) ($m['fields']['sku'] ?? ''));
                continue;
            }
            $rows[] = [$runId, Text::truncate($groupKey, 190), $isChild ? 1 : 0, serialize($m)];
            if (count($rows) >= 500) {
                $flush();
            }
        }
        $flush();
    }

    private function buildFromStaging(Mapper $mapper, ProductBuilder $builder, int $runId, callable $push): void
    {
        $pdo = Db::connect(false);
        $st = $pdo->prepare('SELECT group_key, is_child, payload FROM import_staging WHERE run_id = ? ORDER BY group_key, is_child, id');
        $st->execute([$runId]);
        $currentKey = null;
        $parent = null;
        $children = [];
        $emit = function () use (&$parent, &$children, $builder, $push): void {
            if ($parent === null) {
                foreach ($children as $c) {
                    $this->reject('enfant sans parent', (string) ($c['fields']['sku'] ?? ''));
                }
            } else {
                $push($builder->build($parent, $children), (string) ($parent['fields']['sku'] ?? ''));
            }
            $parent = null;
            $children = [];
        };
        while ($row = $st->fetch()) {
            if ($row['group_key'] !== $currentKey) {
                if ($currentKey !== null) {
                    $emit();
                }
                $currentKey = $row['group_key'];
            }
            $m = unserialize($row['payload'], ['allowed_classes' => false]);
            if ((int) $row['is_child'] === 0 && $parent === null) {
                $parent = $m;
            } elseif ((int) $row['is_child'] === 0) {
                $this->reject('doublon', (string) ($m['fields']['sku'] ?? ''));
            } else {
                $children[] = ['fields' => $m['fields'], 'attributes' => $m['attributes']];
            }
        }
        if ($currentKey !== null) {
            $emit();
        }
        $st->closeCursor();
    }

    // ================================================================== Produits : delta

    private function deltaProducts(array $source, array $mapping, string $file): void
    {
        $live = Config::productIndex($source['lang']);
        if ($this->meili->getIndex($live) === null) {
            throw new \RuntimeException('Index ' . $live . ' absent : lancez d\'abord un import complet.');
        }
        $mapper = new Mapper($mapping, 'products');
        $builder = ProductBuilder::forLang($source['lang'])->withKeepInStock($mapper->keepInStockRule());
        $changes = [];
        $deletes = [];
        foreach (XmlItemReader::items($file, [$mapper->itemElement(), $mapper->deleteElement()]) as [$name, $el]) {
            if ($name === $mapper->deleteElement()) {
                foreach ($mapper->deletedSkus($el) as $sku) {
                    $deletes[] = mb_strtoupper($sku, 'UTF-8');
                }
                continue;
            }
            $this->report['read']++;
            $this->progress('read');
            $m = $mapper->mapProduct($el, true);
            $sku = trim((string) ($m['fields']['sku'] ?? ''));
            if ($sku === '') {
                $this->reject('SKU manquant', '');
                continue;
            }
            $changes[] = ['sku' => mb_strtoupper($sku, 'UTF-8'), 'fields' => $m['fields']];
            foreach ($m['variants'] as $v) {
                $vsku = trim((string) ($v['fields']['sku'] ?? ''));
                if ($vsku !== '') {
                    $changes[] = ['sku' => mb_strtoupper($vsku, 'UTF-8'), 'fields' => $v['fields']];
                }
            }
        }
        $this->report['deleted_requested'] = count($deletes);
        $this->report['live_documents'] = (int) ($this->meili->stats($live)['numberOfDocuments'] ?? 0);
        $this->report['went_unavailable'] = 0;

        $tasks = [];
        $all = array_merge(
            array_map(static fn ($c) => ['op' => 'update'] + $c, $changes),
            array_map(static fn ($s) => ['op' => 'delete', 'sku' => $s, 'fields' => []], $deletes)
        );
        foreach (array_chunk($all, 200) as $chunk) {
            $skus = array_values(array_unique(array_column($chunk, 'sku')));
            $docs = [];
            $bySku = [];
            $wasOn = [];
            foreach ($this->meili->fetchDocuments($live, self::inFilter('all_skus', $skus), 1000) as $doc) {
                $docs[$doc['id']] = $doc;
                $wasOn[$doc['id']] = (int) ($doc['in_stock'] ?? 1) === 1 && (int) ($doc['available'] ?? 1) === 1;
                foreach ($doc['all_skus'] as $s) {
                    $bySku[$s] = $doc['id'];
                }
            }
            $touched = [];
            $toDelete = [];
            foreach ($chunk as $c) {
                $id = $bySku[$c['sku']] ?? null;
                if ($id === null || !isset($docs[$id])) {
                    // produit exclu par la règle d'exclusion du mapping : absent de l'index, la mise à jour est ignorée
                    $why = !empty($mapping['exclude']['conditions']) ? 'SKU inconnu ou exclu par le mapping' : 'SKU inconnu (sera créé au prochain import complet)';
                    $this->reject($why, $c['sku']);
                    ImportArchive::product(['sku' => $c['sku']], 'rejected', $why);
                    continue;
                }
                $doc = &$docs[$id];
                $isParent = mb_strtoupper($doc['sku'], 'UTF-8') === $c['sku'];
                if ($c['op'] === 'delete') {
                    if ($isParent) {
                        $toDelete[$id] = true;
                    } else {
                        $doc['variants'] = array_values(array_filter($doc['variants'], static fn ($v) => mb_strtoupper($v['sku'], 'UTF-8') !== $c['sku']));
                        // SKU d'un enfant listé dans le parent (skus_enfants) : n'est plus cherchable
                        $doc['child_skus'] = array_values(array_diff((array) ($doc['child_skus'] ?? []), [$c['sku']]));
                        $touched[$id] = true;
                    }
                } elseif ($isParent) {
                    self::applyParentChanges($doc, $c['fields']);
                    $touched[$id] = true;
                } else {
                    foreach ($doc['variants'] as &$v) {
                        if (mb_strtoupper($v['sku'], 'UTF-8') === $c['sku']) {
                            foreach (['price', 'final_price', 'in_stock', 'salable_qty', 'url', 'image', 'ean'] as $k) {
                                if (array_key_exists($k, $c['fields'])) {
                                    $v[$k] = $c['fields'][$k];
                                }
                            }
                        }
                    }
                    unset($v);
                    $touched[$id] = true;
                }
                unset($doc);
            }
            $out = [];
            foreach (array_keys($touched) as $id) {
                if (!isset($toDelete[$id])) {
                    $new = $builder->computeDerived($builder->applySignals($docs[$id]));
                    if (!empty($wasOn[$id]) && (int) ($new['in_stock'] ?? 1) === 0) {
                        $this->report['went_unavailable']++; // passé hors stock par ce delta (alerte « produits désactivés »)
                    }
                    $out[] = $new;
                    ImportArchive::product($new, 'updated');
                }
            }
            foreach (array_keys($toDelete) as $id) {
                ImportArchive::product($docs[$id], 'deleted');
            }
            if ($out !== []) {
                $tasks[] = $this->meili->addDocuments($live, $out);
                $this->report['indexed'] += count($out);
            }
            if ($toDelete !== []) {
                $tasks[] = $this->meili->deleteDocuments($live, array_keys($toDelete));
                $this->report['deleted'] = ($this->report['deleted'] ?? 0) + count($toDelete);
            }
        }
        $this->waitTasks($tasks);
        RulesRepository::bumpVersion();
    }

    private static function applyParentChanges(array &$doc, array $f): void
    {
        $raw = ['price' => 'raw_price', 'final_price' => 'raw_final_price', 'in_stock' => 'raw_in_stock', 'salable_qty' => 'raw_salable_qty'];
        foreach ($f as $k => $v) {
            if (isset($raw[$k])) {
                $doc[$raw[$k]] = $v;
            } elseif ($k === 'created_at') {
                $doc['created_ts'] = $v;
            } elseif ($k === 'child_skus') {
                $doc['child_skus'] = \DeepFind\Import\ProductBuilder::childSkus($v);
            } elseif (in_array($k, ['name', 'brand', 'url', 'image', 'image_hover', 'short_description', 'description', 'ean', 'margin_rate', 'sales_30d', 'rating', 'reviews_count', 'search_keywords', 'manual_boost'], true)) {
                $doc[$k] = $v;
            }
        }
    }

    // ================================================================== Articles de blog

    private function fullPosts(array $source, array $mapping, string $file, int $runId): void
    {
        $lang = $source['lang'];
        $live = Config::postIndex($lang);
        $tmp = $live . '_tmp';
        $mapper = new Mapper($mapping, 'posts');
        $synonyms = RulesRepository::meiliSynonyms($lang);
        $this->prepareTmpIndex($tmp, IndexSettings::posts($lang, $synonyms));
        $tasks = [];
        $batch = [];
        foreach (XmlItemReader::items($file, [$mapper->itemElement()]) as [, $el]) {
            $this->report['read']++;
            $this->progress('read');
            $f = $mapper->mapPost($el);
            if (isset($f['enabled']) && (int) $f['enabled'] === 0) {
                $this->report['skipped']++;
                continue;
            }
            $id = trim((string) ($f['id'] ?? ''));
            if (($f['title'] ?? '') === '' || ($f['url'] ?? '') === '') {
                $this->reject('titre ou URL manquant', $id !== '' ? $id : (string) ($f['url'] ?? ''));
                continue;
            }
            if ($id === '') {
                // flux sans identifiant (ex. sitemap du blog) : identifiant stable calculé à partir de l'URL
                $id = self::postIdFromUrl((string) $f['url']);
            }
            $batch[] = [
                'id' => 'b' . preg_replace('/[^a-zA-Z0-9_\-]/', '_', $id),
                'title' => $f['title'],
                'url' => $f['url'],
                'image' => $f['image'] ?? '',
                'excerpt' => Text::truncate((string) ($f['excerpt'] ?? ''), 400),
                'content' => Text::truncate((string) ($f['content'] ?? ''), 8000),
                'author' => $f['author'] ?? '',
                'published_ts' => (int) ($f['published_at'] ?? 0),
                'updated_ts' => (int) ($f['updated_at'] ?? 0),
                'categories' => $f['categories'] ?? [],
                'tags' => $f['tags'] ?? [],
                'related_skus' => array_map(static fn ($s) => mb_strtoupper($s, 'UTF-8'), $f['related_skus'] ?? []),
                'manual_boost' => (int) ($f['manual_boost'] ?? 0),
            ];
            $this->report['indexed']++;
            if (count($batch) >= self::BATCH) {
                $tasks[] = $this->meili->addDocuments($tmp, $batch);
                $batch = [];
            }
        }
        if ($batch !== []) {
            $tasks[] = $this->meili->addDocuments($tmp, $batch);
        }
        $this->waitTasks($tasks);
        $this->swapIfSafe($live, $tmp, IndexSettings::posts($lang, $synonyms));
        RulesRepository::bumpVersion();
    }

    /** Identifiant d'un article sans identifiant dans le flux : empreinte de son adresse (sans domaine, ni paramètres, ni « / » final). */
    public static function postIdFromUrl(string $url): string
    {
        $path = (string) (parse_url($url, PHP_URL_PATH) ?? $url);
        return 'u' . substr(sha1(mb_strtolower(rtrim($path, '/'), 'UTF-8')), 0, 20);
    }

    // ================================================================== Outils communs

    /**
     * Recalcule le score métier de tous les produits déjà indexés (poids, boosts de l'extranet, clics),
     * sans retélécharger ni relire le flux. Lancé chaque nuit et depuis l'extranet.
     */
    public function refreshScores(string $lang): void
    {
        $live = Config::productIndex($lang);
        if ($this->meili->getIndex($live) === null) {
            throw new \RuntimeException('Index ' . $live . ' absent : lancez d\'abord un import complet.');
        }
        $total = (int) ($this->meili->stats($live)['numberOfDocuments'] ?? 0);
        $this->progress('score', ['items_total' => $total], true);
        $builder = ProductBuilder::forLang($lang);
        $tasks = [];
        for ($offset = 0; $offset < $total + 1000; $offset += 1000) {
            $docs = $this->meili->fetchDocuments($live, '', 1000, $offset);
            if ($docs === []) {
                break;
            }
            $out = [];
            foreach ($docs as $doc) {
                $this->report['read']++;
                $before = $doc['biz_score'] ?? null;
                $doc = $builder->computeDerived($builder->applySignals($doc));
                if ($before === null || abs((float) $before - (float) $doc['biz_score']) > 0.0005) {
                    $out[] = $doc;
                }
            }
            $this->progress('score');
            if ($out !== []) {
                $tasks[] = $this->meili->addDocuments($live, $out);
                $this->report['indexed'] += count($out);
            }
        }
        $this->waitTasks($tasks);
        RulesRepository::bumpVersion();
    }

    /** @param list<int> $tasks */
    private function waitTasks(array $tasks): void
    {
        $this->progress('index', ['tasks_done' => 0, 'tasks_total' => count($tasks)], true);
        foreach ($tasks as $i => $uid) {
            $this->meili->waitTask($uid, 1800);
            $this->progress('index', ['tasks_done' => $i + 1]);
        }
    }

    /**
     * Met à jour l'avancement dans import_runs (au plus une fois par seconde, sauf changement d'étape).
     * Étapes : download, count, read, group, index, swap, done.
     */
    private function progress(string $phase, array $values = [], bool $force = false): void
    {
        $changed = $phase !== $this->prog['phase'];
        $this->prog = array_merge($this->prog, $values, ['phase' => $phase]);
        $total = (int) $this->prog['items_total'];
        if (($phase === 'read' || $phase === 'score') && $total > 0) {
            $pct = (int) floor(10 * $this->report['read'] / $total);
            if ($pct > $this->progLogged) {
                $this->progLogged = $pct;
                if ($pct > 0) {
                    $this->log(sprintf('… lecture %d %% (%d / %d)', $pct * 10, $this->report['read'], $total));
                }
            }
        }
        $now = microtime(true);
        if (!$force && !$changed && $now - $this->progAt < 1.0) {
            return;
        }
        $this->progAt = $now;
        if ($this->runId === 0) {
            return;
        }
        Db::update('import_runs', [
            'phase' => $phase,
            'items_total' => $total,
            'items_read' => $this->report['read'],
            'items_indexed' => $this->report['indexed'],
            'items_rejected' => $this->report['rejected'],
            'bytes_done' => (int) $this->prog['bytes_done'],
            'bytes_total' => (int) $this->prog['bytes_total'],
            'tasks_done' => (int) $this->prog['tasks_done'],
            'tasks_total' => (int) $this->prog['tasks_total'],
            'progress_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [$this->runId]);
    }

    private function prepareTmpIndex(string $tmp, array $settings): void
    {
        if ($this->meili->getIndex($tmp) !== null) {
            $this->meili->waitTask((int) $this->meili->deleteIndex($tmp));
        }
        $this->meili->waitTask($this->meili->createIndex($tmp));
        $this->meili->waitTask($this->meili->updateSettings($tmp, $settings));
    }

    /** Contrôle anti-catastrophe puis bascule atomique de l'index temporaire vers l'index en ligne. */
    /**
     * Contrôle de baisse puis bascule. $sellable / $previousSellable : produits vendables (présents dans le flux) après / avant ;
     * les produits gardés comme non vendables ne comptent pas (sinon un flux vide passerait le contrôle).
     */
    private function swapIfSafe(string $live, string $tmp, array $liveSettings, ?int $sellable = null, ?int $previousSellable = null): void
    {
        $this->progress('swap', [], true);
        $this->report['index_documents'] = (int) ($this->meili->stats($tmp)['numberOfDocuments'] ?? 0);
        $newCount = $sellable ?? $this->report['index_documents'];
        $liveIndex = $this->meili->getIndex($live);
        $oldCount = $previousSellable ?? ($liveIndex !== null ? (int) ($this->meili->stats($live)['numberOfDocuments'] ?? 0) : 0);
        $this->report['previous_documents'] = $oldCount;
        $this->report['sellable_documents'] = $newCount;
        $maxDrop = max(0, Settings::int('max_drop_percent'));
        if ($newCount === 0) {
            $this->meili->deleteIndex($tmp);
            throw new AbortImport('Aucun document valide dans le flux : index en ligne conservé.');
        }
        if ($oldCount > 0 && $newCount < $oldCount * (1 - $maxDrop / 100)) {
            $this->meili->deleteIndex($tmp);
            throw new AbortImport(sprintf(
                'Import bloqué : %d documents contre %d en ligne (baisse > %d %%). Vérifiez le flux ou augmentez le seuil.',
                $newCount,
                $oldCount,
                $maxDrop
            ));
        }
        if ($liveIndex === null) {
            $this->meili->waitTask($this->meili->createIndex($live));
        }
        $this->meili->waitTask($this->meili->swap($live, $tmp));
        $this->meili->deleteIndex($tmp);
        // Les réglages voyagent avec l'index ; on les réapplique pour être sûr (synonymes modifiés pendant l'import).
        $this->meili->updateSettings($live, ['synonyms' => $liveSettings['synonyms']]);
        $kept = $this->report['index_documents'] - $newCount;
        $this->log(sprintf('Bascule effectuée : %d produits vendables en ligne (avant : %d)', $newCount, $oldCount)
            . ($kept > 0 ? sprintf(', %d gardé(s) non vendable(s) (désactivés auto).', $kept) : '.'));
    }

    /** Nombre de jours pendant lesquels un produit absent du flux reste dans l'index (désactivé auto) avant d'être retiré. */
    public const RETAIN_DAYS = 90;

    /**
     * Index en ligne : identifiants vendables (« on ») et désactivés auto (« off » => absent depuis, timestamp).
     * null si l'index n'existe pas encore (premier import).
     * @return ?array{on: array<string,true>, off: array<string,int>}
     */
    private function liveAvailability(string $live): ?array
    {
        if ($this->meili->getIndex($live) === null) {
            return null;
        }
        $on = [];
        $off = [];
        for ($offset = 0; ; $offset += 5000) {
            $docs = $this->meili->fetchDocuments($live, '', 5000, $offset, ['id', 'available', 'absent_since']);
            foreach ($docs as $d) {
                if ((int) ($d['available'] ?? 1) === 0) {
                    $off[(string) $d['id']] = (int) ($d['absent_since'] ?? time());
                } else {
                    $on[(string) $d['id']] = true;
                }
            }
            if (count($docs) < 5000) {
                break;
            }
        }
        return ['on' => $on, 'off' => $off];
    }

    /**
     * Copie dans l'index temporaire les produits absents du flux, marqués non vendables (available = 0), et calcule
     * le comparatif avec l'import précédent : désactivés auto (vendables avant, absents maintenant) et ajoutés / réactivés.
     * @param array<string,true> $seen identifiants présents dans ce flux
     * @return list<int> tâches Meilisearch
     */
    private function retainAbsent(string $live, string $tmp, ?array $previous, array $seen): array
    {
        if ($previous === null) {
            $this->report['added'] = count($seen);
            $this->report['auto_disabled'] = 0;
            $this->report['reactivated'] = 0;
            return [];
        }
        $now = time();
        $limit = $now - self::RETAIN_DAYS * 86400;
        $absent = [];
        foreach ($previous['on'] as $id => $_) {
            if (!isset($seen[$id])) {
                $absent[$id] = $now; // devient non vendable à cet import
            }
        }
        $reactivated = 0;
        foreach ($previous['off'] as $id => $since) {
            if (isset($seen[$id])) {
                $reactivated++;
            } elseif ($since >= $limit) {
                $absent[$id] = $since; // toujours absent : garde sa date
            }
        }
        $this->report['auto_disabled'] = count(array_diff_key($previous['on'], $seen));
        $this->report['reactivated'] = $reactivated;
        $this->report['added'] = count(array_diff_key($seen, $previous['on'], $previous['off'])); // nouveaux SKU
        $this->report['retained_unavailable'] = count($absent);
        $tasks = [];
        foreach (array_chunk(array_keys($absent), 500) as $chunk) {
            $docs = $this->meili->fetchDocuments($live, self::inFilter('id', $chunk), count($chunk));
            foreach ($docs as &$d) {
                $d['available'] = 0;
                $d['absent_since'] = $absent[(string) $d['id']] ?? $now;
            }
            unset($d);
            if ($docs !== []) {
                $tasks[] = $this->meili->addDocuments($tmp, $docs);
            }
        }
        if ($absent !== []) {
            $this->log(sprintf('%d produit(s) absent(s) du flux gardé(s) comme non vendables (désactivés auto)', count($absent)));
        }
        return $tasks;
    }

    private function reject(string $reason, string $sku): void
    {
        $this->report['rejected']++;
        $this->report['rejects'][$reason] = ($this->report['rejects'][$reason] ?? 0) + 1;
        if (count($this->report['reject_samples']) < 100) {
            $this->report['reject_samples'][] = ['sku' => $sku, 'reason' => $reason];
        }
    }

    private function log(string $msg): void
    {
        ($this->logger)('[' . date('H:i:s') . '] ' . $msg);
    }

    public static function inFilter(string $field, array $values): string
    {
        return $field . ' IN [' . implode(',', array_map(static fn ($v) => '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], (string) $v) . '"', $values)) . ']';
    }
}
