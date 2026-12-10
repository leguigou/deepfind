<?php
/** Catalogues › Imports › Historique des modifications d'un produit dans les fichiers de flux gardés.
 *  @var string $q @var string $raw @var list<array> $sources @var ?array $source @var int $depth @var ?array $hist */
use DeepFind\Import\FeedHistory;

$fmt = static fn (string $d): string => date('d/m/Y H:i', (int) strtotime($d));
$kinds = [
    'initial' => ['badge-info', 'premier fichier lu'],
    'changed' => ['badge-warn', 'modifié'],
    'absent' => ['badge-ko', 'absent du flux complet'],
    'back' => ['badge-ok', 'de retour dans le flux'],
    'deleted' => ['badge-ko', 'suppression demandée par le delta'],
    'child_out' => ['badge-ko', 'retiré de la liste des SKU enfants'],
    'child_in' => ['badge-ok', 'ajouté à la liste des SKU enfants'],
];
// présence de la référence dans chaque fichier lu
$presenceTxt = [
    'in' => ['badge-ok', 'dans la liste'],
    'out' => ['badge-ko', 'pas dans la liste (parent présent)'],
    'absent' => ['badge-ko', 'produit absent du fichier'],
    'skip' => ['badge-info', 'non concerné par ce delta'],
    'deleted' => ['badge-ko', 'suppression demandée'],
    'unread' => ['badge-warn', 'fichier non lu (temps dépassé)'],
];
if (($hist['parent'] ?? '') === '') {
    $presenceTxt['in'][1] = 'présent dans le fichier';
}
$label = static function (string $p) use ($hist): string {
    $f = $hist['labels'][FeedHistory::plainPath($p)] ?? '';
    return '<code>' . e($p) . '</code>' . ($f !== '' && $f !== FeedHistory::plainPath($p) ? ' <span class="muted small">→ ' . e($f) . '</span>' : '');
};
// liste de références (« A,B,C ») modifiée : éléments retirés et ajoutés, plus lisibles que la liste entière
$listDiff = static function (?string $a, ?string $b): string {
    $split = static fn (?string $v): array => $v === null ? [] : array_values(array_filter(array_map('trim', preg_split('/[,;|]+/u', $v) ?: []), 'strlen'));
    $la = $split($a);
    $lb = $split($b);
    if (max(count($la), count($lb)) < 2) {
        return '';
    }
    $out = array_diff($la, $lb);
    $in = array_diff($lb, $la);
    return ($out ? '<div class="small ffh-list"><span class="diff-minus">retiré :</span> ' . e(implode(', ', $out)) . '</div>' : '')
        . ($in ? '<div class="small ffh-list"><span class="diff-plus">ajouté :</span> ' . e(implode(', ', $in)) . '</div>' : '');
};
$val = static fn (?string $v): string => $v === null ? '<span class="muted">(absent)</span>' : ($v === '' ? '<span class="muted">(vide)</span>' : e($v));
// champs modifiés le plus souvent (raccourcis du filtre)
$often = [];
foreach ($hist['events'] ?? [] as $ev) {
    foreach ($ev['changes'] as [$p]) {
        $often[$p] = ($often[$p] ?? 0) + 1;
    }
}
arsort($often);
$often = array_slice($often, 0, 12, true);
$nChanges = array_sum(array_map(static fn ($ev) => count($ev['changes']), $hist['events'] ?? []));
$params = ['q' => $q, 'source' => $source['id'] ?? 0, 'depth' => $depth];
?>
<p class="ic-back"><a href="<?= e(url('/admin/imports/find', $q !== '' ? ['q' => $q] : [])) ?>">← Trouver un produit dans les flux</a></p>
<p class="muted">Le produit est relu dans chaque fichier de flux gardé, puis comparé d'un import à l'autre, balise par balise : prix, tarifs, disponibilité,
  désactivation… tels qu'ils ont été reçus. Durée de conservation des fichiers : <a href="<?= e(url('/admin/settings')) ?>">Paramètres › Imports du catalogue</a>.</p>
<form class="ff-form" method="get" action="<?= e(url('/admin/imports/changes')) ?>" role="search">
  <label for="ffh-q" class="sr-only">Référence</label>
  <input id="ffh-q" type="search" name="q" value="<?= e($raw) ?>" placeholder="SKU, SKU enfant ou EAN" maxlength="100" required>
  <?php if (count($sources) > 1): ?>
    <label class="sr-only" for="ffh-src">Flux</label>
    <select id="ffh-src" name="source">
      <?php foreach ($sources as $s): ?><option value="<?= (int) $s['id'] ?>"<?= $source !== null && (int) $s['id'] === (int) $source['id'] ? ' selected' : '' ?>><?= e($s['code']) ?> · <?= e(strtoupper((string) $s['lang'])) ?></option><?php endforeach; ?>
    </select>
  <?php elseif ($source !== null): ?>
    <input type="hidden" name="source" value="<?= (int) $source['id'] ?>">
  <?php endif; ?>
  <label class="sr-only" for="ffh-depth">Imports lus</label>
  <select id="ffh-depth" name="depth">
    <?php foreach (FeedHistory::DEPTHS as $d): ?><option value="<?= $d ?>"<?= $d === $depth ? ' selected' : '' ?>><?= $d ?> derniers imports</option><?php endforeach; ?>
  </select>
  <button class="btn"><?= admin_icon('history') ?> Voir l'historique</button>
</form>

<?php if ($raw !== '' && $q === ''): ?>
  <p class="flash flash-error">Référence invalide (100 caractères au plus, sans « &lt; » ni « &gt; »).</p>
<?php elseif ($source === null): ?>
  <p class="muted">Aucun flux de produits dans ce projet.</p>
<?php elseif ($hist !== null): ?>
  <div class="card ff-summary">
    <?php if ($hist['runs'] === []): ?>
      <p>Aucun fichier gardé pour le flux <strong><?= e($source['code']) ?></strong> : pas encore d'import réussi, ou fichiers plus gardés.</p>
    <?php elseif ($hist['found'] === 0 && $hist['events'] === []): ?>
      <p><strong><?= e($q) ?></strong> est introuvable dans les <?= count($hist['runs']) - $hist['unread'] ?> fichier(s) lus du flux <strong><?= e($source['code']) ?></strong>
        (ni telle quelle, ni telle que le mapping la construit).</p>
    <?php else: ?>
      <p><strong><?= e($q) ?></strong> dans le flux <strong><?= e($source['code']) ?></strong> :
        <strong><?= $nChanges ?></strong> modification(s) de champ<?= count(array_filter($hist['events'], static fn ($ev) => in_array($ev['kind'], ['absent', 'back', 'deleted'], true))) ? ', avec des absences du flux' : '' ?>,
        sur <?= count($hist['runs']) - $hist['unread'] ?> import(s) lus<?php if ($hist['first'] && $hist['last']): ?> (du <?= e($fmt($hist['first']['date'])) ?> au <?= e($fmt($hist['last']['date'])) ?>)<?php endif; ?>.
        <?php if ($hist['quiet'] > 0): ?><span class="muted"><?= $hist['quiet'] ?> import(s) sans changement pour ce produit (ou delta qui ne le contenait pas).</span><?php endif; ?></p>
      <?php if (($hist['parent'] ?? '') !== ''): ?><p class="small ff-note"><strong><?= e($q) ?></strong> n'a pas de fiche à lui dans le flux : c'est un <strong>SKU enfant</strong> écrit dans la liste
        <code><?= e($hist['list']) ?></code> du produit parent <strong><?= e($hist['parent']) ?></strong>. L'historique suit donc le <strong>produit parent</strong> (prix, dispo… communs à ses déclinaisons)
        et indique à chaque import si <?= e($q) ?> est dans la liste (« Présence dans les fichiers » ci-dessous).</p><?php endif; ?>
      <?php if ($hist['variant'] !== ''): ?><p class="small ff-note">Référence d'une <strong>déclinaison</strong> : seule cette déclinaison est suivie, avec les champs du produit parent ; les autres déclinaisons sont ignorées.</p><?php endif; ?>
      <?php if ($hist['mapped']): ?><p class="small ff-note">La référence n'est pas écrite telle quelle dans le flux : le produit a été retrouvé grâce au mapping (préfixe, liste de SKU enfants…).</p><?php endif; ?>
    <?php endif; ?>
    <?php if ($hist['timeout']): ?>
      <p class="flash flash-warn"><?= (int) $hist['unread'] ?> fichier(s) plus ancien(s) non lus (temps de recherche dépassé). Relancez la page : les fichiers déjà lus sont mémorisés, la suite ira plus vite.</p>
    <?php endif; ?>
    <?php if ($hist['events'] !== []): ?>
      <p class="small"><a href="<?= e(url('/admin/imports/changes', $params + ['csv' => 1])) ?>"><?= admin_icon('download') ?><span>Exporter l'historique (CSV)</span></a></p>
    <?php endif; ?>
  </div>

  <?php if ($hist['events'] !== []): ?>
    <section class="card ffh">
      <h2>Modifications <span class="muted small">du plus récent au plus ancien</span></h2>
      <div class="ffh-tools">
        <label for="ffh-filter" class="small">Filtrer les champs</label>
        <input id="ffh-filter" type="search" data-ffh-filter placeholder="Ex. prix, dispo_produit, desactivation" maxlength="80">
        <?php if ($often !== []): ?>
          <div class="ffh-chips" role="group" aria-label="Champs les plus souvent modifiés">
            <?php foreach ($often as $p => $n): ?><button type="button" class="chip" data-ffh-chip="<?= e(mb_strtolower($p, 'UTF-8')) ?>"><?= e($p) ?> <span class="muted">× <?= $n ?></span></button><?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
      <div class="table-wrap">
        <table class="table ffh-table">
          <thead><tr><th>Champ du flux</th><th>Avant</th><th>Après</th></tr></thead>
          <?php foreach ($hist['events'] as $ev): [$cls, $txt] = $kinds[$ev['kind']] ?? ['badge-info', $ev['kind']]; ?>
            <tbody class="ffh-ev">
              <tr class="ffh-head"><th colspan="3" scope="rowgroup">
                <?= e($fmt($ev['date'])) ?> · <a href="<?= e(url('/admin/imports/view', ['id' => $ev['run']])) ?>">import #<?= (int) $ev['run'] ?></a>
                <span class="muted small"><?= $ev['type'] === 'full' ? 'complet' : 'delta' ?></span>
                <span class="badge <?= $cls ?>"><?= e($txt) ?></span>
                <?php if ($ev['changes'] !== []): ?><span class="muted small"><?= count($ev['changes']) ?> champ(s)</span><?php endif; ?>
                <?php if ($ev['kind'] === 'initial' && ($hist['parent'] ?? '') !== ''): ?><span class="badge <?= !empty($ev['in']) ? 'badge-ok' : 'badge-ko' ?>"><?= e($q) ?> <?= !empty($ev['in']) ? 'dans la liste' : 'pas dans la liste' ?></span><?php endif; ?>
                <?php if ($ev['kind'] === 'initial'): ?><span class="muted small">état de départ : <?= (int) ($ev['count'] ?? 0) ?> champ(s), voir « Valeurs actuelles » ci-dessous</span><?php endif; ?>
                <a class="small" href="<?= e(url('/admin/imports/file', ['id' => $ev['run']])) ?>"><?= admin_icon('download') ?><span>XML</span></a>
              </th></tr>
              <?php foreach ($ev['changes'] as [$p, $before, $after]): ?>
                <tr class="ffh-row" data-ffh-path="<?= e(mb_strtolower($p . ' ' . ($hist['labels'][FeedHistory::plainPath($p)] ?? ''), 'UTF-8')) ?>">
                  <td><?= $label($p) ?></td><td class="ffh-before"><?= $val($before) ?></td><td class="ffh-after"><?= $val($after) ?><?= $listDiff($before, $after) ?></td></tr>
              <?php endforeach; ?>
            </tbody>
          <?php endforeach; ?>
        </table>
      </div>
      <p class="muted small ffh-none" hidden>Aucune modification pour ce filtre.</p>
    </section>
  <?php endif; ?>

  <?php if (array_filter($hist['presence'] ?? [], static fn ($p) => $p['state'] !== 'unread') !== []): ?>
    <details class="card ff-history ffh-presence"<?= ($hist['parent'] ?? '') !== '' ? ' open' : '' ?>>
      <summary>Présence de <?= e($q) ?> dans les fichiers lus · <?= count(array_filter($hist['presence'], static fn ($p) => $p['state'] === 'in')) ?> sur <?= count($hist['presence']) ?></summary>
      <div class="ffh-strip" aria-hidden="true"><?php foreach (array_reverse($hist['presence']) as $p): ?><span class="ffh-dot ffh-<?= e($p['state']) ?>" title="<?= e($fmt($p['date']) . ' · #' . $p['run'] . ' · ' . ($presenceTxt[$p['state']][1] ?? '')) ?>"></span><?php endforeach; ?></div>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>Date</th><th>Import</th><th>Type</th><th>Présence de <?= e($q) ?></th></tr></thead>
          <tbody>
          <?php foreach ($hist['presence'] as $p): [$pc, $pt] = $presenceTxt[$p['state']] ?? ['badge-info', $p['state']]; ?>
            <tr><td><?= e($fmt($p['date'])) ?></td><td><a href="<?= e(url('/admin/imports/view', ['id' => $p['run']])) ?>">#<?= (int) $p['run'] ?></a></td>
              <td><?= $p['type'] === 'full' ? 'complet' : 'delta' ?></td><td><span class="badge <?= $pc ?>"><?= e($pt) ?></span></td></tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </details>
  <?php endif; ?>

  <?php if ($hist['current'] !== []): ?>
    <details class="card ff-history ffh-current">
      <summary>Valeurs actuelles (dernier fichier où le produit apparaît) · <?= count($hist['current']) ?> champ(s)</summary>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>Champ du flux</th><th>Valeur</th><th>Modifiée le</th></tr></thead>
          <tbody>
          <?php foreach ($hist['current'] as $p => $c): ?>
            <tr class="ffh-row" data-ffh-path="<?= e(mb_strtolower($p . ' ' . ($hist['labels'][FeedHistory::plainPath($p)] ?? ''), 'UTF-8')) ?>"><td><?= $label($p) ?></td><td><?= $val($c['value']) ?></td>
              <td class="small"><?= $c['initial'] ? '<span class="muted">pas de changement depuis le ' . e($fmt($c['since'])) . '</span>' : e($fmt($c['since'])) . ' (#' . (int) $c['run'] . ')' ?></td></tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </details>
  <?php endif; ?>
<?php endif; ?>
