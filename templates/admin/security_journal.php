<?php /** @var int $days @var string $reason @var array $reasons @var array $stats @var array $events @var array $blocks */ ?>
<p class="muted">Alertes des contrôles de sécurité (au plus une ligne par IP, motif et minute) et blocages d'IP. Les IP sont masquées ; l'empreinte permet de suivre une même IP.</p>
<form method="get" action="<?= e(url('/admin/security/journal')) ?>" class="card form inline">
  <label>Période <select name="days" data-autosubmit><?php foreach ([1 => '24 h', 7 => '7 jours', 30 => '30 jours'] as $d => $l): ?><option value="<?= $d ?>" <?= $days === $d ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
  <label>Motif <select name="reason" data-autosubmit><option value="">Tous</option><?php foreach ($reasons as $k => $l): ?><option value="<?= e($k) ?>" <?= $reason === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
</form>

<div class="cards">
  <?php foreach ($stats as $s): ?><div class="card kpi"><div class="kpi-label"><?= e($reasons[$s['reason']] ?? $s['reason']) ?></div><div class="kpi-value"><?= fmt_n($s['n']) ?></div><div class="muted small"><?= fmt_n($s['ips']) ?> IP</div></div><?php endforeach; ?>
  <?php if (!$stats): ?><div class="card muted">Aucune alerte sur la période.</div><?php endif; ?>
</div>

<h2>Alertes</h2>
<table class="table compact" data-journal>
  <thead><tr><th>Date</th><th>IP</th><th>Motif</th><th>User-agent</th></tr></thead>
  <tbody>
  <?php foreach ($events as $ev): ?>
    <tr><td><?= fmt_dt($ev['created_at']) ?></td><td title="<?= e($ev['ip_hash']) ?>"><?= e($ev['ip_masked']) ?></td><td><?= e($reasons[$ev['reason']] ?? $ev['reason']) ?></td><td class="ellipsis"><?= e($ev['user_agent']) ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$events): ?><tr><td colspan="4" class="muted">Aucune alerte.</td></tr><?php endif; ?>
  </tbody>
</table>

<h2>Blocages d'IP sur la période</h2>
<table class="table compact">
  <thead><tr><th>Date</th><th>IP</th><th>Type</th><th>Motif</th><th>Jusqu'au</th></tr></thead>
  <tbody>
  <?php foreach ($blocks as $b): $over = $b['blocked_until'] !== null && strtotime($b['blocked_until']) <= time(); ?>
    <tr><td><?= fmt_dt($b['created_at']) ?></td><td title="<?= e($b['ip_hash']) ?>"><?= e($b['ip_masked'] ?: '—') ?></td><td><?= badge($b['source']) ?></td><td><?= e($b['reason']) ?></td>
      <td><?= $b['blocked_until'] ? fmt_dt($b['blocked_until']) . ($over ? ' <span class="muted">(terminé)</span>' : '') : 'Définitif' ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$blocks): ?><tr><td colspan="5" class="muted">Aucun blocage sur la période.</td></tr><?php endif; ?>
  </tbody>
</table>
<p class="muted small">Les plages bloquées ne sont pas listées ici : voir <a href="<?= e(url('/admin/security/ips')) ?>">IP &amp; plages bloquées</a> (requêtes refusées du jour). Les alertes sont supprimées avec les journaux, après la durée de conservation.</p>
