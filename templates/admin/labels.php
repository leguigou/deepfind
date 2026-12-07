<?php
/** @var array $list @var array<string,int> $maxes @var int $inset @var string $lang */
use DeepFind\Rules\BoostRules;
use DeepFind\Rules\Labels;

$css = '';
$byPos = [];
foreach ($list as $l) {
    $css .= '.df-lbl.df-lbl-' . (int) $l['id'] . '{' . $l['css'] . "}\n"; // déjà nettoyé (ni balise, ni accolade)
    $byPos[$l['position']][] = $l;
}
?>
<link rel="stylesheet" href="<?= e(asset('/widget/deepfind.css')) ?>">
<?php if ($css !== ''): ?><style><?= $css ?></style><?php endif; ?>
<style>.df-lbls { padding: <?= (int) $inset ?>px; }</style>

<div class="page-head">
  <p class="muted br-intro">Langue <?= e(strtoupper($lang)) ?>. Un libellé (« Promo », « Exclu web », « Made in France »…) s'affiche sur l'image des produits qui remplissent
    ses conditions, dans la recherche et les carrousels. Les libellés sont regroupés par <strong>emplacement</strong> sur l'image ; chaque emplacement a son
    <strong>nombre maximum</strong> par produit. Faites glisser les lignes pour la <strong>priorité</strong> : si un produit a plus de libellés à un emplacement
    que son maximum, les premiers sont affichés.</p>
  <a class="btn" href="<?= e(url('/admin/labels/edit')) ?>">+ Nouveau libellé</a>
</div>

<form method="post" action="<?= e(url('/admin/labels/settings')) ?>" class="form inline lb-inset card">
  <?= csrf_field() ?>
  <label>Marge autour des libellés
    <select name="inset" data-autosubmit aria-label="Marge autour des libellés">
      <?php foreach ([0, 2, 4, 6, 8, 10, 12, 16, 20] as $px): ?><option value="<?= $px ?>" <?= $px === $inset ? 'selected' : '' ?>><?= $px ?> px<?= $px === 0 ? ' (alignés sur le texte)' : ($px === Labels::INSET_DEFAULT ? ' (par défaut)' : '') ?></option><?php endforeach; ?>
    </select></label>
  <small class="muted">Espace entre les libellés et le bord de l'image. 0 : le libellé est aligné sur la marque et le nom du produit.</small>
</form>

<form method="post" action="<?= e(url('/admin/labels/reorder')) ?>" data-lb-order>
  <?= csrf_field() ?><input type="hidden" name="ids" value="">
</form>

<?php if (!$list): ?>
  <div class="card"><p class="muted">Aucun libellé. Exemple : « Exclu web » en haut à gauche, condition attribut « Exclusivité » : Web.</p></div>
<?php endif; ?>

<?php foreach (Labels::POSITIONS as $pos => $posLabel): if (empty($byPos[$pos])) { continue; } $rows = $byPos[$pos]; $max = $maxes[$pos]; ?>
  <section class="card lb-pos-card" data-lb-pos="<?= e($pos) ?>">
    <header class="lb-pos-head">
      <span class="lb-mini lb-mini-lg" aria-hidden="true">
        <?php foreach (array_keys(Labels::POSITIONS) as $p): ?><i class="<?= $p === $pos ? 'on' : '' ?>"></i><?php endforeach; ?>
      </span>
      <h2><?= e($posLabel) ?> <small class="muted"><?= count($rows) ?> libellé(s)</small></h2>
      <form method="post" action="<?= e(url('/admin/labels/settings')) ?>" class="form inline lb-max">
        <?= csrf_field() ?><input type="hidden" name="position" value="<?= e($pos) ?>">
        <label>Au plus <select name="max" data-autosubmit aria-label="Nombre maximum de libellés <?= e(mb_strtolower($posLabel, 'UTF-8')) ?>">
          <?php for ($i = 1; $i <= Labels::MAX_LIMIT; $i++): ?><option value="<?= $i ?>" <?= $i === $max ? 'selected' : '' ?>><?= $i ?></option><?php endfor; ?>
        </select> affiché(s) ici par produit</label>
        <noscript><button class="btn btn-sm">Enregistrer</button></noscript>
      </form>
    </header>
    <div class="table-scroll">
    <table class="table lb-table">
      <thead><tr><th class="ly-grip" aria-label="Ordre"></th><th class="num">Priorité</th><th>Nom</th><th>Statut</th><th>Libellé</th><th>Conditions</th><th></th></tr></thead>
      <tbody data-lb-list>
      <?php foreach ($rows as $i => $l): $per = Labels::period($l); ?>
        <tr draggable="true" data-row data-id="<?= (int) $l['id'] ?>" class="<?= $l['active'] && $per === 'current' ? '' : 'dim-soft' ?>">
          <td class="ly-grip"><span class="ly-handle" title="Faire glisser pour changer la priorité"><?= admin_icon('grip-vertical') ?></span></td>
          <td class="num muted" data-rank><?= $i + 1 ?></td>
          <td class="lb-name">
            <a href="<?= e(url('/admin/labels/edit', ['id' => $l['id']])) ?>"><strong><?= e($l['name']) ?></strong></a>
            <br><small class="muted nowrap"><?= $l['starts_at'] ? e(date('d/m/Y', (int) strtotime($l['starts_at'])) . ' → ' . date('d/m/Y', (int) strtotime((string) $l['ends_at']))) : 'En continu' ?></small>
            <?= $per === 'scheduled' ? '<span class="badge badge-info">programmé</span>' : ($per === 'expired' ? '<span class="badge badge-warn">terminé</span>' : '') ?>
          </td>
          <td>
            <form method="post" action="<?= e(url('/admin/labels/toggle')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $l['id'] ?>">
              <label class="toggle toggle-sm"><input type="checkbox" role="switch" data-autosubmit <?= $l['active'] ? 'checked' : '' ?> aria-label="Activer « <?= e($l['name']) ?> »"><span class="toggle-track" aria-hidden="true"><span class="toggle-thumb"></span></span></label>
              <noscript><button class="btn btn-sm">Basculer</button></noscript>
            </form>
          </td>
          <td><span class="df-lbl df-lbl-<?= (int) $l['id'] ?> lb-sample"><?= e(str_replace(Labels::VAR_DISCOUNT, '20', $l['text'])) ?></span></td>
          <td class="br-desc"><?= e(BoostRules::describe($l, $lang)) ?></td>
          <td class="actions">
            <a class="btn btn-sm btn-light" href="<?= e(url('/admin/labels/edit', ['id' => $l['id']])) ?>">Modifier</a>
            <form method="post" action="<?= e(url('/admin/labels/delete')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $l['id'] ?>">
              <button class="btn btn-sm btn-danger" data-confirm="Supprimer le libellé « <?= e($l['name']) ?> » ?">Supprimer</button></form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  </section>
<?php endforeach; ?>
<script src="<?= e(asset('/assets/labels.js')) ?>"></script>
