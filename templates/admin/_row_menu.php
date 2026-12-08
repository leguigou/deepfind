<?php
/** Menu ⋯ d'une ligne de liste : Modifier, Dupliquer, Copier vers un autre projet, Supprimer (admin.js : ouverture, position, fermeture).
 *  Variables : $rm = [type (ItemCopy::TYPES), id, name, edit (adresse), delete (adresse du formulaire), confirm (message de suppression)].
 *  La page inclut aussi _copy_dialog.php (fenêtre « Copier vers un projet »). */
$rmOthers = count(\DeepFind\Project::all()) > 1;
?>
<details class="row-menu">
  <summary class="icon-btn row-menu-btn" aria-label="Actions pour « <?= e($rm['name']) ?> »" title="Actions"><span class="row-menu-dots" aria-hidden="true"></span></summary>
  <div class="row-menu-list" role="menu">
    <a role="menuitem" href="<?= e($rm['edit']) ?>"><?= admin_icon('pencil') ?> Modifier</a>
    <form method="post" action="<?= e(url('/admin/items/duplicate')) ?>"><?= csrf_field() ?><input type="hidden" name="type" value="<?= e($rm['type']) ?>"><input type="hidden" name="id" value="<?= (int) $rm['id'] ?>">
      <button role="menuitem" title="Copie désactivée dans ce projet"><?= admin_icon('copy') ?> Dupliquer</button></form>
    <button type="button" role="menuitem" data-dialog-open="copy-dialog" data-fill-id="<?= (int) $rm['id'] ?>"
      data-dialog-heading="Copier « <?= e($rm['name']) ?> » vers un autre projet"<?= $rmOthers ? '' : ' disabled title="Un seul projet : créez-en un autre dans Projets"' ?>><?= admin_icon('upload') ?> Copier vers un projet…</button>
    <form method="post" action="<?= e($rm['delete']) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $rm['id'] ?>">
      <button role="menuitem" class="row-menu-danger" data-confirm="<?= e($rm['confirm']) ?>"><?= admin_icon('trash') ?> Supprimer</button></form>
  </div>
</details>
