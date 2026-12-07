<?php
/** @var array $slots */
use DeepFind\Rules\SiteBannerSlots;

$insertSelect = static function (string $form, string $value): string {
    $h = '<select name="insert_mode" form="' . e($form) . '" aria-label="Position">';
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

<form method="post" action="<?= e(url('/admin/site-banner-slots/reorder')) ?>" data-pr-order><?= csrf_field() ?><input type="hidden" name="ids" value=""></form>
<div class="table-scroll">
<table class="table sbs-table">
  <thead><tr><th class="ly-grip" aria-label="Ordre"></th><th>Nom affiché au webmaster</th><th>Sélecteur CSS du bloc</th><th>Position</th><th>Aide (facultatif)</th><th class="num">Bannières</th><th></th></tr></thead>
  <tbody data-pr-list>
  <?php foreach ($slots as $s): $f = 'sbs-' . $s['id']; ?>
    <tr draggable="true" data-row data-id="<?= (int) $s['id'] ?>">
      <td class="ly-grip"><span class="ly-handle" title="Faire glisser pour changer l'ordre"><?= admin_icon('grip-vertical') ?></span></td>
      <td><input name="name" form="<?= $f ?>" value="<?= e($s['name']) ?>" maxlength="120" required aria-label="Nom"></td>
      <td><input name="selector" form="<?= $f ?>" value="<?= e($s['selector']) ?>" maxlength="300" required spellcheck="false" autocomplete="off" class="mono" aria-label="Sélecteur CSS"></td>
      <td><?= $insertSelect($f, $s['insert_mode']) ?></td>
      <td><input name="note" form="<?= $f ?>" value="<?= e($s['note']) ?>" maxlength="300" placeholder="ex. Pages catégorie, au-dessus des produits" aria-label="Aide"></td>
      <td class="num"><?= $s['used'] > 0 ? '<a href="' . e(url('/admin/site-banners', ['q' => $s['name']])) . '">' . (int) $s['used'] . '</a>' : '<span class="muted">0</span>' ?></td>
      <td class="actions">
        <button class="btn btn-sm" form="<?= $f ?>">Enregistrer</button>
        <button class="btn btn-sm btn-danger" form="sbs-del-<?= (int) $s['id'] ?>" <?= $s['used'] > 0 ? 'disabled title="Utilisé par des bannières : changez-leur d\'emplacement d\'abord"' : '' ?>
          data-confirm="Supprimer l'emplacement « <?= e($s['name']) ?> » ?"><?= admin_icon('trash') ?></button>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$slots): ?><tr><td colspan="7" class="muted">Aucun emplacement : créez le premier ci-dessous (ex. « Haut de la page d'accueil », <code>#contentarea</code>, au début du bloc).</td></tr><?php endif; ?>
  </tbody>
  <tfoot>
    <tr class="sbs-new">
      <td></td>
      <td><input name="name" form="sbs-new" maxlength="120" placeholder="Nouvel emplacement, ex. Haut de la page d'accueil" aria-label="Nom du nouvel emplacement"></td>
      <td><input name="selector" form="sbs-new" maxlength="300" placeholder="#contentarea" spellcheck="false" autocomplete="off" class="mono" aria-label="Sélecteur CSS du nouvel emplacement"></td>
      <td><?= $insertSelect('sbs-new', 'prepend') ?></td>
      <td><input name="note" form="sbs-new" maxlength="300" placeholder="Aide affichée au webmaster" aria-label="Aide du nouvel emplacement"></td>
      <td></td>
      <td class="actions"><button class="btn btn-sm" form="sbs-new"><?= admin_icon('plus') ?> Ajouter</button></td>
    </tr>
  </tfoot>
</table>
</div>
<p class="muted small"><?php if (count($slots) > 1): ?>Faites glisser les lignes pour changer l'ordre de la liste de choix. <?php endif; ?>Modifier le sélecteur ou la position d'un emplacement
  déplace toutes les bannières qui l'utilisent (visible sur le site d'ici quelques minutes).</p>

<?php foreach ($slots as $s): ?>
  <form method="post" action="<?= e(url('/admin/site-banner-slots/save')) ?>" id="sbs-<?= (int) $s['id'] ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $s['id'] ?>"></form>
  <form method="post" action="<?= e(url('/admin/site-banner-slots/delete')) ?>" id="sbs-del-<?= (int) $s['id'] ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $s['id'] ?>"></form>
<?php endforeach; ?>
<form method="post" action="<?= e(url('/admin/site-banner-slots/save')) ?>" id="sbs-new"><?= csrf_field() ?></form>
<?php if (count($slots) > 1): ?><script src="<?= e(asset('/assets/page-rules.js')) ?>"></script><?php endif; ?>
