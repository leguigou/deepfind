<?php /** Paramètres › Moteur de recherche. @var array $groups @var array $values */ ?>
<p class="muted">Comportement de la barre de recherche du site et réglages des résultats, pour le projet « <?= e(\DeepFind\Project::current()['name']) ?> ».
  Le classement se règle dans <a href="<?= e(url('/admin/relevance')) ?>">Pertinence</a>, <a href="<?= e(url('/admin/business-score')) ?>">Score métier</a>
  et <a href="<?= e(url('/admin/boost-rules')) ?>">Règles de boost</a> ; l'apparence de la fenêtre dans <a href="<?= e(url('/admin/integration')) ?>">Intégration</a>.</p>
<?php $action = '/admin/search-engine/save'; $stLayout = 'st-stack'; include __DIR__ . '/_settings_form.php'; ?>
