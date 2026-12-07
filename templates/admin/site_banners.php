<?php
/**
 * @var array $list @var array $stats @var int $days @var array $dayChoices @var string $lang
 * @var string $q @var string $status @var array $counts @var bool $sortable @var array<int,string> $slotNames
 */
use DeepFind\Rules\PageRules;
use DeepFind\Rules\SiteBanners;

$badges = ['live' => 'badge-ok', 'scheduled' => 'badge-info', 'ended' => 'badge-warn', 'off' => ''];
$devices = ['all' => 'Tous appareils', 'desktop' => 'Ordinateur', 'mobile' => 'Mobile'];
$total = array_sum($counts);
$tabUrl = static fn (string $s) => url('/admin/site-banners', array_filter(['status' => $s, 'q' => $q, 'days' => $days === 30 ? '' : (string) $days], 'strlen'));
?>
<div class="page-head">
  <p class="muted br-intro">Langue <?= e(strtoupper($lang)) ?>. Une bannière du site est insérée par le widget <strong>dans les pages du site</strong>, à l'emplacement choisi
    (bloc de la page, comme les carrousels), sur les pages, appareils et dates voulus. À ne pas confondre avec les
    <a href="<?= e(url('/admin/banners')) ?>">bannières de recherche</a>, affichées en haut des résultats selon les mots recherchés.</p>
  <a class="btn" href="<?= e(url('/admin/site-banners/edit')) ?>">+ Nouvelle bannière</a>
</div>

<nav class="tabs sb-tabs" aria-label="Filtrer par statut">
  <a class="tab<?= $status === '' ? ' tab-on' : '' ?>" href="<?= e($tabUrl('')) ?>">Toutes <span class="muted">(<?= $total ?>)</span></a>
  <?php foreach (SiteBanners::STATUSES as $k => $label): ?>
    <a class="tab<?= $status === $k ? ' tab-on' : '' ?>" href="<?= e($tabUrl($k)) ?>"><?= e($label) ?> <span class="muted">(<?= (int) $counts[$k] ?>)</span></a>
  <?php endforeach; ?>
</nav>

<form method="get" class="form inline cr-period sb-filters" role="search">
  <?php if ($status !== ''): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
  <label class="sb-search">Rechercher
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="nom, emplacement, lien, classe ou n°" autocomplete="off"></label>
  <label>Statistiques sur <select name="days" data-autosubmit><?php foreach ($dayChoices as $d => $l): ?><option value="<?= $d ?>" <?= $d === $days ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
  <button class="btn btn-light">Filtrer</button>
  <?php if ($q !== ''): ?><a class="btn btn-light" href="<?= e($tabUrl($status)) ?>">Effacer la recherche</a><?php endif; ?>
</form>
<p class="muted small">Vue = bannière au moins à moitié visible à l'écran (une fois par page) · Clic = clic sur un lien de la bannière · CTR = clics / vues.
  <?php if ($sortable && count($list) > 1): ?>Faites glisser les lignes pour changer l'ordre (plusieurs bannières au même emplacement s'affichent dans cet ordre).<?php endif; ?></p>

<?php if ($sortable): ?>
<form method="post" action="<?= e(url('/admin/site-banners/reorder')) ?>" data-pr-order>
  <?= csrf_field() ?><input type="hidden" name="ids" value="">
</form>
<?php endif; ?>
<div class="table-scroll">
<table class="table cr-table sb-table">
  <thead><tr><?php if ($sortable): ?><th class="ly-grip" aria-label="Ordre"></th><?php endif; ?><th class="num">N°</th><th>Active</th><th>Bannière</th><th>Statut et dates</th>
    <th>Emplacement</th><th>Pages</th><th class="num">Vues</th><th class="num">Clics</th><th class="num">CTR</th><th></th></tr></thead>
  <tbody <?= $sortable ? 'data-pr-list' : '' ?>>
  <?php foreach ($list as $b): $s = $stats[$b['id']] ?? ['views' => 0, 'clicks' => 0, 'ctr' => null]; $st = SiteBanners::status($b); ?>
    <tr <?= $sortable ? 'draggable="true"' : '' ?> data-row data-id="<?= (int) $b['id'] ?>" class="<?= $st === 'live' ? '' : 'dim-soft' ?>">
      <?php if ($sortable): ?><td class="ly-grip"><span class="ly-handle" title="Faire glisser pour changer l'ordre"><?= admin_icon('grip-vertical') ?></span></td><?php endif; ?>
      <td class="num muted">#<?= (int) $b['id'] ?></td>
      <td>
        <form method="post" action="<?= e(url('/admin/site-banners/toggle')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
          <label class="toggle toggle-sm"><input type="checkbox" role="switch" data-autosubmit <?= $b['active'] ? 'checked' : '' ?> aria-label="Activer « <?= e($b['name']) ?> »"><span class="toggle-track" aria-hidden="true"><span class="toggle-thumb"></span></span></label>
        </form>
      </td>
      <td class="bn-cell">
        <?php if ($b['mode'] === 'visual' && $b['image_desktop'] !== ''): ?><img class="bn-thumb" src="<?= e($b['image_desktop']) ?>" alt="" loading="lazy"><?php else: ?><span class="bn-code">HTML</span><?php endif; ?>
        <span><a href="<?= e(url('/admin/site-banners/edit', ['id' => $b['id']])) ?>"><strong><?= e($b['name']) ?></strong></a>
          <br><small class="muted"><?= e($devices[$b['device']]) ?> · lien <?= $b['link_target'] === '_blank' ? 'nouvel onglet' : 'même onglet' ?><?= $b['css_class'] !== '' ? ' · <code>.' . e(str_replace(' ', ' .', $b['css_class'])) . '</code>' : '' ?><?= $b['custom_css'] !== '' ? ' · CSS' : '' ?></small></span>
      </td>
      <td class="nowrap"><span class="badge <?= $badges[$st] ?>"><?= e(SiteBanners::STATUSES[$st]) ?></span><br><small class="muted"><?= e(SiteBanners::describePeriod($b)) ?></small></td>
      <td><?php if (isset($slotNames[$b['slot_id']])): ?><strong><?= e($slotNames[$b['slot_id']]) ?></strong><br><small class="muted" title="<?= e($b['selector']) ?>"><?= e(SiteBanners::INSERTS[$b['insert_mode']]) ?></small>
        <?php else: ?><code class="sb-sel"><?= e($b['selector']) ?></code><br><small class="muted"><?= e(SiteBanners::INSERTS[$b['insert_mode']]) ?></small><?php endif; ?></td>
      <td>
        <?php if ($b['pages'] !== 'custom'): ?><span class="muted">Toutes les pages</span><?php else: ?>
          <div class="chips"><?php if ($b['home']): ?><span class="chip">Accueil</span><?php endif; ?><?php foreach ($b['urls'] as $u): ?><span class="chip"><span class="muted"><?= e(PageRules::URL_OPS[$u['match']] ?? $u['match']) ?></span> <?= e($u['text']) ?></span><?php endforeach; ?></div>
        <?php endif; ?>
        <?php if ($b['exclude_urls']): ?><small class="muted pp-except">sauf <?= e(implode(', ', array_column($b['exclude_urls'], 'text'))) ?></small><?php endif; ?>
      </td>
      <td class="num"><?= fmt_n($s['views']) ?></td>
      <td class="num"><?= fmt_n($s['clicks']) ?></td>
      <td class="num"><?= $s['ctr'] === null ? '—' : fmt_n($s['ctr'], 1) . ' %' ?></td>
      <td class="actions">
        <a class="btn btn-sm btn-light" href="<?= e(url('/admin/site-banners/edit', ['id' => $b['id']])) ?>">Modifier</a>
        <form method="post" action="<?= e(url('/admin/site-banners/duplicate')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
          <button class="btn btn-sm btn-light" title="Créer une copie désactivée"><?= admin_icon('copy') ?> Dupliquer</button></form>
        <form method="post" action="<?= e(url('/admin/site-banners/delete')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
          <button class="btn btn-sm btn-danger" data-confirm="Supprimer la bannière « <?= e($b['name']) ?> » et ses statistiques ?">Supprimer</button></form>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$list): ?><tr><td colspan="<?= $sortable ? 11 : 10 ?>" class="muted">
    <?= $q !== '' || $status !== '' ? 'Aucune bannière ne correspond à ce filtre.' : 'Aucune bannière du site. Exemple : « Soldes d\'hiver » en haut du bloc <code>#maincontent</code> de la page d\'accueil, du 7 au 31 janvier.' ?>
  </td></tr><?php endif; ?>
  </tbody>
</table>
</div>
<p class="muted small">Une modification est visible sur le site d'ici quelques minutes (configuration gardée en cache par les navigateurs). Pour tester : le favori « Tester DeepFind »
  (Paramètres › Intégration) affiche les bannières sans compter les vues ni les clics.</p>
<?php if ($sortable): ?><script src="<?= e(asset('/assets/page-rules.js')) ?>"></script><?php endif; ?>
