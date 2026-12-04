<?php /** @var string $value @var array $entries @var string $myIp @var bool $bypass */
$mine = $entries !== [] && \DeepFind\Security\ClientIp::inList($myIp, $entries); ?>
<p class="muted">Limite l'ouverture de l'extranet (toutes les pages, y compris la connexion) à certaines adresses IP : siège, magasins, VPN.
  Liste vide = extranet accessible de partout (avec le jeton de connexion). N'a aucun effet sur le widget ni sur la recherche du site.</p>

<?php if ($bypass): ?><div class="flash flash-warn">Restriction désactivée par le serveur (ADMIN_IP_BYPASS=1 dans .env) : la liste ci-dessous n'est pas appliquée.</div><?php endif; ?>

<div class="card">
  <p>Votre adresse actuelle : <code data-my-ip><?= e($myIp) ?></code>
    <?php if ($entries === []): ?><span class="badge">aucune restriction</span>
    <?php elseif ($mine): ?><span class="badge badge-ok">autorisée</span>
    <?php else: ?><span class="badge badge-ko">hors liste</span><?php endif; ?></p>
  <p class="muted small">Si cette adresse change à chaque connexion (box, 4G), autorisez plutôt la plage du VPN ou du siège : demandez-la au service informatique.</p>
</div>

<form method="post" action="<?= e(url('/admin/security/access')) ?>" class="card form">
  <?= csrf_field() ?>
  <label>IP ou plages autorisées <small class="muted">— une par ligne ; texte après « # » = commentaire</small>
    <textarea name="admin_ip_allowlist" rows="6" class="code" spellcheck="false" placeholder="203.0.113.0/24   # siège&#10;198.51.100.7     # VPN"><?= e($value) ?></textarea></label>
  <p class="muted small"><strong>Garde-fou :</strong> l'enregistrement est refusé si votre adresse actuelle n'est pas dans la liste.
    En cas de blocage malgré tout (changement d'adresse du VPN), un administrateur du serveur peut lever la restriction avec
    <code>php bin/console security:admin-access-reset</code>, ou ajouter <code>ADMIN_IP_BYPASS=1</code> dans <code>.env</code>.</p>
  <button class="btn">Enregistrer</button>
</form>
