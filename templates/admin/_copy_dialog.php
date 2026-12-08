<?php
/** Fenêtre « Copier vers un autre projet » (menu ⋯ des listes). Variable : $copyType (ItemCopy::TYPES). */
$copyTargets = array_filter(\DeepFind\Project::all(), static fn ($p) => $p['id'] !== \DeepFind\Project::id());
?>
<dialog id="copy-dialog" class="modal" aria-labelledby="copy-dialog-t">
  <form method="post" action="<?= e(url('/admin/items/copy')) ?>" class="form modal-form">
    <?= csrf_field() ?><input type="hidden" name="type" value="<?= e($copyType) ?>"><input type="hidden" name="id" value="">
    <div class="modal-head">
      <div class="modal-title"><h2 id="copy-dialog-t">Copier vers un autre projet</h2></div>
      <button type="button" class="icon-btn modal-close" data-dialog-close aria-label="Fermer">✕</button>
    </div>
    <div class="modal-body">
      <label>Projet de destination
        <select name="project" required><?php foreach ($copyTargets as $pj): ?><option value="<?= (int) $pj['id'] ?>"><?= e($pj['name']) ?></option><?php endforeach; ?></select></label>
      <p class="muted small">Même langue (<?= e(strtoupper(\DeepFind\Admin\Auth::lang())) ?>). Les statistiques ne sont pas copiées.</p>
      <strong>S'il existe déjà un élément du même nom dans ce projet</strong>
      <label class="check"><input type="radio" name="on_conflict" value="copy" checked><span><strong>Ajouter une copie</strong> à côté (« … (copie) »), <strong>désactivée</strong> : vous la vérifiez puis l'activez dans ce projet.</span></label>
      <label class="check"><input type="radio" name="on_conflict" value="replace"><span><strong>Le remplacer</strong> par celui-ci : il garde son statut (actif ou non), son ordre et ses statistiques.
        <em>S'il est actif, le changement est visible sur son site d'ici quelques minutes.</em></span></label>
      <p class="muted small">Un élément absent du projet de destination y est toujours ajouté désactivé. Images : l'adresse est reprise (même extranet : rien à refaire).</p>
    </div>
    <div class="modal-foot">
      <button type="button" class="btn btn-light" data-dialog-close>Annuler</button>
      <button class="btn">Copier</button>
    </div>
  </form>
</dialog>
