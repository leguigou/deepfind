<p>
  <a class="btn" href="<?= e(url('/admin/sources/edit', ['kind' => 'products'])) ?>">+ Flux produits</a>
  <a class="btn btn-light" href="<?= e(url('/admin/sources/edit', ['kind' => 'posts'])) ?>">+ Flux articles (blog)</a>
</p>
<?php if (!$sources): ?>
  <p class="muted">Aucune source. Créez d'abord le flux produits FR (format décrit dans le README, section « Formats des flux »).</p>
<?php else: ?>
<table class="table src-table">
  <thead><tr><th>Code</th><th>Type</th><th>Flux</th><th>Planification</th><th>Dernier import</th><th>Statut</th><th>Actions</th></tr></thead>
  <tbody>
  <?php foreach ($sources as $s): [$st, $at, $n] = array_pad(explode('|', (string) $s['last_run']), 3, ''); ?>
    <tr>
      <td><a href="<?= e(url('/admin/sources/edit', ['id' => $s['id']])) ?>"><strong><?= e($s['code']) ?></strong></a></td>
      <td class="nowrap"><?= $s['kind'] === 'posts' ? 'Articles' : 'Produits' ?> · <?= e(strtoupper($s['lang'])) ?></td>
      <td class="src-urls"><div class="ellipsis" title="<?= e($s['url']) ?>"><code><?= e($s['url']) ?></code></div>
        <?php if ($s['delta_url']): ?><div class="ellipsis small" title="<?= e($s['delta_url']) ?>"><span class="muted">delta</span> <code><?= e($s['delta_url']) ?></code></div><?php endif; ?></td>
      <td class="sched-cell"><?php foreach (['full' => 'cron_full', 'delta' => 'cron_delta'] as $t => $col): if ($t === 'delta' && $s['kind'] !== 'products') { continue; }
          $expr = (string) ($s[$col] ?? ''); $nx = $expr !== '' && $s['active'] ? \DeepFind\Import\Cron::nextRuns($expr, 1) : []; ?>
          <div><strong><?= $t === 'full' ? 'Complet' : 'Delta' ?></strong> : <?= e(\DeepFind\Import\Cron::describe($expr, $t)) ?><?= $nx ? ' <span class="muted">· prochain ' . e($nx[0]->format('d/m H:i')) . '</span>' : '' ?></div>
        <?php endforeach; ?></td>
      <td><?= $st ? badge($st) . ' ' . fmt_dt($at) . ($n !== '' ? ' · ' . fmt_n((int) $n) . ' doc.' : '') : '<span class="muted">jamais</span>' ?></td>
      <td><form method="post" action="<?= e(url('/admin/sources/active')) ?>" class="src-list-switch"><?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) $s['id'] ?>"><input type="hidden" name="active" value="<?= $s['active'] ? '0' : '1' ?>"><input type="hidden" name="return" value="list">
        <label class="toggle toggle-sm" title="<?= $s['active'] ? 'Active : les imports planifiés tournent. Cliquer pour désactiver.' : 'Désactivée : aucun import automatique. Cliquer pour activer.' ?>">
          <input type="checkbox" role="switch" <?= $s['active'] ? 'checked' : '' ?> data-autosubmit aria-label="Source <?= e($s['code']) ?> active">
          <span class="toggle-track" aria-hidden="true"><span class="toggle-thumb"></span></span><span class="toggle-text small <?= $s['active'] ? '' : 'muted' ?>"><?= $s['active'] ? 'Active' : 'Désactivée' ?></span></label>
        <noscript><button class="btn btn-sm btn-light"><?= $s['active'] ? 'Désactiver' : 'Activer' ?></button></noscript></form></td>
      <td class="actions actions-end src-row-actions">
        <a class="btn btn-sm" href="<?= e(url('/admin/sources/mapping', ['id' => $s['id']])) ?>">Mapping</a>
        <details class="kebab">
          <summary class="kb-toggle" aria-label="Actions pour la source <?= e($s['code']) ?>" title="Actions"><span aria-hidden="true">⋮</span></summary>
          <div class="kb-menu" role="menu">
            <a class="kb-item" role="menuitem" href="<?= e(url('/admin/sources/edit', ['id' => $s['id']])) ?>">Modifier la source</a>
            <a class="kb-item" role="menuitem" href="<?= e(url('/admin/sources/test', ['id' => $s['id']])) ?>">Tester le mapping</a>
            <hr class="kb-sep">
            <form method="post" action="<?= e(url('/admin/sources/import')) ?>" role="none"><?= csrf_field() ?>
              <input type="hidden" name="id" value="<?= (int) $s['id'] ?>"><input type="hidden" name="type" value="full">
              <button class="kb-item" role="menuitem" data-confirm="Lancer un import complet de <?= e($s['code']) ?> ?">Lancer un import complet</button></form>
            <?php if ($s['delta_url'] && $s['kind'] === 'products'): ?>
            <form method="post" action="<?= e(url('/admin/sources/import')) ?>" role="none"><?= csrf_field() ?>
              <input type="hidden" name="id" value="<?= (int) $s['id'] ?>"><input type="hidden" name="type" value="delta">
              <button class="kb-item" role="menuitem">Lancer un import delta</button></form>
            <?php endif; ?>
          </div>
        </details>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
