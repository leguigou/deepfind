<?php
use DeepFind\Features;

$projectOn = \DeepFind\Project::isActive();
$icons = ['search' => 'search', 'search_banners' => 'speakerphone', 'labels' => 'label', 'site_banners' => 'photo',
    'carousels' => 'carousel', 'popins' => 'app-window', 'push' => 'bell'];
$states = [];
foreach (Features::LIST as $k => $_) {
    $states[$k] = \DeepFind\Settings::get('feature_' . $k) !== '0';
}
$offNames = [];
foreach ($states as $k => $on) {
    if (!$on) {
        $offNames[] = Features::LIST[$k][0];
    }
}
$total = count($states);
?>
<p class="muted sw-intro">Coupez une fonction en urgence (problème d'affichage, mauvaise bannière, lenteur…) sans toucher aux autres ni à leurs réglages :
  en la rallumant, tout revient comme avant. Propre au projet « <?= e(\DeepFind\Project::current()['name']) ?> ».</p>

<?php if (!$projectOn): ?>
  <div class="sw-summary sw-summary-off">
    <span class="sw-summary-ico" aria-hidden="true"><?= admin_icon('ban') ?></span>
    <div><strong>Projet désactivé</strong>
      <span>DeepFind n'apparaît pas du tout sur le site, quels que soient les interrupteurs ci-dessous.
        <a href="<?= e(url('/admin/projects')) ?>">Paramètres › Projets</a></span></div>
  </div>
<?php elseif ($offNames === []): ?>
  <div class="sw-summary sw-summary-ok">
    <span class="sw-summary-ico" aria-hidden="true"><?= admin_icon('circle-check') ?></span>
    <div><strong>Tout est en marche</strong>
      <span><?= $total ?> fonctions sur <?= $total ?> actives sur le site.</span></div>
  </div>
<?php else: ?>
  <div class="sw-summary sw-summary-off">
    <span class="sw-summary-ico" aria-hidden="true"><?= admin_icon('ban') ?></span>
    <div><strong><?= count($offNames) ?> fonction<?= count($offNames) > 1 ? 's coupées' : ' coupée' ?> sur <?= $total ?></strong>
      <span><?= e(implode(', ', $offNames)) ?>. Rallumez-la<?= count($offNames) > 1 ? 's' : '' ?> ci-dessous une fois le problème réglé.</span></div>
  </div>
<?php endif; ?>

<div class="sw-grid">
<?php foreach (Features::LIST as $k => [$title, $effect]): $on = $states[$k]; ?>
  <form method="post" action="<?= e(url('/admin/switches/toggle')) ?>" class="sw-card<?= $on ? '' : ' sw-off' ?>">
    <?= csrf_field() ?><input type="hidden" name="feature" value="<?= e($k) ?>"><input type="hidden" name="on" value="<?= $on ? '0' : '1' ?>">
    <div class="sw-head">
      <span class="sw-ico" aria-hidden="true"><?= admin_icon($icons[$k] ?? 'adjustments') ?></span>
      <div class="sw-title">
        <strong><?= e($title) ?></strong>
        <span class="sw-state"><span class="sw-dot" aria-hidden="true"></span><?= $on ? 'En marche' : 'Coupé' ?></span>
      </div>
      <button class="sw-switch" role="switch" aria-checked="<?= $on ? 'true' : 'false' ?>"
        aria-label="<?= e(($on ? 'Couper « ' : 'Rallumer « ') . $title . ' »') ?>" title="<?= $on ? 'Couper' : 'Rallumer' ?>"
        <?php if ($on): ?>data-confirm="Couper « <?= e($title) ?> » sur le site ?"<?php endif; ?>>
        <span class="sw-track"><span class="sw-thumb"></span></span>
        <span class="sw-label"><?= $on ? 'Couper' : 'Rallumer' ?></span>
      </button>
    </div>
    <p class="sw-effect"><span><?= $on ? 'Si coupé' : 'Effet actuel' ?></span><?= e($effect) ?></p>
  </form>
<?php endforeach; ?>
</div>

<div class="sw-foot">
  <span aria-hidden="true"><?= admin_icon('history') ?></span>
  <p><strong>Délai :</strong> les nouveaux visiteurs voient le changement tout de suite ; ceux qui naviguent déjà, en 1 minute au plus (à la page suivante).
    Les fonctions coupées sont rappelées sur le tableau de bord. Pour tout couper d'un coup :
    <a href="<?= e(url('/admin/projects')) ?>">Paramètres › Projets</a> (interrupteur du projet).
    Procédure complète : aide, « Couper une fonction en urgence ».</p>
</div>
