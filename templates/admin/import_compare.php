<?php
/** @var array<int,array> $kept @var int $a @var int $b @var array|null $diff @var string $group @var bool $same @var bool $identical @var array<int,array> $info */
use DeepFind\Import\ImportArchive;

$statusTxt = ['success' => '', 'aborted' => ' (bloqué)', 'failed' => ' (échec)'];
$opt = static fn (array $r): string => '#' . $r['id'] . ' · ' . $r['code'] . ' · ' . ($r['type'] === 'full' ? 'complet' : 'delta') . ' · '
    . date('d/m H:i', strtotime((string) $r['created_at'])) . ($statusTxt[$r['status']] ?? '');
$csv = static fn (string $g = ''): string => url('/admin/imports/compare', array_filter(['a' => $a, 'b' => $b, 'group' => $g, 'csv' => 1]));
$tones = ['gone' => 'ko', 'rejected' => 'ko', 'out_of_stock' => 'warn', 'price' => 'warn', 'back' => 'ok', 'new' => 'ok'];
$total = $diff !== null ? array_sum(array_map('count', $diff)) : 0;
// carte d'un fichier : source, date, nombre de produits, téléchargements
$fileCard = static function (string $label, ?array $r): string {
    if ($r === null) {
        return '<div class="ic-file muted">' . e($label) . ' : aucun import choisi</div>';
    }
    $f = $r['files'];
    $dl = ($f['feed'] !== null ? '<a href="' . e(url('/admin/imports/file', ['id' => $r['id']])) . '">' . admin_icon('download') . ' XML</a>' : '')
        . ($f['list'] !== null ? '<a href="' . e(url('/admin/imports/file', ['id' => $r['id'], 'what' => 'list'])) . '">' . admin_icon('download') . ' CSV</a>' : '');
    return '<div class="ic-file"><div class="ic-file-label">' . e($label) . '</div>'
        . '<div class="ic-file-title"><a href="' . e(url('/admin/imports/view', ['id' => $r['id']])) . '">Import #' . (int) $r['id'] . '</a> ' . badge((string) $r['status']) . '</div>'
        . '<div class="muted small">' . e($r['code']) . ' · ' . ($r['type'] === 'full' ? 'import complet' : 'delta') . ' · ' . e(date('d/m/Y à H:i', strtotime((string) $r['created_at']))) . '</div>'
        . '<div class="ic-file-stats"><span><strong>' . fmt_n($r['ok']) . '</strong> indexés</span>'
        . ($r['rejected'] ? '<span><strong>' . fmt_n($r['rejected']) . '</strong> rejetés</span>' : '')
        . ($r['excluded'] ? '<span><strong>' . fmt_n($r['excluded']) . '</strong> exclus</span>' : '')
        . ($r['deleted'] ? '<span><strong>' . fmt_n($r['deleted']) . '</strong> supprimés</span>' : '') . '</div>'
        . ($dl !== '' ? '<div class="ic-file-dl">' . $dl . '</div>' : '') . '</div>';
};
?>
<p class="ic-back"><a href="<?= e(url('/admin/imports')) ?>">← Historique des imports</a></p>
<p class="muted">Repérez les produits disparus, rejetés, passés hors stock ou dont le prix a changé entre deux fichiers reçus.
  Fichiers gardés <?= ImportArchive::days() ?> jour(s) (<a href="<?= e(url('/admin/settings')) ?>">Paramètres › Imports du catalogue</a>).</p>

<?php if (count($kept) < 2): ?>
  <div class="card ic-empty"><strong>Pas encore assez d'imports gardés.</strong><br>
    <span class="muted">Il en faut au moins deux. Les fichiers sont gardés pour les imports lancés depuis l'activation de cette fonction.</span></div>
<?php else: ?>
<form method="get" action="<?= e(url('/admin/imports/compare')) ?>" class="card ic-pick">
  <div class="ic-pick-row">
    <label>Avant <select name="a"><?php foreach ($kept as $r): ?><option value="<?= (int) $r['id'] ?>" <?= $r['id'] === $a ? 'selected' : '' ?>><?= e($opt($r)) ?></option><?php endforeach; ?></select></label>
    <span class="ic-arrow" aria-hidden="true">→</span>
    <label>Après <select name="b"><?php foreach ($kept as $r): ?><option value="<?= (int) $r['id'] ?>" <?= $r['id'] === $b ? 'selected' : '' ?>><?= e($opt($r)) ?></option><?php endforeach; ?></select></label>
    <button class="btn"><?= admin_icon('file-search') ?> Comparer</button>
  </div>
  <?php if (!$same && $info): ?>
  <div class="ic-files">
    <?= $fileCard('Avant', $info[$a] ?? null) ?>
    <div class="ic-files-arrow" aria-hidden="true">→</div>
    <?= $fileCard('Après', $info[$b] ?? null) ?>
  </div>
  <?php endif; ?>
</form>
<?php endif; ?>

<?php if ($same): ?>
  <div class="ic-notice ic-notice-warn"><strong>Vous avez choisi deux fois le même import (#<?= $a ?>).</strong><br>Choisissez deux imports différents, par exemple le dernier import complet et le précédent.</div>
<?php elseif ($identical): ?>
  <div class="ic-notice ic-notice-info"><strong>Les deux fichiers sont identiques.</strong><br>
    Le flux reçu pour l'import #<?= $b ?> est exactement le même que celui de l'import #<?= $a ?> : aucun produit n'a changé.
    Choisissez un import plus ancien pour voir une évolution.</div>
<?php elseif ($diff !== null): ?>
  <?php if (($kept[$a]['code'] ?? '') !== ($kept[$b]['code'] ?? '') || $kept[$a]['type'] !== 'full' || $kept[$b]['type'] !== 'full'): ?>
    <div class="ic-notice ic-notice-warn">Attention : <?= ($kept[$a]['code'] ?? '') !== ($kept[$b]['code'] ?? '') ? 'les deux imports viennent de sources différentes' : 'un des deux imports est un delta (il ne contient que les produits modifiés)' ?> : « Disparus du flux » n'a alors pas de sens.</div>
  <?php endif; ?>

  <div class="ic-summary">
    <?php foreach (ImportArchive::GROUPS as $g => [$label, $help]): $n = count($diff[$g]); $on = $group === $g; ?>
      <a class="ic-tile ic-<?= $tones[$g] ?><?= $n === 0 ? ' zero' : '' ?><?= $on ? ' on' : '' ?>" title="<?= e($help) ?>"
         href="<?= e(url('/admin/imports/compare', array_filter(['a' => $a, 'b' => $b, 'group' => $on || $n === 0 ? '' : $g]))) ?>">
        <span class="ic-tile-n"><?= fmt_n($n) ?></span>
        <span class="ic-tile-l"><?= e($label) ?></span>
      </a>
    <?php endforeach; ?>
  </div>

  <?php if ($total === 0): ?>
    <div class="ic-notice ic-notice-ok"><strong>Aucune différence de produits entre ces deux imports.</strong><br>
      Mêmes produits, mêmes prix, même disponibilité (les fichiers diffèrent sur d'autres informations : descriptions, images…).</div>
  <?php else: ?>
    <div class="ic-toolbar">
      <span class="muted"><?= $group !== '' ? 'Affiché : « ' . e(ImportArchive::GROUPS[$group][0]) . ' » · <a href="' . e(url('/admin/imports/compare', ['a' => $a, 'b' => $b])) . '">tout afficher</a>' : fmt_n($total) . ' changement(s) au total' ?></span>
      <a class="btn" href="<?= e($csv($group)) ?>"><?= admin_icon('download') ?> Exporter <?= $group !== '' ? 'cette liste' : 'tout' ?> en CSV</a>
    </div>
    <?php foreach (ImportArchive::GROUPS as $g => [$label, $help]): $rows = $diff[$g]; if (($group !== '' && $g !== $group) || !$rows) { continue; } ?>
      <section class="card ic-group ic-<?= $tones[$g] ?>" id="ic-<?= e($g) ?>">
        <div class="ic-group-head">
          <div><h2><?= e($label) ?> <span class="ic-count"><?= fmt_n(count($rows)) ?></span></h2><p class="muted small"><?= e($help) ?></p></div>
          <a class="btn btn-sm btn-light" href="<?= e($csv($g)) ?>"><?= admin_icon('download') ?> CSV</a>
        </div>
        <div class="table-scroll">
        <table class="table compact">
          <thead><tr><th>SKU</th><th>Produit</th><th>Avant (#<?= $a ?>)</th><th>Après (#<?= $b ?>)</th></tr></thead>
          <tbody>
          <?php foreach (array_slice($rows, 0, 200) as $r): ?>
            <tr>
              <td class="nowrap"><code><?= e($r['sku']) ?></code></td>
              <td><?= $r['url'] !== '' ? '<a href="' . e($r['url']) . '" target="_blank" rel="noopener noreferrer">' . e($r['name'] !== '' ? $r['name'] : $r['sku']) . '</a>' : e($r['name']) ?>
                <?php if ($r['brand'] !== '' || $r['category'] !== ''): ?><br><small class="muted"><?= e(implode(' · ', array_filter([$r['brand'], $r['category']]))) ?></small><?php endif; ?></td>
              <td class="small"><?= e($r['before']) ?></td>
              <td class="small ic-after"><?= e($r['after']) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
        </div>
        <?php if (count($rows) > 200): ?><p class="muted small">200 premiers affichés sur <?= fmt_n(count($rows)) ?> : la liste complète est dans l'export CSV.</p><?php endif; ?>
      </section>
    <?php endforeach; ?>
  <?php endif; ?>
  <p class="muted small">Un produit disparu du flux est désactivé automatiquement (gardé <?= \DeepFind\Import\Importer::RETAIN_DAYS ?> jours dans l'index sans être proposé) et se réactive tout seul dès qu'il revient dans un import complet : pour le remettre en ligne, corrigez le flux (ou le produit dans le site marchand) puis relancez un import complet.</p>
<?php endif; ?>
