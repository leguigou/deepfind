<?php
$total = array_sum(array_column($rows, 'bytes'));
$free = array_sum(array_column($rows, 'free'));
$project = \DeepFind\Project::current()['name'];
?>
<p class="muted">Historique enregistré par DeepFind (recherches, clics, parcours, statistiques…). <strong>Lignes</strong> et <strong>plus ancienne donnée</strong> : projet « <?= e($project) ?> ».
  <strong>Place en base</strong> : tables entières, tous projets confondus (estimation de la base de données). Les règles, réglages et produits ne sont pas listés ici et ne sont jamais purgés depuis cette page.</p>

<div class="cards">
  <div class="card kpi"><div class="kpi-label">Base entière</div><div class="kpi-value"><?= human_bytes($dbBytes) ?></div><div class="muted">toutes les tables</div></div>
  <div class="card kpi"><div class="kpi-label">Historique</div><div class="kpi-value"><?= human_bytes($total) ?></div><div class="muted"><?= $dbBytes > 0 ? fmt_n(100 * $total / $dbBytes) . ' % de la base' : '' ?></div></div>
  <div class="card kpi"><div class="kpi-label">Place libre réutilisable</div><div class="kpi-value"><?= human_bytes($free) ?></div><div class="muted">laissée par les suppressions</div></div>
  <div class="card kpi"><div class="kpi-label">Cache en base</div><div class="kpi-value"><?= human_bytes((int) $kv['bytes']) ?></div><div class="muted"><a href="<?= e(url('/admin/cache')) ?>">voir la page Cache</a></div></div>
</div>

<div class="actions">
  <form method="post" action="<?= e(url('/admin/data/retention')) ?>"><?= csrf_field() ?>
    <button class="btn" data-confirm="Supprimer maintenant, dans tous les projets, les données plus anciennes que leur durée de conservation (journaux : <?= (int) $retention ?> jours) ? C'est ce que fait déjà la tâche planifiée chaque nuit.">Appliquer la conservation maintenant</button></form>
  <a class="btn btn-light" href="<?= e(url('/admin/settings')) ?>">Changer la durée de conservation (<?= (int) $retention ?> jours)</a>
</div>

<table class="table data-table">
  <thead><tr><th>Données</th><th class="num">Lignes</th><th class="num">Place en base</th><th>Plus ancienne</th><th>Conservation automatique</th><th class="dt-actions-h">Purger</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $cat => $r): ?>
    <tr data-cat="<?= e($cat) ?>">
      <td><strong><?= e($r['label']) ?></strong><?= $r['global'] ? ' <span class="badge badge-info" title="Une partie de ces données est commune à tous les projets : la purge les supprime pour tous">Tous les projets</span>' : '' ?>
        <div class="muted small"><?= e($r['help']) ?></div>
        <div class="muted small dt-tables"><?= e(implode(', ', $r['tables'])) ?></div></td>
      <td class="num"><?= fmt_n($r['rows']) ?></td>
      <td class="num"><?= human_bytes((int) $r['bytes']) ?>
        <?php if ($r['free'] >= 1048576): ?><div class="muted small" title="Place libérée par des suppressions, réutilisée par les nouvelles données">dont <?= human_bytes((int) $r['free']) ?> libre</div><?php endif; ?></td>
      <td class="dt-date"><?= $r['oldest'] ? e(fmt_dt($r['oldest'])) : '<span class="muted">—</span>' ?></td>
      <td class="muted small"><?= e($r['keep']) ?></td>
      <td class="dt-actions">
        <form method="post" action="<?= e(url('/admin/data/purge')) ?>" class="dt-purge"><?= csrf_field() ?><input type="hidden" name="cat" value="<?= e($cat) ?>">
          <select name="days" aria-label="Données à supprimer : <?= e($r['label']) ?>">
            <option value="30">plus de 30 jours</option>
            <option value="90" selected>plus de 90 jours</option>
            <option value="180">plus de 6 mois</option>
            <option value="365">plus d'un an</option>
            <option value="0">tout</option>
          </select>
          <button class="btn btn-sm btn-light" <?= $r['rows'] === 0 ? 'disabled' : '' ?>
            data-confirm="Supprimer définitivement ces données (<?= e($r['label']) ?>)<?= $r['global'] ? ' pour TOUS les projets' : ' du projet « ' . e($project) . ' »' ?> ? Les statistiques correspondantes disparaîtront.">Supprimer</button>
        </form>
        <?php if ($r['free'] >= 1048576): ?>
        <form method="post" action="<?= e(url('/admin/data/optimize')) ?>"><?= csrf_field() ?><input type="hidden" name="cat" value="<?= e($cat) ?>">
          <button class="btn btn-sm btn-light" data-confirm="Compacter ces tables pour rendre la place libre au disque ? L'opération recopie les tables : elle peut durer plusieurs minutes sur de gros volumes. À faire de préférence en heure creuse.">Compacter</button></form>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<p class="muted small">Supprimer libère de la place <strong>réutilisée</strong> par les nouvelles données, sans réduire tout de suite la taille des fichiers sur le disque. « Compacter » (affiché quand au moins 1 Mo est libre) la rend au disque.
  Les tailles sont des estimations de la base de données, mises à jour régulièrement par celle-ci.</p>
