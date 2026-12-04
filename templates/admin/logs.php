<form method="get" class="card form lg-filters">
  <div class="lg-fields">
    <label class="lg-q">Contient <input name="q" value="<?= e($f['q']) ?>" placeholder="ex. palme" type="search"></label>
    <label class="lg-ip">Empreinte IP <input name="ip" value="<?= e($f['ip']) ?>" pattern="[a-f0-9]{16}" placeholder="16 caractères" class="code"></label>
    <label class="lg-days">Période <select name="days"><?php foreach ([1 => '24 h', 7 => '7 jours', 30 => '30 jours', 90 => '90 jours', 400 => 'Tout'] as $d => $l): ?><option value="<?= $d ?>" <?= (string) $f['days'] === (string) $d ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
  </div>
  <div class="lg-bottom">
    <div class="lg-toggles">
      <label class="toggle toggle-sm"><input type="checkbox" role="switch" name="zero" value="1" <?= $f['zero'] ? 'checked' : '' ?>><span class="toggle-track" aria-hidden="true"><span class="toggle-thumb"></span></span><span class="toggle-text">Sans résultat</span></label>
      <label class="toggle toggle-sm" title="Recherches tapées sans filtre ni tri choisi par le visiteur (marque, catégorie, prix, en stock…)"><input type="checkbox" role="switch" name="nofilter" value="1" <?= $f['nofilter'] ? 'checked' : '' ?>><span class="toggle-track" aria-hidden="true"><span class="toggle-thumb"></span></span><span class="toggle-text">Sans filtre du visiteur</span></label>
      <label class="toggle toggle-sm" title="Aussi les recherches en cours de frappe (« pal », « palm »…), affichées en grisé"><input type="checkbox" role="switch" name="all" value="1" <?= $f['all'] ? 'checked' : '' ?>><span class="toggle-track" aria-hidden="true"><span class="toggle-thumb"></span></span><span class="toggle-text">Inclure la saisie intermédiaire</span></label>
    </div>
    <div class="lg-actions">
      <a class="btn btn-light" href="<?= e(url('/admin/logs/export', $f)) ?>">Exporter CSV</a>
      <button class="btn">Filtrer</button>
    </div>
  </div>
</form>
<p class="muted small"><strong><?= fmt_n($total) ?></strong> ligne(s). L'IP n'est jamais stockée en clair : empreinte (HMAC) + adresse tronquée ; cliquez sur une IP pour voir toutes ses recherches. Conservation : <a href="<?= e(url('/admin/data')) ?>">Données enregistrées</a>.</p>
<table class="table compact lg-table">
  <thead><tr><th>Date</th><th>Requête</th><th>Filtres</th><th class="num">Résultats</th><th class="num">ms</th><th>IP</th><th>Navigateur</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): $fl = trim((string) $r['filters']); ?>
    <tr class="<?= $r['is_final'] ? '' : 'dim' ?>">
      <td class="lg-date"><?= fmt_dt($r['created_at']) ?></td>
      <td class="lg-query"><strong title="<?= e($r['query']) ?>"><?= e($r['query']) ?></strong></td>
      <td class="lg-filters-cell"><?= $fl === '' ? '<span class="muted">—</span>' : '<code title="' . e($fl) . '">' . e($fl) . '</code>' ?></td>
      <td class="num lg-res <?= (int) $r['results'] === 0 ? 'ko' : '' ?>"><?= fmt_n($r['results']) ?><?= (int) $r['approx'] ? ' <span class="badge badge-warn" title="' . e(fmt_n($r['approx_results'])) . ' produit(s) approchant(s) proposé(s)">≈ ' . fmt_n($r['approx_results']) . '</span>' : '' ?></td>
      <td class="num muted"><?= (int) $r['took_ms'] ?></td>
      <td class="lg-ip-cell"><a href="<?= e(url('/admin/logs', ['ip' => $r['ip_hash'], 'days' => $f['days']])) ?>" title="Toutes les recherches de cette IP (empreinte <?= e($r['ip_hash']) ?>)"><?= e($r['ip_masked']) ?></a></td>
      <td class="lg-ua" title="<?= e($r['user_agent']) ?>"><?= e(ua_short((string) $r['user_agent'])) ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="7" class="muted">Aucune recherche pour ces critères.</td></tr><?php endif; ?>
  </tbody>
</table>
<?php if ($pages > 1): ?>
<p class="pager">
  <?php if ($page > 1): ?><a class="btn btn-sm btn-light" href="<?= e(url('/admin/logs', ['page' => $page - 1] + $f)) ?>">← Précédent</a><?php endif; ?>
  Page <?= $page ?> / <?= $pages ?>
  <?php if ($page < $pages): ?><a class="btn btn-sm btn-light" href="<?= e(url('/admin/logs', ['page' => $page + 1] + $f)) ?>">Suivant →</a><?php endif; ?>
</p>
<?php endif; ?>
