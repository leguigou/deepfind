<?php
/** @var array $recipients @var array $values @var string $smtp @var array $logs */
use DeepFind\Alerts\Alerts;

$statusLabels = ['sent' => ['Envoyée', 'badge-ok'], 'failed' => ['Échec', 'badge-ko'], 'skipped' => ['Non renvoyée (répit)', '']];
?>
<p class="muted">Adresses prévenues par e-mail quand un événement important se produit : import en échec, produits désactivés en masse,
  catalogue en forte baisse, pic de blocages de sécurité. Liste et seuils communs à tous les projets ; le projet concerné est indiqué dans l'e-mail.</p>

<?php if ($smtp === ''): ?>
  <div class="flash flash-warn">L'envoi d'e-mails n'est pas encore configuré sur le serveur : aucune alerte ne partira.
    Un administrateur du serveur doit renseigner <code>SMTP_HOST</code>, <code>SMTP_PORT</code>, <code>SMTP_SECURE</code>, <code>SMTP_USER</code>,
    <code>SMTP_PASS</code> et <code>SMTP_FROM</code> dans le fichier <code>.env</code> (compte d'envoi fourni par le service informatique).</div>
<?php else: ?>
  <p class="small"><span class="badge badge-ok">Envoi configuré</span> <span class="muted"><?= e($smtp) ?></span></p>
<?php endif; ?>

<form method="post" action="<?= e(url('/admin/security/alerts/test')) ?>" class="card al-test">
  <?= csrf_field() ?>
  <div class="al-test-text"><strong>Tester l'envoi</strong>
    <small class="muted">Envoie un e-mail d'essai à l'adresse de votre choix, sans l'ajouter à la liste. En cas d'échec, la raison s'affiche (serveur injoignable, identifiant refusé…).</small></div>
  <input type="email" name="email" required maxlength="190" placeholder="votre.adresse@exemple.fr" aria-label="Adresse de test">
  <button class="btn"><?= admin_icon('mail') ?> Envoyer un e-mail de test</button>
</form>

<div class="sbs-bar">
  <button type="button" class="btn" data-dialog-open="al-dialog" data-dialog-heading="Nouveau destinataire"
    data-fill-id="" data-fill-email="" data-fill-name="" data-fill-active="1" data-fill-format="html"
    <?php foreach (Alerts::EVENTS as $k => $_): ?> data-fill-ev_<?= e($k) ?>="1"<?php endforeach; ?>><?= admin_icon('plus') ?> Nouveau destinataire</button>
</div>

<div class="table-scroll">
<table class="table al-table">
  <thead><tr><th>Adresse</th><th>Nom</th><th>Événements</th><th>Format</th><th>Statut</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($recipients as $r): ?>
    <tr>
      <td><strong><?= e($r['email']) ?></strong></td>
      <td><?= $r['name'] !== '' ? e($r['name']) : '<span class="muted">—</span>' ?></td>
      <td class="small"><?= e(implode(', ', array_map(static fn ($ev) => Alerts::EVENTS[$ev][0], $r['events']))) ?></td>
      <td><span class="badge"><?= $r['format'] === 'text' ? 'texte' : 'HTML' ?></span></td>
      <td><?= $r['active'] ? '<span class="badge badge-ok">active</span>' : '<span class="badge">en pause</span>' ?></td>
      <td class="actions">
        <button type="button" class="btn btn-sm btn-light" data-dialog-open="al-dialog" data-dialog-heading="Modifier le destinataire"
          data-fill-id="<?= (int) $r['id'] ?>" data-fill-email="<?= e($r['email']) ?>" data-fill-name="<?= e($r['name']) ?>" data-fill-active="<?= $r['active'] ? '1' : '0' ?>" data-fill-format="<?= e($r['format']) ?>"
          <?php foreach (Alerts::EVENTS as $k => $_): ?> data-fill-ev_<?= e($k) ?>="<?= in_array($k, $r['events'], true) ? '1' : '0' ?>"<?php endforeach; ?>><?= admin_icon('pencil') ?> Modifier</button>
        <form method="post" action="<?= e(url('/admin/security/alerts/test')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
          <button class="btn btn-sm btn-light" title="Envoyer un e-mail de test à cette adresse"><?= admin_icon('mail') ?> Tester</button></form>
        <form method="post" action="<?= e(url('/admin/security/alerts/delete')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
          <button class="btn btn-sm btn-danger" aria-label="Supprimer" title="Supprimer" data-confirm="Ne plus prévenir « <?= e($r['email']) ?> » ?"><?= admin_icon('trash') ?></button></form>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$recipients): ?><tr><td colspan="6" class="muted">Aucun destinataire : ajoutez une première adresse avec « Nouveau destinataire » (de préférence une adresse d'équipe, ex. e-commerce@…).</td></tr><?php endif; ?>
  </tbody>
</table>
</div>

<form method="post" action="<?= e(url('/admin/security/alerts/settings')) ?>" class="card form al-settings">
  <?= csrf_field() ?>
  <h2>Seuils d'alerte</h2>
  <div class="al-grid">
    <label>Produits désactivés par un import <span class="al-in"><input name="alert_disabled_percent" value="<?= (int) $values['alert_disabled_percent'] ?>" inputmode="numeric" class="st-num"> %</span>
      <small class="muted">Part des produits en ligne devenus indisponibles (absents du flux complet, supprimés ou hors stock dans un delta). 0 = jamais.</small></label>
    <label>Baisse du nombre de produits <span class="al-in"><input name="alert_drop_percent" value="<?= (int) $values['alert_drop_percent'] ?>" inputmode="numeric" class="st-num"> %</span>
      <small class="muted">Après un import complet, par rapport à l'import précédent. Au-delà de <?= (int) \DeepFind\Settings::int('max_drop_percent') ?> % (réglage d'import), l'import est bloqué et l'alerte « Import en échec ou bloqué » part. 0 = jamais.</small></label>
    <label>Requêtes bloquées <span class="al-in"><input name="alert_security_per_hour" value="<?= (int) $values['alert_security_per_hour'] ?>" inputmode="numeric" class="st-num"> par heure</span>
      <small class="muted">Robots, IP bloquées, appels hors widget (Journal de sécurité). 0 = jamais.</small></label>
    <label>Connexions refusées à l'extranet <span class="al-in"><input name="alert_login_per_hour" value="<?= (int) $values['alert_login_per_hour'] ?>" inputmode="numeric" class="st-num"> par heure</span>
      <small class="muted">Jeton faux, trop de tentatives, IP non autorisée. 0 = jamais.</small></label>
    <label>Délai avant de renvoyer la même alerte <span class="al-in"><input name="alert_cooldown_minutes" value="<?= (int) $values['alert_cooldown_minutes'] ?>" inputmode="numeric" class="st-num"> min</span>
      <small class="muted">Évite de recevoir le même e-mail à chaque import (ex. delta toutes les 15 min).</small></label>
  </div>
  <button class="btn">Enregistrer les seuils</button>
</form>

<h2>Dernières alertes</h2>
<div class="table-scroll">
<table class="table">
  <thead><tr><th>Date</th><th>Événement</th><th>Objet</th><th class="num">Destinataires</th><th>Résultat</th></tr></thead>
  <tbody>
  <?php foreach ($logs as $l): [$lbl, $cls] = $statusLabels[$l['status']] ?? [$l['status'], '']; ?>
    <tr>
      <td class="nowrap"><?= e(date('d/m/Y H:i', strtotime($l['created_at']))) ?></td>
      <td><?= e(Alerts::EVENTS[$l['event']][0] ?? $l['event']) ?></td>
      <td><?= e($l['subject']) ?></td>
      <td class="num"><?= (int) $l['recipients'] ?></td>
      <td><span class="badge <?= $cls ?>"><?= e($lbl) ?></span><?php if ($l['error'] !== ''): ?><br><small class="muted"><?= e($l['error']) ?></small><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$logs): ?><tr><td colspan="5" class="muted">Aucune alerte pour l'instant.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>

<dialog id="al-dialog" class="modal" aria-labelledby="al-dialog-title">
  <form method="post" action="<?= e(url('/admin/security/alerts/save')) ?>" class="form modal-form">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="">
    <div class="modal-head">
      <div class="modal-title"><h2 id="al-dialog-title">Destinataire</h2></div>
      <button type="button" class="icon-btn modal-close" data-dialog-close aria-label="Fermer">✕</button>
    </div>
    <div class="modal-body">
      <div class="al-active">
        <label class="toggle"><input type="checkbox" role="switch" name="active" value="1" aria-labelledby="al-active-lbl"><span class="toggle-track" aria-hidden="true"><span class="toggle-thumb"></span></span></label>
        <span id="al-active-lbl"><strong>Alertes activées</strong><br><small class="muted">Désactivez pour mettre en pause sans supprimer l'adresse.</small></span>
      </div>
      <label>Adresse e-mail <input type="email" name="email" maxlength="190" required placeholder="ex. e-commerce@exemple.fr"></label>
      <label>Nom (facultatif) <input name="name" maxlength="120" placeholder="ex. Équipe e-commerce"></label>
      <fieldset class="al-format"><legend>Format de l'e-mail</legend>
        <label class="check"><input type="radio" name="format" value="html"><span><strong>HTML</strong> (mise en forme, recommandé)<br><small class="muted">Avec une version texte de secours pour les messageries qui n'affichent pas le HTML.</small></span></label>
        <label class="check"><input type="radio" name="format" value="text"><span><strong>Texte brut</strong><br><small class="muted">Sans mise en forme : pour une messagerie qui bloque le HTML, ou pour renvoyer les alertes vers un outil.</small></span></label>
      </fieldset>
      <fieldset class="al-events"><legend>Prévenir pour</legend>
        <?php foreach (Alerts::EVENTS as $k => [$label, $help]): ?>
          <label class="check"><input type="checkbox" name="events[]" value="<?= e($k) ?>" data-fill-as="ev_<?= e($k) ?>"><span><strong><?= e($label) ?></strong><br><small class="muted"><?= e($help) ?></small></span></label>
        <?php endforeach; ?>
      </fieldset>
    </div>
    <div class="modal-foot">
      <button type="button" class="btn btn-light" data-dialog-close>Annuler</button>
      <button class="btn">Enregistrer</button>
    </div>
  </form>
</dialog>
