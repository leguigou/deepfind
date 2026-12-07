<?php
/** @var array $slots */
use DeepFind\Rules\SiteBannerSlots;

$insertSelect = static function (string $form, string $value): string {
    $h = '<select name="insert_mode"' . ($form !== '' ? ' form="' . e($form) . '"' : '') . '>';
    foreach (SiteBannerSlots::INSERTS as $v => $l) {
        $h .= '<option value="' . e($v) . '"' . ($v === $value ? ' selected' : '') . '>' . e($l) . '</option>';
    }
    return $h . '</select>';
};
?>
<div class="page-head">
  <p class="muted br-intro">Nommez ici les blocs du site où les <a href="<?= e(url('/admin/site-banners')) ?>">bannières du site</a> peuvent s'afficher
    (ex. « Haut de la page d'accueil »). Dans la fiche d'une bannière, le webmaster choisit simplement l'emplacement par son nom, sans connaître le CSS.
    Commun à toutes les langues du projet.</p>
</div>

<div class="card sbs-help">
  <strong>Trouver le sélecteur d'un bloc</strong>
  <ol class="muted small">
    <li>Sur le site, clic droit sur la zone voulue › <em>Inspecter</em>.</li>
    <li>Remontez jusqu'au bloc qui englobe la zone et relevez son <code>id</code> (sélecteur <code>#contentarea</code>) ou une classe qui lui est propre (<code>.category-view</code>).</li>
    <li>Vérifiez qu'il existe sur toutes les pages visées. Le plus fiable : faire ajouter dans le thème un bloc vide dédié, ex. <code>&lt;div id="deepfind-banniere-accueil"&gt;&lt;/div&gt;</code>.</li>
  </ol>
</div>

<div class="sbs-bar">
  <button type="button" class="btn" data-dialog-open="sbs-dialog" data-dialog-heading="Nouvel emplacement"
    data-fill-id="" data-fill-name="" data-fill-selector="" data-fill-insert_mode="prepend" data-fill-note=""><?= admin_icon('plus') ?> Nouvel emplacement</button>
</div>

<form method="post" action="<?= e(url('/admin/site-banner-slots/reorder')) ?>" data-pr-order><?= csrf_field() ?><input type="hidden" name="ids" value=""></form>
<div class="table-scroll">
<table class="table sbs-table">
  <thead><tr><th class="ly-grip" aria-label="Ordre"></th><th>Nom affiché au webmaster</th><th>Sélecteur CSS du bloc</th><th>Position</th><th>Aide</th><th class="num">Bannières</th><th></th></tr></thead>
  <tbody data-pr-list>
  <?php foreach ($slots as $s): ?>
    <tr draggable="true" data-row data-id="<?= (int) $s['id'] ?>">
      <td class="ly-grip"><span class="ly-handle" title="Faire glisser pour changer l'ordre"><?= admin_icon('grip-vertical') ?></span></td>
      <td><strong><?= e($s['name']) ?></strong></td>
      <td><code><?= e($s['selector']) ?></code></td>
      <td><?= e(SiteBannerSlots::INSERTS[$s['insert_mode']] ?? $s['insert_mode']) ?></td>
      <td class="muted"><?= $s['note'] !== '' ? e($s['note']) : '—' ?></td>
      <td class="num"><?= $s['used'] > 0 ? '<a href="' . e(url('/admin/site-banners', ['q' => $s['name']])) . '">' . (int) $s['used'] . '</a>' : '<span class="muted">0</span>' ?></td>
      <td class="actions">
        <button type="button" class="btn btn-sm btn-light" data-dialog-open="sbs-dialog" data-dialog-heading="Modifier l'emplacement"
          data-fill-id="<?= (int) $s['id'] ?>" data-fill-name="<?= e($s['name']) ?>" data-fill-selector="<?= e($s['selector']) ?>"
          data-fill-insert_mode="<?= e($s['insert_mode']) ?>" data-fill-note="<?= e($s['note']) ?>"><?= admin_icon('pencil') ?> Modifier</button>
        <form method="post" action="<?= e(url('/admin/site-banner-slots/delete')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
          <button class="btn btn-sm btn-danger" <?= $s['used'] > 0 ? 'disabled title="Utilisé par des bannières : changez-leur d\'emplacement d\'abord"' : 'title="Supprimer"' ?>
            aria-label="Supprimer" data-confirm="Supprimer l'emplacement « <?= e($s['name']) ?> » ?"><?= admin_icon('trash') ?></button></form>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$slots): ?><tr><td colspan="7" class="muted">Aucun emplacement : créez le premier avec « Nouvel emplacement » (ex. « Haut de la page d'accueil », <code>#contentarea</code>, au début du bloc).</td></tr><?php endif; ?>
  </tbody>
</table>
</div>
<p class="muted small"><?php if (count($slots) > 1): ?>Faites glisser les lignes pour changer l'ordre de la liste de choix. <?php endif; ?>Modifier le sélecteur ou la position d'un emplacement
  déplace toutes les bannières qui l'utilisent (visible sur le site d'ici quelques minutes).</p>

<dialog id="sbs-dialog" class="modal" aria-labelledby="sbs-dialog-title">
  <form method="post" action="<?= e(url('/admin/site-banner-slots/save')) ?>" class="form modal-form">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="">
    <div class="modal-head">
      <div class="modal-title"><h2 id="sbs-dialog-title">Emplacement</h2></div>
      <button type="button" class="icon-btn modal-close" data-dialog-close aria-label="Fermer">✕</button>
    </div>
    <div class="modal-body">
      <label>Nom affiché au webmaster <input name="name" maxlength="120" required placeholder="ex. Haut de la page d'accueil"></label>
      <label>Sélecteur CSS du bloc <input name="selector" maxlength="300" required spellcheck="false" autocomplete="off" class="mono" placeholder="#contentarea">
        <small class="muted">Voir « Trouver le sélecteur d'un bloc » ci-dessus.</small></label>
      <label>Position par rapport au bloc <?= $insertSelect('', 'prepend') ?></label>
      <label>Aide (facultatif) <input name="note" maxlength="300" placeholder="ex. Pages catégorie, au-dessus des produits">
        <small class="muted">Affichée au webmaster sous la liste de choix.</small></label>
    </div>
    <div class="modal-foot">
      <button type="button" class="btn btn-light" data-dialog-close>Annuler</button>
      <button class="btn">Enregistrer</button>
    </div>
  </form>
</dialog>
<?php if (count($slots) > 1): ?><script src="<?= e(asset('/assets/page-rules.js')) ?>"></script><?php endif; ?>
