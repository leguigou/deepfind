<?php $s = (int) ($kpi['searches'] ?? 0); $back = '/admin/stats?days=' . $days; ?>
<form method="get" class="inline-form">
  Période :
  <?php foreach ([1 => '24 h', 7 => '7 jours', 30 => '30 jours', 90 => '90 jours'] as $d => $l): ?>
    <a class="btn btn-sm <?= $days === $d ? '' : 'btn-light' ?>" href="<?= e(url('/admin/stats', ['days' => $d])) ?>"><?= e($l) ?></a>
  <?php endforeach; ?>
  <span class="muted">· langue <?= e(strtoupper($lang)) ?> · seules les recherches « finales » sont comptées (pas chaque lettre tapée)</span>
</form>
<div class="cards">
  <div class="card kpi"><div class="kpi-label">Recherches</div><div class="kpi-value"><?= fmt_n($s) ?></div></div>
  <div class="card kpi"><div class="kpi-label">Requêtes distinctes</div><div class="kpi-value"><?= fmt_n($kpi['uniq'] ?? 0) ?></div></div>
  <div class="card kpi"><div class="kpi-label">Sans résultat exact</div><div class="kpi-value"><?= $s ? fmt_n(100 * $kpi['zero'] / $s, 1) . ' %' : '—' ?></div><div class="muted">aucun résultat ou seulement des approchants</div></div>
  <div class="card kpi"><div class="kpi-label">Clics</div><div class="kpi-value"><?= fmt_n($kpi['clicks']) ?></div><div class="muted">taux de clic : <?= $s ? fmt_n(100 * $kpi['clicks'] / $s, 1) . ' %' : '—' ?></div></div>
  <div class="card kpi"><div class="kpi-label">Temps moyen</div><div class="kpi-value"><?= fmt_n($kpi['took'] ?? 0) ?> ms</div></div>
</div>

<h2>Recherches sans résultat exact <a class="btn btn-sm btn-light" href="<?= e(url('/admin/logs/export', ['zero' => 1, 'nofilter' => 1, 'days' => $days])) ?>">Exporter CSV</a></h2>
<p class="muted">Pour chaque requête : ajoutez un <strong>synonyme</strong> (ex. « combi » → « combinaison »), une <strong>redirection</strong> vers une page, ou un <strong>produit épinglé</strong>.
  Si vous ne vendez pas ce produit, ne faites rien : le visiteur voit « Aucun résultat exact ».
  Seules les recherches <strong>sans filtre du visiteur</strong> comptent : une recherche avec « en promotion », une marque ou un prix qui ne trouve rien vient du filtre, pas d'un manque du catalogue.</p>
<table class="table compact zero-table">
  <thead><tr><th>Requête</th><th class="num">Recherches</th><th>Ce que le visiteur a vu</th><th>Dernière</th><th class="zt-actions-h">Corriger</th></tr></thead>
  <tbody>
  <?php foreach ($zero as $z):
      $q = (string) $z['query_norm'];
      $approx = (int) $z['approx'] ? (int) $z['approx_results'] : 0; ?>
    <tr>
      <td class="zt-query"><strong title="<?= e($q) ?>"><?= e($q) ?></strong></td>
      <td class="num"><?= fmt_n($z['n']) ?></td>
      <td class="zt-seen">
        <?php if ($approx > 0): ?>
          <span class="badge badge-warn" title="0 résultat exact : <?= e(fmt_n($approx)) ?> produit(s) approchant(s) proposé(s) au visiteur">Approchants · <?= fmt_n($approx) ?></span>
        <?php else: ?>
          <span class="badge badge-ko" title="Le visiteur n'a vu aucun produit">Aucun résultat</span>
        <?php endif; ?>
      </td>
      <td class="zt-date"><?= fmt_dt($z['last_at']) ?></td>
      <td class="actions zt-actions">
        <button type="button" class="btn btn-sm" data-dialog-open="zt-syn" data-fill-term="<?= e($q) ?>" aria-label="Ajouter un synonyme à « <?= e($q) ?> »">+ Synonyme</button>
        <a class="btn btn-sm btn-light" href="<?= e(url('/admin/redirects/edit', ['term' => $q])) ?>">Redirection</a>
        <a class="btn btn-sm btn-light" href="<?= e(url('/admin/custom-results/edit', ['term' => $q])) ?>">Résultat perso.</a>
        <a class="btn btn-sm btn-light" href="<?= e(url('/admin/preview', ['q' => $q])) ?>">Aperçu</a>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$zero): ?><tr><td colspan="5" class="muted">Aucune sur la période.</td></tr><?php endif; ?>
  </tbody>
</table>

<dialog class="modal zt-syn-modal" id="zt-syn" aria-labelledby="zt-syn-title">
  <form method="post" action="<?= e(url('/admin/synonyms/add')) ?>" class="form modal-form syn-form">
    <?= csrf_field() ?>
    <input type="hidden" name="back" value="<?= e($back) ?>">
    <input type="hidden" name="type" value="alias">
    <div class="modal-head">
      <div class="modal-title"><h2 id="zt-syn-title">Ajouter un synonyme</h2></div>
      <button type="button" class="icon-btn modal-close" data-dialog-close aria-label="Fermer">✕</button>
    </div>
    <div class="modal-body">
      <label for="zt-syn-term">Recherche du visiteur</label>
      <input id="zt-syn-term" name="term" readonly class="zt-syn-term">
      <label for="zt-syn-words">Mots qui existent dans le catalogue</label>
      <input id="zt-syn-words" name="synonyms" required autofocus placeholder="ex. combinaison, combi" aria-describedby="zt-syn-help">
      <p class="muted small" id="zt-syn-help">Séparés par des virgules. Cette recherche trouvera aussi les produits qui contiennent ces mots
        (synonyme « sens unique » : la recherche mène aux mots, pas l'inverse). Modifiable ensuite dans Optimisations › Synonymes &amp; alias.</p>
    </div>
    <div class="modal-foot">
      <button type="button" class="btn btn-light" data-dialog-close>Annuler</button>
      <button class="btn">Ajouter le synonyme</button>
    </div>
  </form>
</dialog>

<h2>Produits les plus cliqués</h2>
<p class="muted">Les clics des 30 derniers jours peuvent faire remonter un produit dans les résultats : critère « Clics » dans <a href="<?= e(url('/admin/business-score')) ?>">Score métier</a>.</p>
<table class="table compact">
  <thead><tr><th></th><th>Produit</th><th>SKU</th><th class="num">Clics</th><th class="num">Requêtes différentes</th><th class="num">Position moy.</th><th>Dernières requêtes</th></tr></thead>
  <tbody>
  <?php foreach ($clicked as $c): ?>
    <tr>
      <td><?php if ($c['image']): ?><img class="pv-thumb" src="<?= e($c['image']) ?>" alt="" loading="lazy"><?php endif; ?></td>
      <td><?= $c['name'] ? ($c['url'] ? '<a href="' . e($c['url']) . '" target="_blank" rel="noopener">' . e($c['name']) . '</a>' : e($c['name'])) : '<span class="muted">' . e($c['doc_id']) . ' (plus dans l\'index)</span>' ?></td>
      <td><code><?= e($c['sku'] ?? '') ?></code></td>
      <td class="num"><strong><?= fmt_n($c['n']) ?></strong></td>
      <td class="num"><?= fmt_n($c['queries']) ?></td>
      <td class="num"><?= fmt_n($c['pos'], 1) ?></td>
      <td class="muted"><?= e(str_replace('|', ' · ', (string) $c['last_queries'])) ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$clicked): ?><tr><td colspan="7" class="muted">Pas encore de clic sur la période.</td></tr><?php endif; ?>
  </tbody>
</table>

<div class="grid2">
  <div>
    <h2>Top requêtes</h2>
    <table class="table compact">
      <thead><tr><th>Requête</th><th class="num">Recherches</th><th class="num">Résultats moy.</th><th class="num">Clics</th></tr></thead>
      <tbody>
      <?php foreach ($top as $t): ?>
        <tr><td><a href="<?= e(url('/admin/preview', ['q' => $t['query_norm']])) ?>"><?= e($t['query_norm']) ?></a></td><td class="num"><?= fmt_n($t['n']) ?></td>
          <td class="num"><?= fmt_n($t['avg_results']) ?></td><td class="num"><?= fmt_n($t['clicks']) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$top): ?><tr><td colspan="4" class="muted">Pas encore de données.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
  <div>
    <h2>Requêtes avec résultats mais sans clic</h2>
    <p class="muted">Recherchées au moins 3 fois, jamais cliquées : les résultats ne correspondent peut-être pas à l'attente. Ouvrez l'aperçu pour vérifier.</p>
    <table class="table compact">
      <thead><tr><th>Requête</th><th class="num">Recherches</th><th class="num">Résultats moy.</th></tr></thead>
      <tbody>
      <?php foreach ($noClick as $t): ?>
        <tr><td><a href="<?= e(url('/admin/preview', ['q' => $t['query_norm']])) ?>"><?= e($t['query_norm']) ?></a></td><td class="num"><?= fmt_n($t['n']) ?></td><td class="num"><?= fmt_n($t['avg_results']) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$noClick): ?><tr><td colspan="3" class="muted">Aucune.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="grid2">
  <div>
    <h2>Par jour</h2>
    <table class="table compact">
      <thead><tr><th>Jour</th><th class="num">Recherches</th><th class="num">Sans résultat exact</th></tr></thead>
      <tbody><?php foreach ($daily as $d): ?><tr><td><?= e(date('d/m/Y', strtotime($d['d']))) ?></td><td class="num"><?= fmt_n($d['n']) ?></td><td class="num"><?= fmt_n($d['zero']) ?></td></tr><?php endforeach; ?></tbody>
    </table>
  </div>
  <div>
    <h2>Articles de blog cliqués</h2>
    <table class="table compact">
      <thead><tr><th>Article</th><th class="num">Clics</th></tr></thead>
      <tbody><?php foreach ($clickedPosts as $c): ?><tr><td><?= $c['title'] ? ($c['url'] ? '<a href="' . e($c['url']) . '" target="_blank" rel="noopener">' . e($c['title']) . '</a>' : e($c['title'])) : '<span class="muted">' . e($c['doc_id']) . ' (plus dans l\'index)</span>' ?></td><td class="num"><?= fmt_n($c['n']) ?></td></tr><?php endforeach; ?>
      <?php if (!$clickedPosts): ?><tr><td colspan="2" class="muted">Aucun.</td></tr><?php endif; ?></tbody>
    </table>
  </div>
</div>
