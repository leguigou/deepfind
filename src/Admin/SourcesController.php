<?php

declare(strict_types=1);

namespace DeepFind\Admin;

use DeepFind\Db;
use DeepFind\Import\ImportArchive;
use DeepFind\Import\FeedFetcher;
use DeepFind\Import\Importer;
use DeepFind\Import\Mapper;
use DeepFind\Import\ProductBuilder;
use DeepFind\Import\XmlItemReader;
use DeepFind\Text;

final class SourcesController
{
    public function index(): void
    {
        $sources = Db::all(
            'SELECT s.*, (SELECT CONCAT(r.status, "|", COALESCE(r.finished_at, r.created_at), "|", r.items_indexed)
                          FROM import_runs r WHERE r.source_id = s.id ORDER BY r.id DESC LIMIT 1) AS last_run
             FROM sources s WHERE s.project_id = ? ORDER BY s.kind, s.lang, s.code',
            [\DeepFind\Project::id()]
        );
        View::render('sources', ['active' => 'sources', 'sources' => $sources], 'Flux & mapping');
    }

    public function edit(): void
    {
        $id = (int) ($_GET['id'] ?? 0);
        $source = $id > 0 ? Db::one('SELECT * FROM sources WHERE id = ? AND project_id = ?', [$id, \DeepFind\Project::id()]) : null;
        if ($source === null) {
            $kind = ($_GET['kind'] ?? 'products') === 'posts' ? 'posts' : 'products';
            $source = [
                'id' => 0, 'code' => '', 'kind' => $kind, 'lang' => Auth::lang(), 'url' => '', 'delta_url' => '',
                'auth_header' => '', 'auth_user' => '', 'auth_password' => null, 'active' => 1, 'cron_full' => '15 3 * * *', 'cron_delta' => null,
                'mapping' => json_encode($kind === 'posts' ? Mapper::defaultPosts() : Mapper::defaultProducts(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ];
        } else {
            $decoded = json_decode((string) $source['mapping'], true);
            if (is_array($decoded)) {
                $source['mapping'] = json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        }
        // le mot de passe (chiffré) n'est jamais renvoyé au navigateur : on indique seulement s'il existe
        $hasPassword = (string) ($source['auth_password'] ?? '') !== '';
        $passwordReadable = !$hasPassword || \DeepFind\Security\Secrets::decrypt($source['auth_password']) !== null;
        unset($source['auth_password']);
        // bandeau d'état : dernier import et prochains imports planifiés
        $lastRun = $id > 0 ? Db::one('SELECT id, type, status, created_at, finished_at, items_indexed FROM import_runs WHERE source_id = ? ORDER BY id DESC LIMIT 1', [$id]) : null;
        $nextRun = null;
        foreach (['cron_full' => 'complet', 'cron_delta' => 'delta'] as $col => $label) {
            $expr = (string) ($source[$col] ?? '');
            if ($expr === '' || ($col === 'cron_delta' && trim((string) ($source['delta_url'] ?? '')) === '')) {
                continue;
            }
            $n = \DeepFind\Import\Cron::nextRuns($expr, 1)[0] ?? null;
            if ($n !== null && ($nextRun === null || $n < $nextRun[0])) {
                $nextRun = [$n, $label];
            }
        }
        View::render('source_edit', [
            'lastRun' => $lastRun,
            'nextRun' => $nextRun,
            'active' => 'sources',
            'source' => $source,
            'hasPassword' => $hasPassword,
            'passwordReadable' => $passwordReadable,
            'fields' => $source['kind'] === 'posts' ? Mapper::POST_FIELDS : Mapper::PRODUCT_FIELDS,
            'variantFields' => Mapper::VARIANT_FIELDS,
        ], $id ? 'Modifier la source' : 'Nouvelle source');
    }

    public function save(): void
    {
        $id = (int) ($_POST['id'] ?? 0);
        $code = preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) ($_POST['code'] ?? ''))) ?? '';
        $mapping = json_decode((string) ($_POST['mapping'] ?? ''), true);
        $kind = ($_POST['kind'] ?? 'products') === 'posts' ? 'posts' : 'products';
        $lang = in_array($_POST['lang'] ?? '', Auth::langs(), true) ? $_POST['lang'] : Auth::lang();
        $errors = [];
        if ($code === '') {
            $errors[] = 'Code obligatoire (lettres minuscules, chiffres, - et _).';
        }
        if (!is_array($mapping)) {
            $errors[] = 'Le mapping n\'est pas un JSON valide : ' . json_last_error_msg();
        }
        if (trim((string) ($_POST['url'] ?? '')) === '') {
            $errors[] = 'URL (ou chemin) du flux obligatoire.';
        }
        $cron = [];
        foreach (['cron_full' => 'complet', 'cron_delta' => 'delta'] as $col => $label) {
            $expr = trim((string) preg_replace('/\s+/', ' ', (string) ($_POST[$col] ?? '')));
            if ($expr !== '' && !\DeepFind\Import\Cron::isValid($expr)) {
                $errors[] = 'Planification de l\'import ' . $label . ' invalide : « ' . $expr . ' » (format cron : minute heure jour mois jour-semaine).';
            }
            $cron[$col] = $expr !== '' ? $expr : null;
        }
        if ($kind === 'posts') {
            $cron['cron_delta'] = null;
        }
        if ($errors !== []) {
            foreach ($errors as $err) {
                Auth::flash('error', $err);
            }
            App::back('/admin/sources/edit', $id ? ['id' => $id] : ['kind' => $kind]);
            return;
        }
        $data = [
            'code' => $code,
            'kind' => $kind,
            'lang' => $lang,
            'url' => trim((string) $_POST['url']),
            'delta_url' => trim((string) ($_POST['delta_url'] ?? '')) ?: null,
            'auth_header' => trim((string) ($_POST['auth_header'] ?? '')) ?: null,
            'auth_user' => mb_substr(trim((string) ($_POST['auth_user'] ?? '')), 0, 190, 'UTF-8') ?: null,
            'mapping' => Text::json($mapping),
            'active' => isset($_POST['active']) ? 1 : 0,
            'updated_at' => date('Y-m-d H:i:s'),
        ] + $cron;
        // mot de passe : chiffré s'il est saisi ; champ vide = mot de passe enregistré conservé ; « Supprimer » ou plus d'utilisateur = effacé
        $newPassword = (string) ($_POST['auth_password'] ?? '');
        if ($newPassword !== '') {
            $data['auth_password'] = \DeepFind\Security\Secrets::encrypt($newPassword);
        } elseif (isset($_POST['auth_password_clear']) || $data['auth_user'] === null) {
            $data['auth_password'] = null;
        }
        $before = $id > 0 ? Db::one('SELECT code, url, delta_url, auth_header, auth_user FROM sources WHERE id = ? AND project_id = ?', [$id, \DeepFind\Project::id()]) : null;
        try {
            if ($id > 0) {
                Db::update('sources', $data, 'id = ? AND project_id = ?', [$id, \DeepFind\Project::id()]);
            } else {
                $id = Db::insert('sources', $data + ['project_id' => \DeepFind\Project::id(), 'created_at' => date('Y-m-d H:i:s')]);
            }
        } catch (\PDOException $e) {
            Auth::flash('error', str_contains($e->getMessage(), 'Duplicate') ? 'Ce code de source existe déjà.' : $e->getMessage());
            App::back('/admin/sources/edit', $id ? ['id' => $id] : ['kind' => $kind]);
            return;
        }
        Auth::flash('ok', 'Source enregistrée.');
        if ($before !== null && (trim((string) $before['url']) !== $data['url'] || (string) ($before['delta_url'] ?? '') !== (string) ($data['delta_url'] ?? '')
            || (string) ($before['auth_header'] ?? '') !== (string) ($data['auth_header'] ?? '') || (string) ($before['auth_user'] ?? '') !== (string) ($data['auth_user'] ?? ''))) {
            // nouveau fichier : l'ancien téléchargement ne doit plus servir au mapping ni au test
            \DeepFind\Import\FeedFetcher::forget((string) $before['code']);
            if (trim((string) $before['url']) !== $data['url']) {
                Auth::flash('warn', 'Adresse du flux modifiée : ouvrez le mapping visuel pour vérifier que la structure du nouveau fichier correspond toujours (les écarts y sont signalés).');
            }
        }
        App::back(isset($_POST['to_mapping']) ? '/admin/sources/mapping' : '/admin/sources/edit', ['id' => $id]);
    }

    /**
     * Bouton « Tester la connexion » : adresses et accès tels que saisis dans le formulaire (sans enregistrer).
     * Mot de passe laissé vide : celui déjà enregistré pour cette source est utilisé.
     */
    public function check(): void
    {
        $id = (int) ($_POST['id'] ?? 0);
        $stored = $id > 0 ? Db::one('SELECT auth_password FROM sources WHERE id = ? AND project_id = ?', [$id, \DeepFind\Project::id()]) : null;
        $source = [
            'auth_header' => (string) ($_POST['auth_header'] ?? ''),
            'auth_user' => trim((string) ($_POST['auth_user'] ?? '')),
        ];
        $typed = (string) ($_POST['auth_password'] ?? '');
        if ($typed !== '' || isset($_POST['auth_password_clear'])) {
            $source['auth_password_plain'] = $typed;
        } else {
            $source['auth_password'] = $stored['auth_password'] ?? null;
        }
        $out = [];
        foreach (['url' => 'Flux complet', 'delta_url' => 'Flux delta'] as $field => $label) {
            $url = trim((string) ($_POST[$field] ?? ''));
            if ($field === 'delta_url' && $url === '') {
                continue;
            }
            $out[] = ['label' => $label, 'url' => $url] + FeedFetcher::check($source, $url);
        }
        \DeepFind\Http\Response::json(['results' => $out]);
    }

    /** Activer / désactiver une source (bandeau de la fiche, liste des flux) : enregistré tout de suite, rien d'autre ne change. */
    public function active(): void
    {
        $id = (int) ($_POST['id'] ?? 0);
        $on = ($_POST['active'] ?? '') === '1' ? 1 : 0;
        $source = Db::one('SELECT code FROM sources WHERE id = ? AND project_id = ?', [$id, \DeepFind\Project::id()]);
        if ($source !== null) {
            Db::update('sources', ['active' => $on, 'updated_at' => date('Y-m-d H:i:s')], 'id = ? AND project_id = ?', [$id, \DeepFind\Project::id()]);
            Auth::flash($on ? 'ok' : 'warn', $on
                ? 'Source « ' . $source['code'] . ' » activée : les imports planifiés reprennent.'
                : 'Source « ' . $source['code'] . ' » désactivée : plus aucun import automatique (le lancement manuel reste possible).');
        }
        if (($_POST['return'] ?? '') === 'list') {
            App::back('/admin/sources');
            return;
        }
        App::back('/admin/sources/edit', ['id' => $id]);
    }

    public function delete(): void
    {
        $id = (int) ($_POST['id'] ?? 0);
        Db::exec('DELETE FROM sources WHERE id = ? AND project_id = ?', [$id, \DeepFind\Project::id()]);
        Auth::flash('ok', 'Source supprimée (l\'index Meilisearch existant est conservé).');
        App::back('/admin/sources');
    }

    public function import(): void
    {
        $id = (int) ($_POST['id'] ?? 0);
        $type = ($_POST['type'] ?? 'full') === 'delta' ? 'delta' : 'full';
        $source = Db::one('SELECT * FROM sources WHERE id = ? AND project_id = ?', [$id, \DeepFind\Project::id()]);
        if ($source === null) {
            App::back('/admin/sources');
            return;
        }
        $pending = Db::value("SELECT id FROM import_runs WHERE source_id = ? AND status IN ('queued','running') LIMIT 1", [$id]);
        if ($pending !== null) {
            Auth::flash('warn', 'Un import est déjà en attente ou en cours pour cette source (#' . $pending . ').');
        } else {
            $runId = Importer::queue($id, $type, 'manual');
            Auth::flash('ok', 'Import #' . $runId . ' mis en file d\'attente : suivez son avancement ci-dessous (la page se met à jour toute seule).');
            App::back('/admin/imports/view', ['id' => $runId]);
            return;
        }
        App::back('/admin/imports');
    }

    /** Test du mapping sur les premiers éléments du flux, sans rien indexer. */
    public function test(): void
    {
        $id = (int) ($_REQUEST['id'] ?? 0);
        $source = Db::one('SELECT * FROM sources WHERE id = ? AND project_id = ?', [$id, \DeepFind\Project::id()]);
        if ($source === null) {
            App::back('/admin/sources');
            return;
        }
        $type = ($_REQUEST['type'] ?? 'full') === 'delta' ? 'delta' : 'full';
        $mappingJson = isset($_POST['mapping']) ? (string) $_POST['mapping'] : (string) $source['mapping'];
        $mapping = json_decode($mappingJson, true);
        $error = null;
        $samples = [];
        $file = null;
        if (!is_array($mapping)) {
            $error = 'Mapping JSON invalide : ' . json_last_error_msg();
        } else {
            try {
                $file = FeedFetcher::cachedOrFetch($source, $type, isset($_REQUEST['refresh']));
                $mapper = new Mapper($mapping, $source['kind']);
                $builder = new ProductBuilder();
                $names = [$mapper->itemElement()];
                foreach (XmlItemReader::items($file, $names, max(1, min(20, (int) ($_REQUEST['n'] ?? 3)))) as [, $el]) {
                    $xml = (string) $el->asXML();
                    if ($source['kind'] === 'posts') {
                        $mapped = $mapper->mapPost($el);
                        $doc = null;
                    } else {
                        $mapped = $mapper->mapProduct($el, $type === 'delta');
                        $doc = $type === 'full' && $mapper->variantMode() === 'nested' ? $builder->build($mapped, $mapped['variants']) : null;
                        if (is_array($doc) && $mapper->excludes($doc)) {
                            $doc = ['_excluded' => true] + $doc;
                        }
                    }
                    $samples[] = ['xml' => Text::truncate($xml, 4000), 'mapped' => $mapped, 'doc' => $doc];
                }
                if ($samples === []) {
                    $error = 'Aucun élément <' . $mapper->itemElement() . '> trouvé dans le flux : vérifiez « item_element ».';
                }
            } catch (\Throwable $e) {
                $error = $e->getMessage();
            }
        }
        // nombre d'éléments du flux et date du téléchargement : un clic sur « Retélécharger » se voit
        $itemName = isset($mapper) ? $mapper->itemElement() : '';
        $itemCount = null;
        if ($file && $itemName !== '') {
            try {
                $itemCount = XmlItemReader::count($file, [$itemName]);
            } catch (\Throwable) {
                $itemCount = null;
            }
        }
        View::render('source_test', [
            'active' => 'sources', 'source' => $source, 'type' => $type, 'samples' => $samples, 'error' => $error,
            'file' => $file ? basename($file) . ' (' . round(filesize($file) / 1048576, 2) . ' Mo)' : null,
            'fetchedAt' => $file && is_file($file) ? (int) filemtime($file) : null, 'refreshed' => isset($_REQUEST['refresh']),
            'itemName' => $itemName, 'itemCount' => $itemCount,
            'flat' => is_array($mapping) && ($mapping['variant_mode'] ?? 'nested') === 'flat',
        ], 'Test du mapping');
    }

    public function imports(): void
    {
        $perPage = 50;
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $total = (int) Db::value('SELECT COUNT(*) FROM import_runs r JOIN sources s ON s.id = r.source_id WHERE s.project_id = ?', [\DeepFind\Project::id()]);
        $page = min($page, max(1, (int) ceil($total / $perPage)));
        $runs = Db::all('SELECT r.*, s.code, s.kind, s.lang FROM import_runs r JOIN sources s ON s.id = r.source_id WHERE s.project_id = ? ORDER BY r.id DESC LIMIT '
            . $perPage . ' OFFSET ' . (($page - 1) * $perPage), [\DeepFind\Project::id()]);
        View::render('imports', ['active' => 'imports', 'runs' => $runs, 'page' => $page, 'perPage' => $perPage, 'total' => $total], 'Historique des imports');
    }

    /** Avancement des imports en cours (JSON, interrogé toutes les 2 s par la page). */
    public function importStatus(): void
    {
        session_write_close();
        $ids = array_slice(array_filter(array_map('intval', explode(',', (string) ($_GET['ids'] ?? '')))), 0, 50);
        $out = [];
        if ($ids !== []) {
            $rows = Db::all('SELECT r.* FROM import_runs r JOIN sources s ON s.id = r.source_id WHERE s.project_id = ? AND r.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', [\DeepFind\Project::id(), ...$ids]);
            foreach ($rows as $r) {
                $out[] = \DeepFind\Import\Progress::of($r);
            }
        }
        header('Content-Type: application/json; charset=utf-8');
        echo Text::json(['runs' => $out]);
    }

    public function importView(): void
    {
        $run = Db::one('SELECT r.*, s.code, s.kind, s.lang FROM import_runs r JOIN sources s ON s.id = r.source_id WHERE r.id = ? AND s.project_id = ?', [(int) ($_GET['id'] ?? 0), \DeepFind\Project::id()]);
        if ($run === null) {
            App::back('/admin/imports');
            return;
        }
        $run['report_data'] = json_decode((string) $run['report'], true) ?: [];
        View::render('import_view', ['active' => 'imports', 'run' => $run], 'Import #' . $run['id']);
    }

    /** Import du projet courant (avec sa source), ou null. */
    private static function run(int $id): ?array
    {
        return Db::one('SELECT r.*, s.code, s.kind, s.lang FROM import_runs r JOIN sources s ON s.id = r.source_id WHERE r.id = ? AND s.project_id = ?', [$id, \DeepFind\Project::id()]);
    }

    /** Téléchargement d'un fichier gardé : flux reçu (XML décompressé) ou liste des produits (CSV « ; »). */
    public function importFile(): void
    {
        $run = self::run((int) ($_GET['id'] ?? 0));
        $what = (string) ($_GET['what'] ?? 'feed');
        $path = $run === null ? '' : ($what === 'list' ? ImportArchive::listPath((int) $run['id']) : ImportArchive::feedPath((int) $run['id']));
        if ($run === null || !is_file($path)) {
            Auth::flash('error', 'Fichier introuvable : il a peut-être été supprimé après la durée de conservation.');
            App::back('/admin/imports');
            return;
        }
        session_write_close();
        $name = preg_replace('/[^a-z0-9_\-]/i', '_', (string) $run['code']) . '-import-' . (int) $run['id'] . '-' . date('Ymd-Hi', strtotime((string) $run['created_at']));
        if ($what !== 'list') {
            header('Content-Type: application/xml; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $name . '.xml"');
            readgzfile($path);
            return;
        }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $name . '-produits.csv"');
        $out = fopen('php://output', 'wb');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['SKU', 'Nom', 'Marque', 'Prix', 'En stock', 'Statut', 'Motif', 'URL', 'Catégorie'], ';', '"', '');
        foreach (ImportArchive::rows((int) $run['id']) as $r) {
            fputcsv($out, [$r['sku'], $r['name'], $r['brand'], $r['price'] !== '' ? str_replace('.', ',', $r['price']) : '',
                $r['in_stock'] === '' ? '' : ($r['in_stock'] === '1' ? 'oui' : 'non'), ImportArchive::STATUS[$r['status']] ?? $r['status'], $r['reason'], $r['url'], $r['category']], ';', '"', '');
        }
        fclose($out);
    }

    /**
     * Trouver un produit dans les flux : référence (SKU parent ou enfant, EAN…) cherchée dans le dernier fichier complet et le dernier
     * delta gardés de chaque source de produits du projet ; extrait XML de l'élément, état dans l'index et dans les derniers imports.
     */
    public function importFind(): void
    {
        $q = \DeepFind\Import\FeedFinder::clean((string) ($_GET['q'] ?? ''));
        $results = [];
        $index = null;
        if ($q !== '') {
            session_write_close();
            @set_time_limit(180);
            $deadline = microtime(true) + 90; // au-delà : recherche interrompue, signalée
            $sources = Db::all("SELECT * FROM sources WHERE project_id = ? AND kind = 'products' ORDER BY active DESC, code", [\DeepFind\Project::id()]);
            foreach ($sources as $src) {
                $mapping = json_decode((string) $src['mapping'], true) ?: [];
                $files = [];
                foreach (\DeepFind\Import\FeedFinder::files($src) as $f) {
                    $files[] = $f + ['hit' => \DeepFind\Import\FeedFinder::search($f['path'], $mapping, 'products', $q, $deadline)];
                }
                $idx = \DeepFind\Import\FeedFinder::indexed((string) $src['lang'], $q);
                $index ??= $idx;
                $results[] = ['source' => $src, 'files' => $files, 'index' => $idx,
                    'history' => $idx !== null ? \DeepFind\Import\FeedFinder::history($src, $idx['sku']) : []];
            }
        }
        View::render('imports_find', ['active' => 'imports', 'q' => $q, 'raw' => (string) ($_GET['q'] ?? ''), 'results' => $results], 'Trouver un produit dans les flux');
    }

    /**
     * Historique des modifications d'un produit dans les fichiers gardés d'un flux (prix, dispo, désactivation… balise par balise),
     * page ou export CSV « ; ».
     */
    public function importChanges(): void
    {
        $q = \DeepFind\Import\FeedFinder::clean((string) ($_GET['q'] ?? ''));
        $sources = Db::all("SELECT * FROM sources WHERE project_id = ? AND kind = 'products' ORDER BY active DESC, code", [\DeepFind\Project::id()]);
        $source = null;
        foreach ($sources as $s) {
            if ((int) $s['id'] === (int) ($_GET['source'] ?? 0)) {
                $source = $s;
            }
        }
        $source ??= $sources[0] ?? null;
        $depth = (int) ($_GET['depth'] ?? 0);
        $depth = in_array($depth, \DeepFind\Import\FeedHistory::DEPTHS, true) ? $depth : \DeepFind\Import\FeedHistory::DEPTHS[0];
        $hist = null;
        if ($q !== '' && $source !== null) {
            session_write_close();
            @set_time_limit(180);
            $hist = \DeepFind\Import\FeedHistory::build($source, $q, $depth, microtime(true) + 90);
        }
        if ($hist !== null && isset($_GET['csv'])) {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="historique-' . preg_replace('/[^A-Za-z0-9_-]/', '_', $q) . '.csv"');
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF");
            $cell = static fn (?string $v): string => $v === null ? '' : (preg_match('/^[=+@\t\r]|^-[^0-9]/', $v) ? "'" . $v : $v); // pas de formule dans le tableur
            fputcsv($out, ['Date', 'Import', 'Type', 'Événement', 'Champ du flux', 'Champ DeepFind', 'Avant', 'Après'], ';', '"', '');
            $kinds = ['initial' => 'premier fichier lu', 'changed' => 'modifié', 'absent' => 'absent du flux complet', 'back' => 'de retour dans le flux', 'deleted' => 'suppression demandée par le delta',
                'child_out' => 'retiré de la liste des SKU enfants', 'child_in' => 'ajouté à la liste des SKU enfants'];
            foreach ($hist['events'] as $ev) {
                $base = [date('d/m/Y H:i', (int) strtotime($ev['date'])), '#' . $ev['run'], $ev['type'] === 'full' ? 'complet' : 'delta', $kinds[$ev['kind']] ?? $ev['kind']];
                if ($ev['changes'] === []) {
                    fputcsv($out, array_merge($base, ['', '', '', '']), ';', '"', '');
                }
                foreach ($ev['changes'] as [$p, $before, $after]) {
                    fputcsv($out, array_merge($base, [$cell($p), $hist['labels'][\DeepFind\Import\FeedHistory::plainPath($p)] ?? '', $cell($before), $cell($after)]), ';', '"', '');
                }
            }
            fclose($out);
            return;
        }
        View::render('imports_changes', ['active' => 'imports', 'q' => $q, 'raw' => (string) ($_GET['q'] ?? ''), 'sources' => $sources, 'source' => $source,
            'depth' => $depth, 'hist' => $hist], 'Historique des modifications d\'un produit');
    }

    /** Comparaison de deux imports gardés (produits disparus, rejetés, hors stock…), page ou export CSV « ; ». */
    public function importCompare(): void
    {
        $kept = [];
        foreach (Db::all("SELECT r.id, r.type, r.status, r.created_at, r.started_at, r.items_read, r.items_indexed, r.items_rejected, s.code FROM import_runs r JOIN sources s ON s.id = r.source_id
                          WHERE s.project_id = ? AND s.kind = 'products' AND r.type IN ('full','delta') AND r.status <> 'failed' ORDER BY r.id DESC LIMIT 500", [\DeepFind\Project::id()]) as $r) {
            if (is_file(ImportArchive::listPath((int) $r['id']))) {
                $kept[(int) $r['id']] = $r;
            }
        }
        $b = (int) ($_GET['b'] ?? 0);
        $a = (int) ($_GET['a'] ?? 0);
        $fulls = array_values(array_filter($kept, static fn ($r) => $r['type'] === 'full'));
        if (!isset($kept[$b])) {
            $b = (int) ($fulls[0]['id'] ?? 0);
        }
        if (!isset($kept[$a])) {
            // par défaut : l'import complet précédent de la même source
            foreach ($fulls as $r) {
                if ($r['id'] < $b && $r['code'] === ($kept[$b]['code'] ?? '')) {
                    $a = (int) $r['id'];
                    break;
                }
            }
        }
        if ($a > $b) {
            [$a, $b] = [$b, $a]; // toujours du plus ancien au plus récent
        }
        $same = $a !== 0 && $a === $b;
        $identical = !$same && isset($kept[$a], $kept[$b]) && ImportArchive::hash($a) !== null && ImportArchive::hash($a) === ImportArchive::hash($b);
        $diff = isset($kept[$a], $kept[$b]) && !$same && !$identical ? ImportArchive::compare($a, $b) : null;
        $info = [];
        foreach ([$a, $b] as $id) {
            if (isset($kept[$id])) {
                $info[$id] = $kept[$id] + ImportArchive::counts($id) + ['files' => ImportArchive::files($id)];
            }
        }
        $group = (string) ($_GET['group'] ?? '');
        if ($diff !== null && isset($_GET['csv'])) {
            session_write_close();
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="comparaison-import-' . $a . '-' . $b . ($group !== '' ? '-' . preg_replace('/[^a-z_]/', '', $group) : '') . '.csv"');
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Changement', 'SKU', 'Nom', 'Marque', 'Import #' . $a, 'Import #' . $b, 'URL', 'Catégorie'], ';', '"', '');
            foreach ($diff as $g => $rows) {
                if ($group !== '' && $g !== $group) {
                    continue;
                }
                foreach ($rows as $r) {
                    fputcsv($out, [ImportArchive::GROUPS[$g][0], $r['sku'], $r['name'], $r['brand'], $r['before'], $r['after'], $r['url'], $r['category']], ';', '"', '');
                }
            }
            fclose($out);
            return;
        }
        View::render('import_compare', ['active' => 'imports', 'kept' => $kept, 'a' => $a, 'b' => $b, 'diff' => $diff, 'group' => $group,
            'same' => $same, 'identical' => $identical, 'info' => $info], 'Comparer deux imports');
    }
}
