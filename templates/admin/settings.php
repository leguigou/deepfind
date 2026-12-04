<?php /** @var array $groups @var array $values */ ?>
<p class="muted">Les critères de classement (stock, marge, popularité…) se règlent dans <a href="<?= e(url('/admin/business-score')) ?>">Score métier</a>.
  Barre de recherche (clic dans le champ vide, touche Entrée, « Tout voir »…) et réglages des résultats : <a href="<?= e(url('/admin/search-engine')) ?>">Moteur de recherche</a>.
  Les limites anti-robots sont dans <a href="<?= e(url('/admin/bots')) ?>">Sécurité › Robots &amp; limites</a>.</p>
<p class="muted">Ces paramètres concernent le projet « <?= e(\DeepFind\Project::current()['name']) ?> », sauf ceux marqués <span class="badge badge-info">Tous les projets</span> (une seule valeur pour Production, Test…).</p>
<?php $action = '/admin/settings/save'; include __DIR__ . '/_settings_form.php'; ?>
