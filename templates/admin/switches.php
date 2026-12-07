<?php
use DeepFind\Features;

$projectOn = \DeepFind\Project::isActive();
?>
<p class="muted">Coupez une fonction en urgence (problème d'affichage, mauvaise bannière, lenteur…) sans toucher aux autres ni à leurs réglages :
  en la rallumant, tout revient comme avant. Propre au projet « <?= e(\DeepFind\Project::current()['name']) ?> ».
  Pour tout couper d'un coup : <a href="<?= e(url('/admin/projects')) ?>">Paramètres › Projets</a> (interrupteur du projet).</p>

<?php if (!$projectOn): ?>
  <div class="flash flash-warn">Le projet est désactivé : DeepFind n'apparaît pas du tout sur le site, quels que soient les interrupteurs ci-dessous.</div>
<?php endif; ?>

<div class="sw-list">
<?php foreach (Features::LIST as $k => [$title, $effect]): $on = \DeepFind\Settings::get('feature_' . $k) !== '0'; ?>
  <form method="post" action="<?= e(url('/admin/switches/toggle')) ?>" class="card sw-item<?= $on ? '' : ' sw-off' ?>">
    <?= csrf_field() ?><input type="hidden" name="feature" value="<?= e($k) ?>"><input type="hidden" name="on" value="<?= $on ? '0' : '1' ?>">
    <div class="sw-text">
      <strong><?= e($title) ?></strong> <?= $on ? '<span class="badge badge-ok">en marche</span>' : '<span class="badge badge-ko">coupé</span>' ?>
      <small class="muted">Si coupé : <?= e($effect) ?></small>
    </div>
    <?php if ($on): ?>
      <button class="btn btn-danger" data-confirm="Couper « <?= e($title) ?> » sur le site ?">Couper</button>
    <?php else: ?>
      <button class="btn">Rallumer</button>
    <?php endif; ?>
  </form>
<?php endforeach; ?>
</div>
<p class="muted small">Délai : les nouveaux visiteurs voient le changement tout de suite ; ceux qui naviguent déjà, en 1 minute au plus (à la page suivante).
  Les fonctions coupées sont rappelées sur le tableau de bord. Procédure complète : aide, « Couper une fonction en urgence ».</p>
