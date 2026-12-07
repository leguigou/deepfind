<?php
/** Formulaire de paramètres (Paramètres, Sécurité › Robots & limites). @var array $groups @var array $values @var string|null $action */
use DeepFind\Settings;

$short = static fn (string $s): string => mb_strlen($s) > 60 ? mb_substr($s, 0, 60) . '…' : $s;
// Champs longs (texte libre sur toute la largeur) et unités affichées à côté des champs numériques
$long = ['bad_user_agents', 'ip_allowlist'];
$units = [
    'rate_per_minute' => 'req./min', 'rate_per_hour' => 'req./h', 'same_query_per_minute' => 'req./min', 'burst_multiplier' => '×',
    'violations_before_block' => 'min', 'block_minutes' => 'min', 'posts_limit' => 'articles', 'max_limit' => 'produits',
    'cache_ttl' => 's', 'facet_values_limit' => 'valeurs', 'log_retention_days' => 'jours', 'max_drop_percent' => '%', 'import_archive_days' => 'jours', 'free_shipping_threshold' => '€ TTC',
];
// Paramètres communs à tous les projets (Production, Test…) : signalés, sauf si tout le formulaire l'est (Robots & limites)
$allNames = array_merge(...array_values($groups));
$globalNames = array_values(array_intersect($allNames, \DeepFind\Migrations::GLOBAL_SETTINGS));
$markGlobal = count($globalNames) < count($allNames);
$globalBadge = static fn (string $n): string => $markGlobal && in_array($n, $globalNames, true)
    ? ' <span class="badge badge-info st-global" title="Même valeur pour tous les projets : la modifier ici la change aussi dans les autres projets">Tous les projets</span>' : '';
?>
<form method="post" action="<?= e(url($action ?? '/admin/settings/save')) ?>" class="form st<?= isset($stLayout) ? ' ' . e($stLayout) : '' ?>">
  <?= csrf_field() ?>
  <?php foreach ($groups as $group => $names): ?>
    <section class="card st-card<?= count($names) > 3 ? ' st-wide' : '' ?>">
      <h2 class="st-title"><?= e($group) ?></h2>
      <?php if (isset($groupNotes[$group])): ?><p class="muted small st-note"><?= $groupNotes[$group] ?></p><?php endif; ?>
      <div class="st-rows">
      <?php foreach ($names as $n):
          if ($n === 'widget_enter_action') { include __DIR__ . '/_enter_setting.php'; continue; }
          if ($n === 'widget_focus_queries') { include __DIR__ . '/_focus_setting.php'; continue; }
          $id = 'st-' . $n;
          $label = Settings::LABELS[$n] ?? $n;
          $default = Settings::DEFAULTS[$n] ?? '';
          $bool = in_array($n, Settings::BOOLEANS, true); ?>
        <?php if ($bool): $on = ($values[$n] ?? $default) === '1'; ?>
          <div class="st-row">
            <div class="st-text"><label for="<?= e($id) ?>"><?= e($label) ?><?= $globalBadge($n) ?></label>
              <small class="muted"><?= isset(Settings::HELP[$n]) ? e(Settings::HELP[$n]) . ' ' : '' ?>Par défaut : <?= $default === '1' ? 'activé' : 'désactivé' ?>.</small></div>
            <div class="st-ctrl">
              <input type="hidden" name="<?= e($n) ?>" value="0">
              <label class="toggle"><input type="checkbox" role="switch" id="<?= e($id) ?>" name="<?= e($n) ?>" value="1" <?= $on ? 'checked' : '' ?>><span class="toggle-track" aria-hidden="true"><span class="toggle-thumb"></span></span></label>
            </div>
          </div>
        <?php elseif (in_array($n, $long, true)): ?>
          <div class="st-row st-row-long">
            <div class="st-text"><label for="<?= e($id) ?>"><?= e($label) ?><?= $globalBadge($n) ?></label>
              <small class="muted">Défaut : <?= e($default === '' ? '(vide)' : $short($default)) ?></small></div>
            <textarea id="<?= e($id) ?>" name="<?= e($n) ?>" rows="2" class="code"><?= e($values[$n] ?? '') ?></textarea>
          </div>
        <?php else: ?>
          <div class="st-row">
            <div class="st-text"><label for="<?= e($id) ?>"><?= e($label) ?><?= $globalBadge($n) ?></label>
              <small class="muted"><?= isset(Settings::HELP[$n]) ? e(Settings::HELP[$n]) . ' ' : '' ?>Défaut : <?= e($default === '' ? '(vide)' : $default . (isset($units[$n]) ? ' ' . $units[$n] : '')) ?>.</small></div>
            <div class="st-ctrl">
              <input id="<?= e($id) ?>" name="<?= e($n) ?>" value="<?= e($values[$n] ?? '') ?>" inputmode="decimal" class="st-num" placeholder="<?= e($default) ?>">
              <?php if (isset($units[$n])): ?><span class="st-unit"><?= e($units[$n]) ?></span><?php endif; ?>
            </div>
          </div>
        <?php endif; ?>
      <?php endforeach; ?>
      </div>
    </section>
  <?php endforeach; ?>
  <div class="st-foot"><button class="btn">Enregistrer</button></div>
</form>
