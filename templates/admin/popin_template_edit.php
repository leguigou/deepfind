<?php
/** @var array $t @var int $maxKb */
use DeepFind\Rules\PopinTemplates;
?>
<p><a href="<?= e(url('/admin/popins/templates')) ?>" class="cr-back">‹ Retour aux gabarits</a></p>

<form method="post" action="<?= e(url('/admin/popins/templates/save')) ?>" class="form cr-form pt-form" data-popin-template-form data-max-kb="<?= $maxKb ?>"
      data-upload-url="<?= e(url('/admin/popins/upload')) ?>" data-csrf="<?= e(\DeepFind\Admin\Auth::csrf()) ?>"
      data-templates="<?= e(\DeepFind\Text::json(array_values(array_filter(PopinTemplates::all(), static fn ($x) => $x['key'] !== (string) $t['id'])))) ?>"
      data-templates-url="<?= e(url('/admin/popins/templates')) ?>" data-product-search-url="<?= e(url('/admin/popins/products')) ?>">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $t['id'] ?>">

  <div class="cr-head">
    <input class="cr-name" name="name" value="<?= e($t['name']) ?>" maxlength="190" placeholder="Nom du gabarit (ex. Code promo soldes, 2 colonnes)" aria-label="Nom du gabarit" required>
  </div>

  <div class="card cr-card">
    <div class="pt-edit-dims">
      <label>Largeur conseillée (pixels)
        <input data-f="max_width" name="max_width" type="number" min="280" max="1200" step="10" inputmode="numeric" value="<?= (int) $t['max_width'] ?>">
        <small class="muted">Reprise comme largeur maximale de la popin créée avec ce gabarit.</small></label>
      <label>Hauteur minimale (pixels)
        <input data-f="min_height" name="min_height" type="number" min="0" max="1200" step="10" inputmode="numeric" value="<?= (int) $t['min_height'] ?>">
        <small class="muted">0 = selon le contenu.</small></label>
    </div>
    <div class="wy-tabs" role="tablist" aria-label="Façon de rédiger le contenu">
      <button type="button" role="tab" class="wy-tab" data-wy-tab="visual" aria-selected="true">Éditeur visuel</button>
      <button type="button" role="tab" class="wy-tab" data-wy-tab="code" aria-selected="false">Code HTML</button>
    </div>
    <div data-wy-panel="visual" class="wy" data-wy></div>
    <div data-wy-panel="code" hidden>
      <textarea data-f="html" name="html" class="bn-code-area" rows="14" spellcheck="false"><?= e($t['html']) ?></textarea>
    </div>
    <small class="muted">Le bouton « Gabarits » de l'éditeur permet de partir d'un gabarit existant. Comme pour les popins, les scripts, iframes, formulaires,
      événements (onclick…) et liens javascript: sont retirés à l'enregistrement. Textes, codes promo et liens d'exemple : à remplacer dans chaque popin.</small>
  </div>

  <div class="cr-foot">
    <?php if ($t['id']): ?><button class="btn btn-danger cr-delete-btn" form="pt-delete-form" data-confirm="Supprimer le gabarit « <?= e($t['name']) ?> » ? Les popins créées avec lui ne changent pas."><?= admin_icon('trash') ?> Supprimer ce gabarit</button>
      <a class="btn btn-light" href="<?= e(url('/admin/popins/edit', ['template' => $t['id']])) ?>"><?= admin_icon('plus') ?> Créer une popin avec ce gabarit</a><?php endif; ?>
    <a class="btn btn-light" href="<?= e(url('/admin/popins/templates')) ?>">Annuler</a>
    <button class="btn">Enregistrer le gabarit</button>
  </div>
</form>
<?php if ($t['id']): ?>
  <form method="post" action="<?= e(url('/admin/popins/templates/delete')) ?>" id="pt-delete-form" hidden><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $t['id'] ?>"></form>
<?php endif; ?>
<link rel="stylesheet" href="<?= e(asset('/widget/deepfind.css')) ?>">
<script src="<?= e(asset('/assets/editor-tools.js')) ?>"></script>
<script src="<?= e(asset('/assets/popins.js')) ?>"></script>
