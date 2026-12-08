<?php
/** @var list<array> $templates */
use DeepFind\Rules\PopinTemplates;
use DeepFind\Security\HtmlSanitizer;

$byGroup = [];
foreach ($templates as $t) {
    $byGroup[$t['group']][] = $t;
}
// largeur de la vignette (px) : le gabarit y est affiché réduit, à sa largeur conseillée
$thumbW = 300;
?>
<p><a href="<?= e(url('/admin/popins')) ?>" class="cr-back">‹ Retour aux popins</a></p>
<div class="page-head">
  <p class="muted br-intro">Un <strong>gabarit</strong> est un contenu de popin prêt à l'emploi (mise en page, textes et boutons d'exemple), à reprendre pour créer une popin
    ou à insérer dans l'éditeur (bouton « Gabarits »). Les gabarits fournis ne se modifient pas : copiez-les dans « Mes gabarits » pour les adapter.
    Modifier ou supprimer un gabarit ne change pas les popins déjà créées avec lui.</p>
  <a class="btn" href="<?= e(url('/admin/popins/templates/edit')) ?>">+ Nouveau gabarit</a>
</div>

<?php foreach (PopinTemplates::GROUPS as $g => $label): $list = $byGroup[$g] ?? []; ?>
  <h2 class="pt-group"><?= e($label) ?> <span class="muted">(<?= count($list) ?>)</span></h2>
  <?php if ($list === []): ?>
    <p class="muted">Aucun gabarit enregistré. Créez-en un avec « + Nouveau gabarit », copiez un gabarit fourni, ou, dans l'éditeur d'une popin,
      utilisez « Gabarits › Enregistrer le contenu comme gabarit ».</p>
  <?php continue; endif; ?>
  <div class="pt-grid">
    <?php foreach ($list as $t): $dlg = 'pt-dlg-' . preg_replace('/[^a-z0-9]/', '-', $t['key']); $html = HtmlSanitizer::clean($t['html']); $w = max(280, (int) $t['max_width']); ?>
      <article class="card pt-card" data-template-card="<?= e($t['key']) ?>">
        <div class="pt-thumb" data-dialog-open="<?= e($dlg) ?>" aria-hidden="true" title="Aperçu">
          <div class="pt-scale" style="width: <?= $w ?>px; transform: scale(<?= round($thumbW / $w, 4) ?>);">
            <div class="df-popin-box pt-box"><div class="df-popin-content df-popin-html"><?= $html ?></div></div>
          </div>
        </div>
        <div class="pt-info">
          <strong class="pt-name"><?= e($t['name']) ?></strong>
          <?php if ($t['builtin']): ?><span class="badge badge-info">fourni</span><?php endif; ?>
          <?php if ($t['description'] !== ''): ?><p class="muted small"><?= e($t['description']) ?></p><?php endif; ?>
          <p class="muted small">Largeur conseillée : <?= (int) $t['max_width'] ?> px<?= $t['updated_at'] !== '' ? ' · modifié le ' . e(date('d/m/Y', (int) strtotime($t['updated_at']))) : '' ?></p>
        </div>
        <div class="pt-actions">
          <a class="btn btn-sm" href="<?= e(url('/admin/popins/edit', ['template' => $t['key']])) ?>"><?= admin_icon('plus') ?> Créer une popin</a>
          <button type="button" class="btn btn-sm btn-light" data-dialog-open="<?= e($dlg) ?>"><?= admin_icon('eye') ?> Aperçu</button>
          <?php if (!$t['builtin']): ?>
            <a class="btn btn-sm btn-light" href="<?= e(url('/admin/popins/templates/edit', ['id' => $t['id']])) ?>"><?= admin_icon('pencil') ?> Modifier</a>
          <?php endif; ?>
          <form method="post" action="<?= e(url('/admin/popins/templates/duplicate')) ?>"><?= csrf_field() ?><input type="hidden" name="key" value="<?= e($t['key']) ?>">
            <button class="btn btn-sm btn-light" title="<?= $t['builtin'] ? 'Copier dans « Mes gabarits » pour le modifier' : 'Créer une copie' ?>"><?= admin_icon('copy') ?> <?= $t['builtin'] ? 'Copier pour modifier' : 'Dupliquer' ?></button></form>
          <?php if (!$t['builtin']): ?>
            <form method="post" action="<?= e(url('/admin/popins/templates/delete')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
              <button class="btn btn-sm btn-light btn-danger-soft" data-confirm="Supprimer le gabarit « <?= e($t['name']) ?> » ? Les popins créées avec lui ne changent pas." aria-label="Supprimer le gabarit « <?= e($t['name']) ?> »"><?= admin_icon('trash') ?></button></form>
          <?php endif; ?>
        </div>
      </article>
      <dialog id="<?= e($dlg) ?>" class="modal pt-dialog" aria-labelledby="<?= e($dlg) ?>-t" style="width: min(<?= $w + 80 ?>px, calc(100vw - 32px));">
        <div class="modal-head">
          <div class="modal-title"><h2 id="<?= e($dlg) ?>-t"><?= e($t['name']) ?></h2><span class="muted small">Aperçu à la largeur conseillée (<?= $w ?> px) ; sur mobile, les colonnes s'empilent.</span></div>
          <button type="button" class="icon-btn modal-close" data-dialog-close aria-label="Fermer">✕</button>
        </div>
        <div class="modal-body pt-dialog-body">
          <div class="df-popin-box pt-box" style="max-width: <?= $w ?>px;<?= $t['min_height'] > 0 ? ' min-height: ' . (int) $t['min_height'] . 'px;' : '' ?>"><div class="df-popin-content df-popin-html"><?= $html ?></div></div>
        </div>
        <div class="modal-foot">
          <button type="button" class="btn btn-light" data-dialog-close>Fermer</button>
          <a class="btn" href="<?= e(url('/admin/popins/edit', ['template' => $t['key']])) ?>">Créer une popin avec ce gabarit</a>
        </div>
      </dialog>
    <?php endforeach; ?>
  </div>
<?php endforeach; ?>
<link rel="stylesheet" href="<?= e(asset('/widget/deepfind.css')) ?>">
