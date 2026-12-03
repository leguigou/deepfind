<?php /** @var array $ranges @var array $blocks @var string $myIp */ ?>
<p class="muted">Une IP ou une plage bloquée ne peut plus utiliser la recherche, les carrousels ni les statistiques de DeepFind (réponse 403).
  Le site lui-même reste accessible : DeepFind ne voit pas les pages du site. Les blocages sont communs à tous les projets.
  Votre adresse actuelle : <code><?= e($myIp) ?></code>.</p>

<form method="post" action="<?= e(url('/admin/bots/block')) ?>" class="card form" id="bloquer">
  <?= csrf_field() ?>
  <input type="hidden" name="back" value="/admin/security/ips">
  <h3>Bloquer une IP ou une plage</h3>
  <label>Adresse IP ou plage <input name="ip" required placeholder="203.0.113.10 ou 203.0.113.0/24" autocomplete="off" spellcheck="false"></label>
  <p class="muted small">Plage : adresse de début suivie de « / » et de la taille. <code>/24</code> = 256 adresses (203.0.113.0 à 203.0.113.255),
    <code>/16</code> = 65 536 adresses. IPv6 accepté (ex. <code>2001:db8::/32</code>). Les « IP jamais limitées » (Robots &amp; limites) restent toujours autorisées.</p>
  <div class="grid2">
    <label>Durée <select name="minutes"><option value="60">1 heure</option><option value="1440" selected>24 heures</option><option value="10080">7 jours</option><option value="43200">30 jours</option><option value="0">Définitif</option></select></label>
    <label>Motif <input name="reason" placeholder="Scraping, hébergeur de robots…" maxlength="200"></label>
  </div>
  <button class="btn">Bloquer</button>
</form>

<h2>Plages bloquées</h2>
<table class="table compact" data-ranges>
  <thead><tr><th>Plage</th><th>Taille</th><th>Motif</th><th>Depuis</th><th>Jusqu'au</th><th class="num">Requêtes refusées aujourd'hui</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($ranges as $r): ?>
    <tr><td><code><?= e($r['cidr']) ?></code></td><td><?= e($r['size']) ?></td><td><?= e($r['reason']) ?></td>
      <td><?= $r['created_at'] ? fmt_dt(date('Y-m-d H:i:s', $r['created_at'])) : '—' ?></td>
      <td><?= $r['until'] ? fmt_dt(date('Y-m-d H:i:s', $r['until'])) : 'Définitif' ?></td>
      <td class="num"><?= fmt_n($r['today']) ?></td>
      <td class="actions"><form method="post" action="<?= e(url('/admin/security/ranges/delete')) ?>"><?= csrf_field() ?><input type="hidden" name="cidr" value="<?= e($r['cidr']) ?>"><button class="btn btn-sm btn-light">Débloquer</button></form></td></tr>
  <?php endforeach; ?>
  <?php if (!$ranges): ?><tr><td colspan="7" class="muted">Aucune plage bloquée.</td></tr><?php endif; ?>
  </tbody>
</table>

<h2>IP bloquées</h2>
<p class="muted">Blocages manuels, ou automatiques par les limites de <a href="<?= e(url('/admin/bots')) ?>">Robots &amp; limites</a>. L'IP est masquée (dernier groupe remplacé par x) : seule son empreinte est gardée.</p>
<table class="table compact">
  <thead><tr><th>IP</th><th>Empreinte</th><th>Type</th><th>Motif</th><th>Depuis</th><th>Jusqu'au</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($blocks as $b): ?>
    <tr><td><?= e($b['ip_masked'] ?: '—') ?></td><td><code><?= e($b['ip_hash']) ?></code></td><td><?= badge($b['source']) ?></td><td><?= e($b['reason']) ?></td>
      <td><?= fmt_dt($b['created_at']) ?></td><td><?= $b['blocked_until'] ? fmt_dt($b['blocked_until']) : 'Définitif' ?></td>
      <td class="actions"><form method="post" action="<?= e(url('/admin/bots/unblock')) ?>"><?= csrf_field() ?><input type="hidden" name="ip_hash" value="<?= e($b['ip_hash']) ?>"><input type="hidden" name="back" value="/admin/security/ips"><button class="btn btn-sm btn-light">Débloquer</button></form></td></tr>
  <?php endforeach; ?>
  <?php if (!$blocks): ?><tr><td colspan="7" class="muted">Aucune IP bloquée.</td></tr><?php endif; ?>
  </tbody>
</table>
