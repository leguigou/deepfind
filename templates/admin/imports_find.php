<?php
/** Catalogues › Imports › Trouver un produit dans les flux.
 *  @var string $q référence cherchée (nettoyée) @var string $raw saisie @var list<array{source:array, files:list<array>, index:?array, history:list<array>}> $results */
use DeepFind\Import\ImportArchive;

$found = 0;
foreach ($results as $res) {
    foreach ($res['files'] as $f) {
        $found += $f['hit']['found'] ? 1 : 0;
    }
}
$index = null;
foreach ($results as $res) {
    $index ??= $res['index'];
}
?>
<p class="ic-back"><a href="<?= e(url('/admin/imports')) ?>">← Historique des imports</a></p>
<p class="muted">Cherchez une référence (SKU du produit ou d'une déclinaison, EAN…) dans les fichiers reçus par les derniers imports de chaque flux de produits :
  vous voyez dans quel flux elle se trouve et l'extrait XML du produit, tel qu'il a été reçu.</p>
<form class="ff-form" method="get" action="<?= e(url('/admin/imports/find')) ?>" role="search">
  <label for="ff-q" class="sr-only">Référence</label>
  <input id="ff-q" type="search" name="q" value="<?= e($raw) ?>" placeholder="Ex. C4-PREDATOR-40-41" maxlength="100" required autofocus>
  <button class="btn"><?= admin_icon('file-search') ?> Chercher dans les flux</button>
</form>
<?php if ($raw !== '' && $q === ''): ?>
  <p class="flash flash-error">Référence invalide (100 caractères au plus, sans « &lt; » ni « &gt; »).</p>
<?php elseif ($q !== ''): ?>
  <div class="ff-summary card">
    <?php if ($index !== null): ?>
      <p><strong>Dans la recherche du site :</strong> « <?= e($index['name']) ?> »
        <?php if ($index['child']): ?>— <strong><?= e($q) ?></strong> est une <strong>déclinaison (SKU enfant)</strong> du produit <strong><?= e($index['sku']) ?></strong><?php else: ?>— produit <strong><?= e($index['sku']) ?></strong><?php endif; ?>.
        <?= $index['available'] ? '<span class="badge badge-ok">en ligne</span>' : '<span class="badge badge-ko">désactivé auto (absent du flux' . ($index['absent_since'] ? ' depuis le ' . e(date('d/m/Y', $index['absent_since'])) : '') . ')</span>' ?>
        <?= $index['in_stock'] ? '<span class="badge badge-ok">en stock</span>' : '<span class="badge badge-warn">hors stock</span>' ?>
        <a href="<?= e(url('/admin/preview', ['q' => $q])) ?>">Voir dans l'aperçu interne</a></p>
    <?php else: ?>
      <p><strong>Dans la recherche du site :</strong> aucun produit ne porte cette référence (ni en SKU, ni en déclinaison, ni en EAN).</p>
    <?php endif; ?>
    <p class="muted small"><?= $found ? 'Trouvée dans ' . $found . ' fichier(s) de flux.' : ($index !== null
        ? 'Introuvable dans les fichiers de flux gardés, ni telle quelle ni telle que le mapping la construit : le produit vient peut-être d\'un autre projet ou d\'une autre langue, ou la recherche a été interrompue (voir ci-dessous).'
        : 'Introuvable dans les fichiers de flux gardés.') ?>
      Valeur entière (majuscules et minuscules confondues) : seule dans une balise ou un attribut, dans une liste (« A,B,C »), ou telle que le mapping la construit (préfixe, remplacement…).</p>
  </div>

  <?php if ($results === []): ?>
    <p class="muted">Aucun flux de produits dans ce projet.</p>
  <?php endif; ?>
  <?php foreach ($results as $res): $src = $res['source']; ?>
    <section class="card ff-source">
      <h2><?= e($src['code']) ?> <span class="muted small">· <?= e(strtoupper((string) $src['lang'])) ?><?= $src['active'] ? '' : ' · flux désactivé' ?></span>
        <a class="small" href="<?= e(url('/admin/sources/edit', ['id' => $src['id']])) ?>">Flux &amp; mapping</a>
        <a class="btn btn-sm btn-light ff-changes" href="<?= e(url('/admin/imports/changes', ['q' => $q, 'source' => $src['id']])) ?>"><?= admin_icon('history') ?> Historique des modifications</a></h2>
      <?php if ($res['files'] === []): ?>
        <p class="muted">Aucun fichier disponible : pas encore d'import réussi, ou fichiers plus gardés (<a href="<?= e(url('/admin/settings')) ?>">Paramètres › Imports du catalogue</a>).</p>
      <?php endif; ?>
      <?php foreach ($res['files'] as $f): $h = $f['hit']; ?>
        <div class="ff-file">
          <div class="ff-file-head">
            <span class="ff-file-label"><?= e($f['label']) ?></span>
            <?php if ($h['found']): ?>
              <span class="badge badge-ok">trouvée</span>
              <span class="muted small"><?= (int) $h['position'] ?><sup><?= (int) $h['position'] === 1 ? 'er' : 'e' ?></sup> élément &lt;<?= e($h['element']) ?>&gt; du fichier<?= $h['element'] === 'deleted' || str_contains($h['element'], 'delet') ? ' (suppression demandée par le delta)' : '' ?></span>
            <?php elseif ($h['timeout']): ?>
              <span class="badge badge-warn">recherche interrompue</span><span class="muted small">fichier trop long à parcourir : réessayez, ou téléchargez le XML.</span>
            <?php else: ?>
              <span class="badge badge-info">absente</span>
            <?php endif; ?>
            <?php if ($f['run']): ?>
              <a class="small" href="<?= e(url('/admin/imports/view', ['id' => $f['run']['id']])) ?>">Import #<?= (int) $f['run']['id'] ?></a>
              <a class="small" href="<?= e(url('/admin/imports/file', ['id' => $f['run']['id']])) ?>"><?= admin_icon('download') ?><span>XML complet</span></a>
            <?php endif; ?>
          </div>
          <?php if ($h['found']): ?>
            <?php if ($h['matches'] !== []): ?><p class="small">Trouvée dans : <?= implode(', ', array_map(static fn ($p) => '<code>' . e($p) . '</code>', $h['matches'])) ?></p><?php endif; ?>
            <?php if (!empty($h['note'])): ?><p class="small ff-note"><?= e($h['note']) ?></p><?php endif; ?>
            <?php if ($h['truncated']): ?><p class="muted small">Élément très long : extrait de <?= \DeepFind\Import\FeedFinder::MAX_FRAGMENT_LINES ?> lignes autour de la référence.</p><?php endif; ?>
            <pre class="ff-xml" tabindex="0"><?php
              $no = (int) ($h['first_line'] ?? 1);
              foreach (explode("\n", $h['xml']) as $line) {
                  $hit = in_array($no, $h['lines'], true);
                  echo '<span class="ff-line' . ($hit ? ' ff-hit' : '') . '"><span class="ff-no">' . $no . '</span>' . e($line) . '</span>';
                  $no++;
              }
            ?></pre>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
      <?php if ($res['history'] !== []): ?>
        <details class="ff-history">
          <summary>Produit <?= e($res['index']['sku']) ?> dans les derniers imports de ce flux</summary>
          <table class="table">
            <thead><tr><th>Import</th><th>Type</th><th>Date</th><th>État</th><th class="num">Prix</th><th>Stock</th><th>Motif</th></tr></thead>
            <tbody>
            <?php foreach ($res['history'] as $hr): $row = $hr['row']; ?>
              <tr><td><a href="<?= e(url('/admin/imports/view', ['id' => $hr['run']])) ?>">#<?= (int) $hr['run'] ?></a></td>
                <td><?= $hr['type'] === 'full' ? 'complet' : 'delta' ?></td><td><?= e(date('d/m/Y H:i', (int) strtotime($hr['date']))) ?></td>
                <?php if ($row === null): ?>
                  <td colspan="4" class="muted"><?= $hr['type'] === 'full' ? 'absent du fichier' : 'non concerné par ce delta' ?></td>
                <?php else: ?>
                  <td><?= e(ImportArchive::STATUS[$row['status']] ?? $row['status']) ?></td>
                  <td class="num"><?= $row['price'] !== '' ? e(number_format((float) $row['price'], 2, ',', ' ')) . ' €' : '—' ?></td>
                  <td><?= $row['in_stock'] === '' ? '—' : ($row['in_stock'] === '1' ? 'en stock' : 'hors stock') ?></td>
                  <td><?= e($row['reason']) ?></td>
                <?php endif; ?></tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </details>
      <?php endif; ?>
    </section>
  <?php endforeach; ?>
<?php endif; ?>
