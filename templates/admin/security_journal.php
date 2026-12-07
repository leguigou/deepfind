<?php
/** @var int $days @var string $reason @var string $ip @var array $reasons @var array $stats @var int $total @var int $totalIps
 *  @var array $robots @var array $origins @var array $timeline @var array $events @var array $blocks @var bool $blockUa */
use DeepFind\Security\UserAgents;

// couleur du motif : robots / limites (avertissement), blocages et extranet (danger), appels hors widget (info)
$tone = static fn (string $r): string => match (true) {
    in_array($r, ['admin_login', 'admin_login_locked', 'admin_ip', 'ip_range'], true) => 'ko',
    $r === 'not_widget' => 'info',
    default => 'warn',
};
$q = static fn (array $over): string => url('/admin/security/journal') . '?' . http_build_query(array_filter($over + ['days' => $days, 'reason' => $reason, 'ip' => $ip], static fn ($v) => $v !== '' && $v !== null));
$max = max(1, ...array_map(static fn ($t) => $t['n'], $timeline));
?>
<p class="muted">Requêtes refusées par les contrôles de sécurité (au plus une ligne par IP, motif et minute) et blocages d'IP. Les IP sont masquées ; l'empreinte permet de suivre une même IP.</p>

<details class="card sj-explain">
  <summary><strong>Pourquoi des robots alors que le site n'est pas encore en production ?</strong></summary>
  <div class="sj-explain-body">
    <p>DeepFind est joignable sur Internet dès qu'il est installé : le site de recette, une page où le widget est chargé ou un lien partagé (messagerie, réseau social) suffisent pour que des robots passent. Les moteurs de recherche, les aperçus de liens (Meta, LinkedIn…), les outils SEO et les robots d'IA explorent le web en continu, de jour comme de nuit, sans attendre une mise en production.</p>
    <p>Une ligne « User-agent de robot » veut dire : le navigateur s'est présenté avec un nom qui contient un des mots refusés (colonne « Mot détecté »). La requête a été refusée, sans être comptée dans les statistiques de recherche. C'est le plus souvent un robot d'exploration ordinaire, pas une attaque : un pic soudain venant de quelques IP mérite en revanche un coup d'œil.</p>
    <p>Pour vérifier une ligne, cliquez sur son user-agent : il s'affiche en entier. Si un vrai visiteur était refusé par erreur, retirez le mot en cause dans <a href="<?= e(url('/admin/bots')) ?>">Robots &amp; limites</a>.</p>
  </div>
</details>

<form method="get" action="<?= e(url('/admin/security/journal')) ?>" class="sj-filters">
  <div class="seg" role="group" aria-label="Période">
    <?php foreach ([1 => '24 h', 7 => '7 jours', 30 => '30 jours'] as $d => $l): ?>
      <a class="seg-btn<?= $days === $d ? ' on' : '' ?>" href="<?= e($q(['days' => $d])) ?>"<?= $days === $d ? ' aria-current="true"' : '' ?>><?= $l ?></a>
    <?php endforeach; ?>
  </div>
  <input type="hidden" name="days" value="<?= $days ?>">
  <?php if ($ip !== ''): ?><input type="hidden" name="ip" value="<?= e($ip) ?>"><?php endif; ?>
  <label class="sj-reason">Motif <select name="reason" data-autosubmit><option value="">Tous les motifs</option><?php foreach ($reasons as $k => $l): ?><option value="<?= e($k) ?>" <?= $reason === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
  <?php if ($ip !== ''): ?><span class="chip">IP <?= e($ip) ?> <a class="chip-x" href="<?= e(url('/admin/security/journal') . '?' . http_build_query(array_filter(['days' => $days, 'reason' => $reason]))) ?>" aria-label="Retirer le filtre IP">✕</a></span><?php endif; ?>
</form>

<div class="sj-top">
  <div class="card sj-total">
    <div class="kpi-label">Requêtes refusées</div>
    <div class="sj-big"><?= fmt_n($total) ?></div>
    <div class="muted small"><?= fmt_n($totalIps) ?> IP différentes · <?= $days === 1 ? '24 dernières heures' : $days . ' derniers jours' ?></div>
    <div class="sj-bars" role="img" aria-label="Requêtes refusées <?= $days === 1 ? 'par heure' : 'par jour' ?>">
      <?php foreach ($timeline as $t): ?><span class="sj-bar" style="--h: <?= round($t['n'] * 100 / $max) ?>%" title="<?= e($t['title'] . ' : ' . fmt_n($t['n'])) ?>"></span><?php endforeach; ?>
    </div>
    <div class="sj-bars-axis muted"><span><?= e($timeline[0]['label'] ?? '') ?></span><span><?= e(end($timeline)['label'] ?? '') ?></span></div>
  </div>
  <div class="sj-reasons">
    <?php foreach ($stats as $s): $on = $reason === $s['reason']; ?>
      <a class="card sj-kpi sj-<?= $tone($s['reason']) ?><?= $on ? ' on' : '' ?>" href="<?= e($q(['reason' => $on ? '' : $s['reason']])) ?>">
        <span class="kpi-label"><?= e($reasons[$s['reason']] ?? $s['reason']) ?></span>
        <span class="kpi-value"><?= fmt_n($s['n']) ?></span>
        <span class="muted small"><?= fmt_n($s['ips']) ?> IP · <?= $total > 0 ? round($s['n'] * 100 / $total) : 0 ?> %</span>
      </a>
    <?php endforeach; ?>
    <?php if (!$stats): ?><div class="card muted">Aucune requête refusée sur la période.</div><?php endif; ?>
  </div>
</div>

<?php if ($robots): ?>
<div class="sj-cols">
  <section class="card sj-who">
    <h2>Qui sont-ils ?</h2>
    <p class="muted small">Regroupés d'après le nom annoncé par le navigateur (user-agent).<?= $blockUa ? '' : ' Le refus des user-agents de robots est désactivé.' ?></p>
    <div class="table-scroll"><table class="table compact">
      <thead><tr><th>Robot</th><th>Mot détecté</th><th class="num">Requêtes</th><th class="num">IP</th></tr></thead>
      <tbody>
      <?php foreach ($robots as $r): ?>
        <tr>
          <td><strong><?= e($r['name']) ?></strong><br><small class="muted sj-ua-short" title="<?= e($r['example']) ?>"><?= e($r['example'] !== '' ? $r['example'] : '(vide)') ?></small></td>
          <td><?= $r['word'] !== '' ? '<code>' . e($r['word']) . '</code>' : '<span class="muted">—</span>' ?></td>
          <td class="num"><?= fmt_n($r['n']) ?></td>
          <td class="num"><?= fmt_n($r['ips']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </section>
  <section class="card sj-from">
    <h2>Depuis quel site ?</h2>
    <p class="muted small">Page d'où partait la requête, quand le navigateur l'indique.</p>
    <ul class="sj-list">
      <?php foreach ($origins as $o): ?>
        <li><span><?= $o['origin'] !== '' ? e($o['origin']) : '<span class="muted">non indiqué</span>' ?></span><strong><?= fmt_n($o['n']) ?></strong></li>
      <?php endforeach; ?>
    </ul>
  </section>
</div>
<?php endif; ?>

<h2>Dernières requêtes refusées</h2>
<div class="table-scroll">
<table class="table compact sj-events" data-journal>
  <thead><tr><th>Date</th><th>IP</th><th>Motif</th><th>Robot</th><th>Site</th><th>User-agent</th></tr></thead>
  <tbody>
  <?php foreach ($events as $ev): $ua = (string) $ev['user_agent']; $word = UserAgents::matched($ua); ?>
    <tr>
      <td class="nowrap"><?= fmt_dt($ev['created_at']) ?></td>
      <td class="nowrap"><a href="<?= e($q(['ip' => $ev['ip_hash']])) ?>" title="Voir toutes les lignes de cette IP (empreinte <?= e($ev['ip_hash']) ?>)"><?= e($ev['ip_masked']) ?></a></td>
      <td><span class="badge badge-<?= $tone((string) $ev['reason']) ?>"><?= e($reasons[$ev['reason']] ?? $ev['reason']) ?></span></td>
      <td class="nowrap"><?= e(UserAgents::name($ua)) ?><?php if ($word !== '' && $ev['reason'] === 'user_agent'): ?><br><small class="muted">mot : <code><?= e($word) ?></code></small><?php endif; ?></td>
      <td class="small"><?= ($ev['origin'] ?? '') !== '' ? e($ev['origin']) : '<span class="muted">—</span>' ?></td>
      <td class="sj-ua"><?php if ($ua === ''): ?><span class="muted">(vide)</span><?php else: ?><details><summary><?= e($ua) ?></summary><code><?= e($ua) ?></code></details><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$events): ?><tr><td colspan="6" class="muted">Aucune requête refusée.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>

<h2>Blocages d'IP sur la période</h2>
<div class="table-scroll">
<table class="table compact">
  <thead><tr><th>Date</th><th>IP</th><th>Type</th><th>Motif</th><th>Jusqu'au</th></tr></thead>
  <tbody>
  <?php foreach ($blocks as $b): $over = $b['blocked_until'] !== null && strtotime($b['blocked_until']) <= time(); ?>
    <tr><td class="nowrap"><?= fmt_dt($b['created_at']) ?></td><td title="<?= e($b['ip_hash']) ?>"><?= e($b['ip_masked'] ?: '—') ?></td><td><?= badge($b['source']) ?></td><td><?= e($b['reason']) ?></td>
      <td><?= $b['blocked_until'] ? fmt_dt($b['blocked_until']) . ($over ? ' <span class="muted">(terminé)</span>' : '') : 'Définitif' ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$blocks): ?><tr><td colspan="5" class="muted">Aucun blocage sur la période.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>
<p class="muted small">Les plages bloquées ne sont pas listées ici : voir <a href="<?= e(url('/admin/security/ips')) ?>">IP &amp; plages bloquées</a> (requêtes refusées du jour). Les lignes sont supprimées avec les journaux, après la durée de conservation.</p>
