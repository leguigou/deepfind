<?php
use DeepFind\Search\Relevance;
$w = static fn (string $k) => e($values[$k] ?? '');
$pending = $weightsChangedAt !== '' && ($lastFull === '' || $lastFull < $weightsChangedAt);
$toggle = static function (string $name, bool $on, string $title, string $help): void { ?>
    <label class="toggle toggle-block">
      <input type="checkbox" role="switch" name="<?= e($name) ?>" value="1" <?= $on ? 'checked' : '' ?>>
      <span class="toggle-track" aria-hidden="true"><span class="toggle-thumb"></span></span>
      <span class="toggle-text"><strong><?= e($title) ?></strong><small class="muted"><?= e($help) ?></small></span>
    </label>
<?php };
$radios = static function (string $name, array $options, string $current): void {
    foreach ($options as $k => [$label, $help]): ?>
      <label class="choice">
        <input type="radio" name="<?= e($name) ?>" value="<?= e($k) ?>" <?= $current === $k ? 'checked' : '' ?>>
        <span class="choice-text"><strong><?= e($label) ?></strong><small class="muted"><?= e($help) ?></small></span>
      </label>
    <?php endforeach;
};
?>
<?php $focus = 'business'; include __DIR__ . '/_ranking_explain.php'; ?>

<form method="post" action="<?= e(url('/admin/business-score/save')) ?>" class="form has-fixed-actions">
  <?= csrf_field() ?>

  <h2>1. Ce que vous voulez mettre en avant</h2>
  <?php if ($pending): ?><div class="flash flash-warn">Des poids ont été modifiés le <?= fmt_dt($weightsChangedAt) ?> mais les scores n'ont pas encore été recalculés.</div><?php endif; ?>
  <p class="muted">Score = stock × poids + marge (0 à 1) × poids + popularité (0 à 1) × poids + clics (0 à 1) × poids + nouveauté × poids + boost (-10 à +10) × poids.
    Mettez 0 pour ignorer un critère. Pour mettre en avant des produits, utilisez les <a href="<?= e(url('/admin/boost-rules')) ?>">règles de boost</a>.</p>
  <div class="card grid4 weights">
    <label>En stock <input name="w_stock" value="<?= $w('w_stock') ?>" inputmode="decimal"><small class="muted">points si le produit est en stock</small></label>
    <label>Rentabilité <input name="w_margin" value="<?= $w('w_margin') ?>" inputmode="decimal"><small class="muted">× taux de marge (0,40 → 40 % du poids)</small></label>
    <label>Popularité (ventes) <input name="w_popularity" value="<?= $w('w_popularity') ?>" inputmode="decimal"><small class="muted">× ventes 30 j du flux (échelle logarithmique)</small></label>
    <label>Clics dans la recherche <input name="w_clicks" value="<?= $w('w_clicks') ?>" inputmode="decimal"><small class="muted">× clics 30 j sur le produit depuis le widget</small></label>
    <label>Nouveauté <input name="w_new" value="<?= $w('w_new') ?>" inputmode="decimal"><small class="muted">points si créé il y a moins de N jours</small></label>
    <label>Boost (par niveau) <input name="w_manual_boost" value="<?= $w('w_manual_boost') ?>" inputmode="decimal"><small class="muted">× boost du flux + boost de l'extranet</small></label>
    <label>Ventes 30 j = popularité max. <input name="popularity_ref" value="<?= $w('popularity_ref') ?>" inputmode="decimal"><small class="muted">au-delà, plafonnée à 1</small></label>
    <label>Clics 30 j = max. <input name="clicks_ref" value="<?= $w('clicks_ref') ?>" inputmode="decimal"><small class="muted">au-delà, plafonnés à 1</small></label>
    <label>« Nouveau » pendant (jours) <input name="new_days" value="<?= $w('new_days') ?>" inputmode="numeric"><small class="muted">aussi le badge « Nouveau » du widget</small></label>
  </div>
  <div class="card">
    <?php $toggle('scores_nightly', ($values['scores_nightly'] ?? '1') === '1', 'Recalcul automatique des scores chaque nuit (4 h 30)',
        'Prend en compte les clics des 30 derniers jours, les boosts datés et les poids modifiés, sans retélécharger les flux.'); ?>
  </div>

  <h2>2. Importance du score métier face à la pertinence</h2>
  <div class="card">
    <?php $radios('biz_importance', Relevance::IMPORTANCE, $importance); ?>
    <?php $toggle('out_of_stock_last', ($values['out_of_stock_last'] ?? '1') === '1', 'Ruptures en fin de liste',
        'À pertinence égale (mêmes mots trouvés), les produits en stock passent toujours devant.'); ?>
    <p class="muted small">Appliqué immédiatement.</p>
  </div>

  <div class="fixed-actions sticky-actions actions-end">
    <?php if ($sources): ?>
    <button class="btn btn-light" name="reindex" value="1">Enregistrer et recalculer les scores</button>
    <?php endif; ?>
    <button class="btn">Enregistrer</button>
  </div>
</form>
