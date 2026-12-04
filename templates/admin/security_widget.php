<?php /** @var string $mode @var array $today @var array $yesterday @var string $store */
$labels = ['valid' => 'Avec jeton valable', 'missing' => 'Sans jeton', 'invalid' => 'Jeton faux ou expiré', 'no_origin' => 'Sans provenance (ni Origin ni Referer)'];
$modes = [
    'off' => ['Désactivé', 'Aucun contrôle, rien n\'est compté.'],
    'observe' => ['Observation (recommandé pour commencer)', 'Les appels sont comptés ci-dessous, aucun n\'est refusé. Laissez tourner quelques jours pour voir la part d\'appels hors widget.'],
    'block' => ['Blocage', 'Les appels sans jeton valable sont refusés (403). À activer quand les compteurs « sans jeton » ne viennent plus de vrais visiteurs (ancien widget en cache, intégrations maison).'],
];
$total = array_sum(array_intersect_key($today, ['valid' => 1, 'missing' => 1, 'invalid' => 1])); ?>
<p class="muted">Vérifie que les appels à l'API (recherche, carrousels, statistiques) viennent bien du widget chargé sur le site.
  En s'ouvrant, le widget reçoit avec sa configuration un <strong>jeton signé</strong>, valable 24 h, qu'il renvoie dans chaque appel.
  Un robot qui interroge directement la recherche, sans passer par le site, n'a pas ce jeton. Commun à tous les projets.</p>

<form method="post" action="<?= e(url('/admin/security/widget')) ?>" class="card form" data-widget-check>
  <?= csrf_field() ?>
  <h3>Mode</h3>
  <?php foreach ($modes as $k => [$l, $help]): ?>
    <label class="radio-line"><input type="radio" name="widget_check" value="<?= e($k) ?>" <?= $mode === $k ? 'checked' : '' ?>> <strong><?= e($l) ?></strong>
      <br><small class="muted"><?= e($help) ?></small></label>
  <?php endforeach; ?>
  <button class="btn">Enregistrer</button>
</form>

<h2>Appels comptés</h2>
<table class="table compact" data-widget-counters>
  <thead><tr><th>Appels</th><th class="num">Aujourd'hui</th><th class="num">Hier</th></tr></thead>
  <tbody>
  <?php foreach ($labels as $k => $l): ?>
    <tr><td><?= e($l) ?></td><td class="num"><?= fmt_n($today[$k]) ?><?php if ($k !== 'no_origin' && $total > 0): ?> <span class="muted">(<?= round($today[$k] * 100 / $total) ?> %)</span><?php endif; ?></td><td class="num"><?= fmt_n($yesterday[$k]) ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table>
<p class="muted small">Compteurs en mémoire (<?= e($store) ?>) : aucune écriture en base par appel. Ils repartent de zéro si le cache est vidé ou le serveur redémarré.
  La configuration elle-même (qui délivre le jeton) n'est pas comptée. Mode « désactivé » : rien n'est compté.</p>

<div class="card">
  <h3>Ce que ce contrôle fait, et ne fait pas</h3>
  <ul>
    <li>Il écarte les robots simples qui appellent l'API de recherche directement (scripts, aspirateurs de catalogue).</li>
    <li>Il ne lit <strong>rien sur l'appareil</strong> du visiteur et ne dépose aucun cookie.</li>
    <li>Un robot plus élaboré peut imiter le widget (lire la configuration puis réutiliser le jeton) : il reste soumis aux
      <a href="<?= e(url('/admin/bots')) ?>">limites de vitesse</a> et aux <a href="<?= e(url('/admin/security/ips')) ?>">blocages d'IP</a>.</li>
    <li>La provenance (domaines autorisés de la clé, dans <a href="<?= e(url('/admin/keys')) ?>">Clés</a>) reste vérifiée en plus.</li>
  </ul>
</div>
