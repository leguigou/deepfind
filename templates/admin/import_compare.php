<?php
/** @var array<int,array> $kept @var int $a @var int $b @var array|null $diff @var string $group */
use DeepFind\Import\ImportArchive;

$opt = static fn (array $r): string => '#' . $r['id'] . ' · ' . $r['code'] . ' · ' . ($r['type'] === 'full' ? 'complet' : 'delta') . ' · '
    . date('d/m H:i', strtotime((string) $r['created_at'])) . ($r['status'] !== 'success' ? ' (' . (['failed' => 'échec', 'aborted' => 'bloqué'][$r['status']] ?? $r['status']) . ')' : '');
$csv = static fn (string $g = ''): string => url('/admin/imports/compare', array_filter(['a' => $a, 'b' => $b, 'group' => $g, 'csv' => 1]));
?>
<p><a href="<?= e(url('/admin/imports')) ?>">← Historique des imports</a></p>
<p class="muted">Compare la liste des produits de deux imports gardés sur le serveur (<?= ImportArchive::days() ?> jour(s), réglable dans
  <a href="<?= e(url('/admin/settings')) ?>">Paramètres › Imports du catalogue</a>). Comparez de préférence deux imports complets de la même source.</p>

<?php if (count($kept) < 2): ?>
  <div class="card muted">Il faut au moins deux imports gardés pour comparer. Les fichiers sont gardés à partir de cette version, pour les imports suivants.</div>
<?php else: ?>
<form method="get" action="<?= e(url('/admin/imports/compare')) ?>" class="card form ic-pick">
  <label>Premier fichier (avant) <select name="a"><?php foreach ($kept as $r): ?><option value="<?= (int) $r['id'] ?>" <?= $r['id'] === $a ? 'selected' : '' ?>><?= e($opt($r)) ?></option><?php endforeach; ?></select></label>
  <span class="ic-arrow" aria-hidden="true">→</span>
  <label>Second fichier (après) <select name="b"><?php foreach ($kept as $r): ?><option value="<?= (int) $r['id'] ?>" <?= $r['id'] === $b ? 'selected' : '' ?>><?= e($opt($r)) ?></option><?php endforeach; ?></select></label>
  <button class="btn">Comparer</button>
</form>
<?php endif; ?>

<?php if ($diff !== null): ?>
  <?php if (($kept[$a]['code'] ?? '') !== ($kept[$b]['code'] ?? '') || $kept[$a]['type'] !== 'full' || $kept[$b]['type'] !== 'full'): ?>
    <div class="flash flash-warn">Attention : <?= ($kept[$a]['code'] ?? '') !== ($kept[$b]['code'] ?? '') ? 'les deux imports viennent de sources différentes' : 'un des deux imports est un delta (il ne contient que les produits modifiés)' ?> : la liste « Disparus du flux » n'a alors pas de sens.</div>
  <?php endif; ?>
  <div class="ic-head">
    <div class="ic-chips">
      <?php foreach (ImportArchive::GROUPS as $g => [$label]): $n = count($diff[$g]); ?>
        <a class="ic-chip ic-<?= e($g) ?><?= $group === $g ? ' on' : '' ?>" href="<?= e(url('/admin/imports/compare', array_filter(['a' => $a, 'b' => $b, 'group' => $group === $g ? '' : $g]))) ?>#ic-<?= e($g) ?>">
          <strong><?= fmt_n($n) ?></strong> <?= e($label) ?></a>
      <?php endforeach; ?>
    </div>
    <a class="btn" href="<?= e($csv($group)) ?>"><?= admin_icon('download') ?> Exporter <?= $group !== '' ? '« ' . e(ImportArchive::GROUPS[$group][0]) . ' »' : 'tout' ?> en CSV</a>
  </div>

  <?php foreach (ImportArchive::GROUPS as $g => [$label, $help]): if ($group !== '' && $g !== $group) { continue; } $rows = $diff[$g]; ?>
    <section class="ic-group" id="ic-<?= e($g) ?>">
      <div class="ic-group-head">
        <h2><?= e($label) ?> <span class="muted">(<?= fmt_n(count($rows)) ?>)</span></h2>
        <?php if ($rows): ?><a class="btn btn-sm btn-light" href="<?= e($csv($g)) ?>"><?= admin_icon('download') ?> CSV</a><?php endif; ?>
      </div>
      <p class="muted small"><?= e($help) ?></p>
      <?php if ($rows): ?>
      <div class="table-scroll">
      <table class="table compact">
        <thead><tr><th>SKU</th><th>Produit</th><th>Import #<?= $a ?></th><th>Import #<?= $b ?></th></tr></thead>
        <tbody>
        <?php foreach (array_slice($rows, 0, 200) as $r): ?>
          <tr>
            <td class="nowrap"><code><?= e($r['sku']) ?></code></td>
            <td><?= $r['url'] !== '' ? '<a href="' . e($r['url']) . '" target="_blank" rel="noopener noreferrer">' . e($r['name'] !== '' ? $r['name'] : $r['sku']) . '</a>' : e($r['name']) ?>
              <?php if ($r['brand'] !== ''): ?><br><small class="muted"><?= e($r['brand']) ?></small><?php endif; ?></td>
            <td class="small"><?= e($r['before']) ?></td>
            <td class="small"><?= e($r['after']) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      </div>
      <?php if (count($rows) > 200): ?><p class="muted small">200 premiers affichés sur <?= fmt_n(count($rows)) ?> : la liste complète est dans l'export CSV.</p><?php endif; ?>
      <?php endif; ?>
    </section>
  <?php endforeach; ?>
  <p class="muted small">Un produit disparu du flux est désactivé automatiquement (gardé <?= \DeepFind\Import\Importer::RETAIN_DAYS ?> jours dans l'index sans être proposé) et se réactive tout seul dès qu'il revient dans un import complet : pour le remettre en ligne, corrigez le flux (ou le produit dans le site marchand) puis relancez un import complet.</p>
<?php endif; ?>
