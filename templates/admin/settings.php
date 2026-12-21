<?php /** @var array $groups @var array $values */
$links = [
    ['/admin/search-engine', 'search', 'Moteur de recherche', 'Champ vide, touche Entrée, résultats'],
    ['/admin/business-score', 'scale', 'Score métier', 'Stock, marge, popularité'],
    ['/admin/bots', 'robot-face', 'Robots & limites', 'Anti-robots, blocages'],
    ['/admin/security/alerts', 'mail', 'Alertes e-mail', 'Imports, sécurité'],
    ['/admin/settings/audience', 'users', 'Mesure d\'audience', 'Parcours, consentement cookies'],
];
$groupNotes = [
    'Imports du catalogue' => 'Être prévenu par e-mail d\'un import bloqué ou de produits désactivés en masse : <a href="' . e(url('/admin/security/alerts')) . '">Sécurité › Alertes e-mail</a>.',
];
?>
<p class="muted">Réglages généraux du projet « <?= e(\DeepFind\Project::current()['name']) ?> ». Les valeurs marquées <span class="badge badge-info">Tous les projets</span> sont communes à Production, Test…</p>
<nav class="st-links" aria-label="Autres réglages">
  <?php foreach ($links as [$href, $icon, $title, $sub]): ?>
    <a class="st-link" href="<?= e(url($href)) ?>"><?= admin_icon($icon) ?><span><strong><?= e($title) ?></strong><small class="muted"><?= e($sub) ?></small></span></a>
  <?php endforeach; ?>
</nav>
<?php $action = '/admin/settings/save'; $stLayout = 'st-trio'; include __DIR__ . '/_settings_form.php'; ?>
