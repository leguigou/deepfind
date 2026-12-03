<?php
/** @var array $list @var int $max @var string $lang */
use DeepFind\Rules\BoostRules;
use DeepFind\Rules\Labels;

$css = '';
foreach ($list as $l) {
    $css .= '.df-lbl.df-lbl-' . (int) $l['id'] . '{' . $l['css'] . "}\n"; // déjà nettoyé (ni balise, ni accolade)
}
?>
<link rel="stylesheet" href="<?= e(asset('/widget/deepfind.css')) ?>">
<?php if ($css !== ''): ?><style><?= $css ?></style><?php endif; ?>

<div class="page-head">
  <p class="muted br-intro">Langue <?= e(strtoupper($lang)) ?>. Un libellé (« Promo », « Exclu web », « Made in France »…) s'affiche sur l'image des produits qui remplissent
    ses conditions, dans la recherche et les carrousels. Chaque libellé a son <strong>style</strong> et son <strong>emplacement</strong> sur l'image.
    Faites glisser les lignes pour la <strong>priorité</strong> : si un produit a plus de libellés que le maximum, les premiers de la liste sont affichés.</p>
  <a class="btn" href="<?= e(url('/admin/labels/edit')) ?>">+ Nouveau libellé</a>
</div>

<form method="post" action="<?= e(url('/admin/labels/settings')) ?>" class="form inline lb-max">
  <?= csrf_field() ?>
  <label>Au plus <select name="max" data-autosubmit data-lb-max>
    <?php for ($i = 1; $i <= Labels::MAX_LIMIT; $i++): ?><option value="<?= $i ?>" <?= $i === $max ? 'selected' : '' ?>><?= $i ?></option><?php endfor; ?>
  </select> libellé(s) affiché(s) par produit</label>
  <noscript><button class="btn btn-sm">Enregistrer</button></noscript>
</form>

<form method="post" action="<?= e(url('/admin/labels/reorder')) ?>" data-pr-order>
  <?= csrf_field() ?><input type="hidden" name="ids" value="">
</form>
<div class="table-scroll">
<table class="table lb-table">
  <thead><tr><th class="ly-grip" aria-label="Ordre"></th><th class="num">Priorité</th><th>Statut</th><th>Libellé</th><th>Emplacement</th><th>Conditions</th><th></th></tr></thead>
  <tbody data-pr-list>
  <?php foreach ($list as $i => $l): $per = Labels::period($l); ?>
    <tr draggable="true" data-row data-id="<?= (int) $l['id'] ?>" class="<?= $l['active'] && $per === 'current' ? '' : 'dim-soft' ?>">
      <td class="ly-grip"><span class="ly-handle" title="Faire glisser pour changer la priorité"><?= admin_icon('grip-vertical') ?></span></td>
      <td class="num muted" data-rank><?= $i + 1 ?></td>
      <td>
        <form method="post" action="<?= e(url('/admin/labels/toggle')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $l['id'] ?>">
          <label class="toggle toggle-sm"><input type="checkbox" role="switch" data-autosubmit <?= $l['active'] ? 'checked' : '' ?> aria-label="Activer « <?= e($l['name']) ?> »"><span class="toggle-track" aria-hidden="true"><span class="toggle-thumb"></span></span></label>
          <noscript><button class="btn btn-sm">Basculer</button></noscript>
        </form>
      </td>
      <td>
        <span class="df-lbl df-lbl-<?= (int) $l['id'] ?> lb-sample"><?= e(str_replace(Labels::VAR_DISCOUNT, '20', $l['text'])) ?></span>
        <?php if ($l['name'] !== $l['text']): ?><br><a href="<?= e(url('/admin/labels/edit', ['id' => $l['id']])) ?>"><small><?= e($l['name']) ?></small></a><?php endif; ?>
        <br><small class="muted nowrap"><?= $l['starts_at'] ? e(date('d/m/Y', (int) strtotime($l['starts_at'])) . ' → ' . date('d/m/Y', (int) strtotime((string) $l['ends_at']))) : 'En continu' ?></small>
        <?= $per === 'scheduled' ? '<span class="badge badge-info">programmé</span>' : ($per === 'expired' ? '<span class="badge badge-warn">terminé</span>' : '') ?>
      </td>
      <td>
        <span class="lb-mini" role="img" aria-label="<?= e(Labels::POSITIONS[$l['position']]) ?>" title="<?= e(Labels::POSITIONS[$l['position']]) ?>">
          <?php foreach (array_keys(Labels::POSITIONS) as $p): ?><i class="<?= $p === $l['position'] ? 'on' : '' ?>"></i><?php endforeach; ?>
        </span>
        <small class="muted"><?= e(Labels::POSITIONS[$l['position']]) ?></small>
      </td>
      <td class="br-desc"><?= e(BoostRules::describe($l, $lang)) ?></td>
      <td class="actions">
        <a class="btn btn-sm btn-light" href="<?= e(url('/admin/labels/edit', ['id' => $l['id']])) ?>">Modifier</a>
        <form method="post" action="<?= e(url('/admin/labels/delete')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $l['id'] ?>">
          <button class="btn btn-sm btn-danger" data-confirm="Supprimer le libellé « <?= e($l['name']) ?> » ?">Supprimer</button></form>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$list): ?><tr><td colspan="7" class="muted">Aucun libellé. Exemple : « Exclu web » en haut à gauche, condition attribut « Exclusivité » : Web.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>
<script src="<?= e(asset('/assets/page-rules.js')) ?>"></script>
