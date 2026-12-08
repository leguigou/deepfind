<?php /** @var string $value @var array $entries @var string $myIp @var bool $bypass @var int $rememberDays @var int $idleHours @var int $rememberUntil */
use DeepFind\Admin\Auth;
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

<h2 class="sa-title">Durée de connexion</h2>
<form method="post" action="<?= e(url('/admin/security/sessions')) ?>" class="card form">
  <?= csrf_field() ?>
  <div class="grid2">
    <label>Rester connecté
      <select name="admin_remember_days">
        <?php foreach (Auth::REMEMBER_DAYS as $d => $lbl): ?><option value="<?= $d ?>" <?= $d === $rememberDays ? 'selected' : '' ?>><?= e($lbl) ?><?= $d === Auth::REMEMBER_DEFAULT ? ' (par défaut)' : '' ?></option><?php endforeach; ?>
      </select>
      <small class="muted">Durée comptée à partir de la connexion (le travail dans l'extranet ne la prolonge pas). Au-delà, il faut ressaisir le jeton.</small></label>
    <label>Déconnexion après inactivité
      <select name="admin_idle_hours">
        <?php foreach (Auth::IDLE_HOURS as $h => $lbl): ?><option value="<?= $h ?>" <?= $h === $idleHours ? 'selected' : '' ?>><?= e($lbl) ?><?= $h === Auth::IDLE_DEFAULT ? ' (par défaut)' : '' ?></option><?php endforeach; ?>
      </select>
      <small class="muted">Sans clic dans l'extranet pendant cette durée, la session se ferme. Si la connexion est mémorisée, elle se rouvre seule jusqu'à la fin de la durée ci-contre.</small></label>
  </div>
  <p class="muted small">Ce navigateur : <?= $rememberUntil > 0 && $rememberUntil < PHP_INT_MAX
    ? 'connexion mémorisée jusqu\'au <strong>' . e(date('d/m/Y à H:i', $rememberUntil)) . '</strong>.'
    : 'connexion non mémorisée (fin à l\'inactivité ou à la fermeture du navigateur).' ?>
    Commun à tous les projets. Une nouvelle durée « Rester connecté » s'applique aux <strong>prochaines connexions</strong> ; l'inactivité, tout de suite.</p>
  <button class="btn">Enregistrer</button>
</form>

<form method="post" action="<?= e(url('/admin/security/sessions/revoke')) ?>" class="card form sa-revoke">
  <?= csrf_field() ?>
  <div>
    <strong>Déconnecter tous les navigateurs</strong>
    <p class="muted small">Ferme toutes les connexions à l'extranet (autres postes, téléphones, cookies « rester connecté ») : il faudra y ressaisir le jeton.
      Ce navigateur reste connecté. À utiliser après le départ d'une personne, la perte d'un poste, ou pour appliquer tout de suite une durée plus courte.
      Si le jeton lui-même a pu circuler, changez plutôt <code>ADMIN_TOKEN</code> dans le fichier <code>.env</code> du serveur.</p>
  </div>
  <button class="btn btn-danger" data-confirm="Déconnecter tous les autres navigateurs de l'extranet ?">Déconnecter tous les navigateurs</button>
</form>
