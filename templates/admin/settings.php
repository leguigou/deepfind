<?php /** @var array $groups @var array $values */ ?>
<p class="muted">Les critères de classement (stock, marge, popularité…) se règlent dans <a href="<?= e(url('/admin/business-score')) ?>">Score métier</a>.
  Les limites anti-robots sont dans <a href="<?= e(url('/admin/bots')) ?>">Sécurité › Robots &amp; limites</a>.</p>
<?php $action = '/admin/settings/save'; include __DIR__ . '/_settings_form.php'; ?>
