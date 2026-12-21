<?php
/** Paramètres › Mesure d'audience : activation, types de mesure, parcours, empreinte, consentement, journée de mesure, pages mesurées.
 *  @var bool $enabled @var array $tracks @var string $pages @var string $paths @var bool $pathsHome @var int $dayHour @var ?array $dayHourNext
 *  @var bool $datalayer @var bool $fpExtra @var bool $journeys @var array $consentSet */
use DeepFind\Logging\Audience;
use DeepFind\Logging\Consent;

$toggle = static fn (string $name, bool $on, string $label, string $help = '') => '<label class="toggle"><input type="checkbox" role="switch" name="' . e($name) . '" value="1"' . ($on ? ' checked' : '') . '>'
    . '<span class="toggle-track" aria-hidden="true"><span class="toggle-thumb"></span></span><span class="toggle-text">' . e($label)
    . ($help !== '' ? '<small class="muted">' . e($help) . '</small>' : '') . '</span></label>';
?>
<p class="muted">Statistiques : <a href="<?= e(url('/admin/audience')) ?>">Analyse › Audience</a> et <a href="<?= e(url('/admin/journeys')) ?>">Analyse › Parcours</a>.</p>
<form method="post" action="<?= e(url('/admin/audience/settings')) ?>" class="card form aud-settings aud-settings-page" id="aud-settings">
  <?= csrf_field() ?>
  <p class="muted small">Aucun cookie, rien n'est stocké sur l'appareil du visiteur, aucune adresse IP enregistrée. Un visiteur est reconnu pendant une journée seulement,
    par une empreinte anonyme (adresse IP et navigateur, mélangés à une clé secrète changée chaque jour puis détruite). Seuls les totaux quotidiens sont conservés.</p>
  <?= $toggle('enabled', $enabled, 'Mesure d\'audience activée', 'Interrupteur général : désactivé, plus rien n\'est collecté (les statistiques déjà calculées restent visibles).') ?>
  <div class="aud-kinds">
    <?= $toggle('pageviews', $tracks['pageviews'], 'Pages vues', 'Le widget envoie un petit signal à chaque page mesurée : c\'est ce qui permet de compter les visiteurs qui ne cherchent pas. Le plus sollicitant pour le serveur.') ?>
    <?= $toggle('searches', $tracks['searches'], 'Recherches', 'Compte les recherches de chaque visiteur (aucune requête en plus : mesuré pendant la recherche).') ?>
    <?= $toggle('clicks', $tracks['clicks'], 'Clics sur les résultats', 'Compte les visiteurs qui ouvrent un résultat (aucune requête en plus).') ?>
  </div>
  <div class="aud-kinds">
    <?= $toggle('commerce', $tracks['commerce'], 'Panier et commandes', 'Ajouts au panier et commandes envoyés par le site : DeepFind.track(), ou événements GA4 du dataLayer ci-dessous. Montants en totaux uniquement.') ?>
    <?= $toggle('datalayer', $datalayer, 'Lire les événements GA4 du dataLayer', 'Le widget lit « add_to_cart » et « purchase » s\'ils sont déjà envoyés au dataLayer (Google Tag Manager, gtag). Rien à ajouter au site dans ce cas.') ?>
    <?= $toggle('journeys', $journeys, 'Parcours (Analyse › Parcours)', 'Chronologie datée des visiteurs qui cherchent ou cliquent sur un carrousel, pour la journée seulement, conservée ' . \DeepFind\Logging\Journeys::RETENTION_HOURS . ' h. À faire valider par le DPO avant d\'activer.') ?>
  </div>
  <div class="aud-kinds">
    <?= $toggle('fp_extra', $fpExtra, 'Empreinte enrichie : langue et résolution d\'écran', 'Ajoute à l\'empreinte la langue du navigateur et la résolution de l\'écran (lues par le widget) : moins de visiteurs confondus derrière une même adresse (bureau, famille). Toujours pour la journée seulement, rien n\'est stocké sur l\'appareil ni enregistré tel quel. Les visiteurs déjà comptés aujourd\'hui peuvent l\'être une deuxième fois le jour de l\'activation.') ?>
  </div>
  <fieldset class="aud-pages aud-consent-set" id="aud-consent-set">
    <legend>Consentement (bandeau cookies du site)</legend>
    <p class="muted small">Le widget lit le cookie du bandeau (Axeptio, Didomi, CookieYes…) à chaque page et avant chaque envoi : réponse globale du visiteur
      (accepté, partiel, refusé, sans réponse) comptée ci-dessus et affichée dans les parcours. Laissez le nom vide pour ne rien mesurer.</p>
    <label>Nom du cookie <input type="text" name="consent_cookie" value="<?= e($consentSet['cookie']) ?>" placeholder="axeptio_cookies" maxlength="100" spellcheck="false" autocomplete="off"></label>
    <label>Lecture
      <select name="consent_type" data-cs-type>
        <?php foreach (Consent::TYPES as $k => $label): ?><option value="<?= e($k) ?>"<?= $consentSet['type'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
      </select></label>
    <label data-cs-for="equals contains">Texte attendu <input type="text" name="consent_value" value="<?= e($consentSet['value']) ?>" maxlength="200" placeholder="ex. true, accepted"></label>
    <label data-cs-for="json">Service qui vaut l'accord pour DeepFind <input type="text" name="consent_key" value="<?= e($consentSet['key']) ?>" maxlength="100" placeholder="DeepFind">
      <small class="muted">Accordé : l'historique des carrousels personnalisés est gardé dans le navigateur du visiteur. Vide : seulement si tout est accepté.</small></label>
    <label data-cs-for="json">Ignorer les clés qui commencent par <input type="text" name="consent_ignore" value="<?= e($consentSet['ignore']) ?>" maxlength="20" placeholder="$$">
      <small class="muted">Informations techniques du bandeau (Axeptio : <code>$$</code>), sans rapport avec les services.</small></label>
  </fieldset>
  <label class="aud-hour">Heure de changement de la clé du jour (heure de Paris)
    <select name="day_hour">
      <?php $hSel = $dayHourNext['hour'] ?? $dayHour; for ($h = 0; $h < 24; $h++): ?><option value="<?= $h ?>"<?= $h === $hSel ? ' selected' : '' ?>><?= sprintf('%02d h', $h) ?></option><?php endfor; ?>
    </select>
    <small class="muted">Une journée de mesure va de cette heure à la même heure le lendemain : une visite à 1 h du matin compte avec la soirée de la veille.
      Un changement s'applique à la bascule suivante (la journée concernée est alors plus courte ou plus longue).
      <?php if ($dayHourNext): ?><strong>Changement programmé : <?= sprintf('%02d h', (int) $dayHourNext['hour']) ?> à partir du <?= e(date('d/m/Y à H:i', (int) $dayHourNext['at'])) ?>.</strong><?php endif; ?></small>
  </label>
  <fieldset class="aud-pages">
    <legend>Pages qui envoient le signal « page vue »</legend>
    <?php foreach (Audience::PAGES as $v => $label): ?>
      <label class="radio-line"><input type="radio" name="pages" value="<?= e($v) ?>"<?= $pages === $v ? ' checked' : '' ?>> <?= e($label) ?></label>
    <?php endforeach; ?>
    <div class="aud-paths">
      <label>Adresses qui commencent par (une par ligne)
        <textarea name="paths" rows="4" placeholder="/fr/plongee&#10;/fr/apnee"><?= e($paths) ?></textarea>
        <small class="muted">Chemin de la page sans le nom de domaine. <code>/fr/plongee</code> couvre <code>/fr/plongee.html</code> et <code>/fr/plongee/palmes.html</code>. Une adresse complète est aussi acceptée.</small></label>
      <?= $toggle('paths_home', $pathsHome, 'Inclure aussi la page d\'accueil') ?>
    </div>
    <p class="muted small">Page d'accueil : <code>/</code> ou la racine d'une langue (<code>/fr</code>). Moins de pages mesurées = moins de requêtes, mais des visiteurs qui ne cherchent pas sont alors oubliés.</p>
  </fieldset>
  <div class="form-foot"><button class="btn">Enregistrer</button></div>
</form>
<script src="<?= e(asset('/assets/audience.js')) ?>"></script>
