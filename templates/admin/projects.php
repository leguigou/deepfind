<?php use DeepFind\Project; $current = Project::id(); ?>
<p class="muted">Chaque projet a ses propres flux, index de recherche, synonymes, règles, boosts, paramètres de pertinence, clés, statistiques et journaux.
  Exemple : « Production » pour le site, « Test » pour essayer des réglages sans toucher aux résultats du site, puis <a href="<?= e(url('/admin/projects/copy')) ?>">copier la configuration</a> validée.
  La protection anti-robots et le jeton d'accès sont communs à tous les projets.</p>

<div class="table-scroll">
<table class="table pj-table">
  <thead><tr><th>Projet</th><th>Widget sur le site</th><th>Code / index</th><th class="num">Flux</th><th class="num">Clés actives</th><th class="num">Recherches 7 j</th><th>Dernier import</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr class="<?= $r['id'] === $current ? 'row-current' : '' ?>">
      <td class="pj-name">
        <div class="pj-name-line">
          <strong><?= e($r['name']) ?></strong>
          <?= $r['id'] === $current ? '<span class="badge badge-ok">projet actif</span>' : '' ?>
        </div>
        <details class="pj-rename">
          <summary class="icon-btn icon-btn-sm" title="Renommer" aria-label="Renommer « <?= e($r['name']) ?> »"><?= admin_icon('pencil') ?></summary>
          <form method="post" action="<?= e(url('/admin/projects/rename')) ?>" class="inline-form">
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
            <input name="name" value="<?= e($r['name']) ?>" aria-label="Nom du projet" class="name-input" required maxlength="100">
            <button class="btn btn-sm">Enregistrer</button>
          </form>
        </details>
      </td>
      <td class="pj-state">
        <?php $on = (int) ($r['active'] ?? 1) === 1; ?>
        <form method="post" action="<?= e(url('/admin/projects/active')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="active" value="<?= $on ? '0' : '1' ?>">
          <label class="toggle toggle-sm"><input type="checkbox" role="switch" <?= $on ? 'checked' : '' ?> aria-label="Widget de « <?= e($r['name']) ?> » actif"
            data-confirm-change="<?= $on
              ? 'Désactiver « ' . e($r['name']) . ' » ? Sur les sites qui utilisent ses clés, le widget ne s\'active plus : pas de fenêtre de recherche DeepFind, la recherche d\'origine du site reprend la main.'
              : 'Réactiver « ' . e($r['name']) . ' » ? Le widget reprend la recherche des sites qui utilisent ses clés.' ?>"
            data-confirm-ok="<?= $on ? 'Désactiver' : 'Activer' ?>"><span class="toggle-track" aria-hidden="true"><span class="toggle-thumb"></span></span><span class="toggle-text"><?= $on ? 'Actif' : 'Désactivé' ?></span></label>
        </form>
      </td>
      <td><code><?= e($r['code']) ?></code><br><span class="muted small"><?= e($r['index_prefix']) ?>products_…</span></td>
      <td class="num"><?= fmt_n($r['sources']) ?></td>
      <td class="num"><?= fmt_n($r['keys']) ?></td>
      <td class="num"><?= fmt_n($r['searches']) ?></td>
      <td><?= fmt_dt($r['last_import'] ?: null) ?></td>
      <td class="actions">
        <?php if ($r['id'] !== $current): ?>
          <form method="post" action="<?= e(url('/admin/project')) ?>"><?= csrf_field() ?><input type="hidden" name="project_id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="back" value="/admin/projects"><button class="btn btn-sm">Ouvrir</button></form>
        <?php endif; ?>
        <a class="btn btn-sm btn-light" href="<?= e(url('/admin/projects/copy', ['from' => $r['id']])) ?>" title="Copier sa configuration vers un autre projet">Copier…</a>
        <?php if (count($rows) > 1): ?>
        <details class="danger-details"><summary class="btn btn-sm btn-danger">Supprimer…</summary>
          <form method="post" action="<?= e(url('/admin/projects/delete')) ?>" class="card form">
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
            <p>Supprime définitivement ses flux, index de recherche, règles, boosts, clés, statistiques et journaux.</p>
            <label>Saisissez <code><?= e($r['code']) ?></code> pour confirmer <input name="confirm" autocomplete="off"></label>
            <button class="btn btn-danger btn-sm">Supprimer définitivement</button>
          </form>
        </details>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>

<div class="grid2">
  <form method="post" action="<?= e(url('/admin/projects/create')) ?>" class="card form">
    <?= csrf_field() ?>
    <h3>Nouveau projet</h3>
    <div class="grid2">
      <label>Nom <input name="name" required placeholder="Test"></label>
      <label>Code (minuscules) <input name="code" required pattern="[a-z0-9][a-z0-9\-]{1,19}" placeholder="test"></label>
    </div>
    <label>Point de départ
      <select name="copy_from">
        <option value="0">Projet vide</option>
        <?php foreach ($rows as $r): ?><option value="<?= (int) $r['id'] ?>" <?= $r['id'] === $current ? 'selected' : '' ?>>Copie de la configuration de « <?= e($r['name']) ?> »</option><?php endforeach; ?>
      </select>
      <small class="muted">La copie reprend flux (inactifs), mapping, pertinence, synonymes, règles, redirections et boosts ; pas les statistiques ni les clés. Il faudra lancer un import pour remplir ses index.</small>
    </label>
    <button class="btn">Créer le projet</button>
  </form>

  <div class="card">
    <h3>Sauvegardes de « <?= e(Project::current()['name']) ?> »</h3>
    <p class="muted small">Une sauvegarde est créée automatiquement avant chaque copie ou import vers ce projet. Restaurer remet la configuration (pertinence, synonymes, règles, redirections, boosts, mapping et planification des flux) telle qu'elle était.</p>

    <div class="bk-section">
      <strong class="bk-label">Nouvelle sauvegarde</strong>
      <form method="post" action="<?= e(url('/admin/projects/snapshot')) ?>" class="bk-row">
        <?= csrf_field() ?>
        <input name="label" placeholder="Nom (facultatif), ex. avant soldes" aria-label="Nom de la sauvegarde" maxlength="120">
        <button class="btn btn-sm"><?= admin_icon('archive') ?> Sauvegarder maintenant</button>
      </form>
    </div>

    <div class="bk-section">
      <strong class="bk-label">Fichier de configuration (JSON)</strong>
      <div class="bk-files">
        <a class="btn btn-sm btn-light" href="<?= e(url('/admin/projects/export')) ?>"><?= admin_icon('download') ?> Télécharger</a>
        <label class="btn btn-sm btn-light ci-pick"><?= admin_icon('upload') ?> Importer…
          <input type="file" accept=".json,application/json" data-ci-file hidden></label>
      </div>
      <small class="muted">Le fichier ne contient aucun identifiant d'accès aux flux (mots de passe, jetons). À l'import, vous choisissez ce qui est repris.</small>
      <div class="flash flash-error" data-ci-error hidden></div>
    </div>

    <div class="bk-section">
      <strong class="bk-label">Historique</strong>
      <?php if ($snapshots): ?>
        <ul class="bk-list">
        <?php foreach ($snapshots as $s): ?>
          <li class="bk-item">
            <span class="bk-icon"><?= admin_icon('history') ?></span>
            <span class="bk-text"><strong><?= e($s['label'] !== '' ? $s['label'] : 'Sauvegarde #' . (int) $s['id']) ?></strong>
              <small class="muted">#<?= (int) $s['id'] ?> · <?= fmt_dt($s['created_at']) ?></small></span>
            <form method="post" action="<?= e(url('/admin/projects/restore')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
              <button class="btn btn-sm btn-light" data-confirm="Restaurer la sauvegarde #<?= (int) $s['id'] ?> sur « <?= e(Project::current()['name']) ?> » ? L'état actuel est sauvegardé avant.">Restaurer</button></form>
          </li>
        <?php endforeach; ?>
        </ul>
      <?php else: ?>
        <p class="muted small">Aucune sauvegarde pour l'instant.</p>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php /* Importer une configuration : fenêtre de navigation dans le fichier (public/assets/config-import.js) */ ?>
<dialog class="modal ci-modal" id="ci-dialog" aria-labelledby="ci-title"
  data-schema="<?= e(\DeepFind\Text::json(\DeepFind\ConfigImport::schema())) ?>"
  data-current-url="<?= e(url('/admin/projects/current-config')) ?>" data-import-url="<?= e(url('/admin/projects/import')) ?>"
  data-project="<?= e(Project::current()['name']) ?>">
  <div class="modal-head">
    <div class="modal-title">
      <h2 id="ci-title">Importer une configuration dans « <?= e(Project::current()['name']) ?> »</h2>
      <p class="muted small" data-ci-file-info></p>
    </div>
    <button type="button" class="icon-btn modal-close" data-dialog-close aria-label="Fermer">✕</button>
  </div>
  <div class="ci-tools">
    <input type="search" data-ci-search placeholder="Rechercher un nom, un réglage, une valeur…" aria-label="Rechercher dans le fichier">
    <button type="button" class="btn btn-sm btn-light" data-ci-collapse>Tout replier</button>
  </div>
  <div class="ci-results" data-ci-results hidden></div>
  <div class="modal-body ci-body">
    <p class="muted small ci-legend">
      <span class="ci-badge ci-new">nouveau</span> absent du projet ·
      <span class="ci-badge ci-diff">différent</span> autre valeur dans le projet ·
      <span class="ci-badge ci-same">identique</span> déjà dans le projet.
      <?= admin_icon('copy') ?> copie la partie dans le presse-papiers ; <?= admin_icon('download') ?> l'importe tout de suite.
    </p>
    <ul class="ci-tree" data-ci-tree role="tree" aria-label="Contenu du fichier"></ul>
  </div>
  <div class="modal-foot ci-foot">
    <label class="ci-keep"><input type="checkbox" data-ci-keep checked> Garder les éléments du projet absents du fichier
      <small class="muted">(décoché : une rubrique importée en entier devient une copie exacte du fichier)</small></label>
    <span class="muted small" data-ci-count>Aucune sélection</span>
    <button type="button" class="btn btn-light" data-ci-import-selection disabled>Importer la sélection</button>
    <button type="button" class="btn" data-ci-import-all>Tout importer</button>
  </div>
  <template data-ci-icons><span data-i="copy"><?= admin_icon('copy') ?></span><span data-i="import"><?= admin_icon('download') ?></span><span data-i="chev"><?= admin_icon('chevron-down') ?></span></template>
</dialog>
<script src="<?= e(asset('/assets/config-import.js')) ?>"></script>
