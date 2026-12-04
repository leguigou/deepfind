<?php $reasons = \DeepFind\Admin\SecurityController::REASONS; ?>
<div class="cards">
  <?php foreach ($thresholds as $l => $v): ?><div class="card kpi"><div class="kpi-label"><?= e($l) ?></div><div class="kpi-value"><?= fmt_n($v) ?></div></div><?php endforeach; ?>
</div>
<p class="muted">Au-delà d'une limite : réponse 429 (le widget patiente). Après plusieurs minutes de dépassement, ou en cas de rafale massive : blocage automatique (403).
  <?php if ($activeBlocks > 0): ?><a href="<?= e(url('/admin/security/ips')) ?>"><?= fmt_n($activeBlocks) ?> IP ou plage(s) bloquée(s) en ce moment</a>.<?php else: ?>Aucune IP bloquée en ce moment.<?php endif; ?>
  Historique : <a href="<?= e(url('/admin/security/journal')) ?>">Journal de sécurité</a>.</p>

<details class="card" id="limites">
  <summary><strong>Modifier les limites et les robots refusés</strong> <span class="muted">— communs à tous les projets</span></summary>
  <?php $action = '/admin/bots/settings'; include __DIR__ . '/_settings_form.php'; ?>
</details>

<form method="post" action="<?= e(url('/admin/bots/display')) ?>" class="card form" id="visiteur-bloque">
  <?= csrf_field() ?>
  <h3>Visiteur bloqué : que voit-il sur le site ?</h3>
  <p class="muted small">IP ou plage bloquée, robot reconnu, appel hors widget refusé. Les ralentissements temporaires (trop de recherches en peu de temps) affichent toujours le texte « patientez ».</p>
  <label class="radio-line"><input type="radio" name="blocked_display" value="message" <?= $blockedDisplay === 'message' ? 'checked' : '' ?>> <strong>Afficher un message</strong> (par défaut)
    <br><small class="muted">La fenêtre DeepFind s'ouvre et affiche le message ci-dessous à la place des résultats.</small></label>
  <label class="radio-line"><input type="radio" name="blocked_display" value="native" <?= $blockedDisplay === 'native' ? 'checked' : '' ?>> <strong>Retirer le widget</strong>
    <br><small class="muted">DeepFind se retire : la recherche d'origine du site fonctionne comme sans DeepFind, jusqu'à la fin du blocage (1 h au plus, puis nouvel essai).</small></label>
  <label>Message (<?= e(strtoupper($lang)) ?>, projet en cours) <input name="blocked_text" maxlength="300" value="<?= e($blockedText) ?>" placeholder="<?= e($blockedDefault) ?>"></label>
  <p class="muted small">Vide = texte par défaut : « <?= e($blockedDefault) ?> ». Aussi modifiable dans <a href="<?= e(url('/admin/variables')) ?>">Paramètres › Variables</a> (textes du widget).</p>
  <button class="btn">Enregistrer</button>
</form>

<div class="card">
  <h3>Alertes sur la période</h3>
  <table class="table compact"><thead><tr><th>Motif</th><th class="num">Alertes</th><th class="num">IP distinctes</th></tr></thead><tbody>
  <?php foreach ($eventStats as $s): ?><tr><td><?= e($reasons[$s['reason']] ?? $s['reason']) ?></td><td class="num"><?= fmt_n($s['n']) ?></td><td class="num"><?= fmt_n($s['ips']) ?></td></tr><?php endforeach; ?>
  <?php if (!$eventStats): ?><tr><td colspan="3" class="muted">Aucune alerte.</td></tr><?php endif; ?>
  </tbody></table>
</div>

<h2>IP les plus actives
  <?php foreach ([1 => '1 h', 6 => '6 h', 24 => '24 h', 168 => '7 j'] as $h => $l): ?>
    <a class="btn btn-sm <?= $hours === $h ? '' : 'btn-light' ?>" href="<?= e(url('/admin/bots', ['hours' => $h])) ?>"><?= $l ?></a>
  <?php endforeach; ?>
</h2>
<p class="muted">Indices de robot : beaucoup de recherches, peu de requêtes distinctes (ou au contraire des milliers de requêtes différentes), activité continue, user-agent inhabituel.</p>
<table class="table compact">
  <thead><tr><th>IP</th><th class="num">Recherches</th><th class="num">Distinctes</th><th class="num">Alertes</th><th>Première</th><th>Dernière</th><th>User-agent</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($top as $t): ?>
    <tr>
      <td><a href="<?= e(url('/admin/logs', ['ip' => $t['ip_hash'], 'days' => 7, 'all' => 1])) ?>" title="<?= e($t['ip_hash']) ?>"><?= e($t['ip_masked']) ?></a></td>
      <td class="num"><?= fmt_n($t['n']) ?></td><td class="num"><?= fmt_n($t['uniq']) ?></td>
      <td class="num <?= $t['events'] ? 'ko' : '' ?>"><?= fmt_n($t['events']) ?></td>
      <td><?= fmt_dt($t['first_at']) ?></td><td><?= fmt_dt($t['last_at']) ?></td><td class="ellipsis"><?= e($t['ua']) ?></td>
      <td class="actions"><?php if ($t['blocked']): ?><span class="badge badge-ko">bloquée</span><?php else: ?>
        <form method="post" action="<?= e(url('/admin/bots/block')) ?>"><?= csrf_field() ?><input type="hidden" name="ip_hash" value="<?= e($t['ip_hash']) ?>"><input type="hidden" name="minutes" value="1440"><input type="hidden" name="back" value="/admin/bots"><input type="hidden" name="reason" value="Bloquée depuis le classement des IP">
          <button class="btn btn-sm btn-danger" data-confirm="Bloquer cette IP 24 h ?">Bloquer 24 h</button></form><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$top): ?><tr><td colspan="8" class="muted">Pas de données.</td></tr><?php endif; ?>
  </tbody>
</table>

<?php if ($repeated): ?>
<h2>Requêtes répétées par une même IP (≥ 20 fois)</h2>
<table class="table compact"><thead><tr><th>IP</th><th>Requête</th><th class="num">Fois</th></tr></thead><tbody>
<?php foreach ($repeated as $r): ?><tr><td title="<?= e($r['ip_hash']) ?>"><?= e($r['ip_masked']) ?></td><td><?= e($r['query_norm']) ?></td><td class="num"><?= fmt_n($r['n']) ?></td></tr><?php endforeach; ?>
</tbody></table>
<?php endif; ?>
