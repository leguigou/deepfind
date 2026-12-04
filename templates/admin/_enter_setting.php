<?php
/**
 * Paramètres › Moteur de recherche › Touche Entrée : page de résultats du site, fenêtre DeepFind, ou autre layer
 * (sur la page en cours, ou sur la page de résultats du site). Inclus par _settings_form.php.
 */
use DeepFind\Settings;
use DeepFind\Widget\WidgetConfig;

$enterAction = Settings::enterAction();
$enterLayer = (int) Settings::get('widget_enter_layer');
$enterWhere = Settings::get('widget_enter_where') === 'results' ? 'results' : 'here';
$resultsUrl = Settings::get('widget_results_url');
$seeAll = in_array(Settings::get('widget_see_all'), ['results', 'enter', 'hidden'], true) ? Settings::get('widget_see_all') : 'results';
$enterLayers = WidgetConfig::layers();
$enterMissing = $enterAction === 'layer' && !in_array($enterLayer, array_column($enterLayers, 'id'), true);
$enterChoices = [
    'results' => ['Ouvrir la page de résultats du site', 'La recherche du site s\'affiche (ou la page indiquée par data-results-url).'],
    'stay' => ['Rester dans la fenêtre DeepFind', 'Les résultats s\'affichent tout de suite dans le layer en cours, sans changer de page.'],
    'layer' => ['Lancer un autre layer', 'Ex. pendant la saisie, la fenêtre « Sous la barre » ; avec Entrée, un layer « Intégré » à la place du contenu de la page.'],
];
?>
<div class="st-row st-row-long st-enter" data-st-enter>
  <div class="st-text"><label>Touche Entrée</label>
    <small class="muted">Ce qui se passe quand le visiteur appuie sur Entrée dans la barre de recherche (le bouton loupe du site ouvre toujours la page de résultats). Par défaut : ouvrir la page de résultats du site. Une redirection automatique (Optimisations › Redirections) reste prioritaire.</small></div>
  <?php foreach ($enterChoices as $v => [$choiceTitle, $help]): ?>
    <label class="choice"><input type="radio" name="widget_enter_action" value="<?= e($v) ?>" <?= $enterAction === $v ? 'checked' : '' ?>>
      <span class="choice-text"><strong><?= e($choiceTitle) ?></strong><small class="muted"><?= e($help) ?></small></span></label>
  <?php endforeach; ?>
  <div class="st-enter-layer">
    <?php if ($enterMissing): ?>
      <div class="flash flash-warn">Le layer choisi n'existe plus : la fenêtre DeepFind reste affichée avec Entrée. Choisissez un autre layer.</div>
    <?php endif; ?>
    <?php if (!$enterLayers): ?>
      <p class="muted small">Aucun layer : créez-en un dans <a href="<?= e(url('/admin/integration')) ?>">Intégration</a>.</p>
    <?php else: ?>
      <label for="st-enter-layer">Layer à lancer</label>
      <select id="st-enter-layer" name="widget_enter_layer">
        <option value="">— Choisir —</option>
        <?php foreach ($enterLayers as $l): ?>
          <option value="<?= (int) $l['id'] ?>" <?= $l['id'] === $enterLayer ? 'selected' : '' ?>><?= e($l['name']) ?> (<?= e(WidgetConfig::TYPES[$l['type']][0]) ?><?= $l['active'] ? ', layer actif' : '' ?>)</option>
        <?php endforeach; ?>
      </select>
      <small class="muted">Un layer « Intégré » s'affiche dans le bloc réglé dans le layer (sélecteur CSS) : ce bloc doit exister sur la page où il s'ouvre. Sinon, l'affichage « Sous la barre » est utilisé.</small>
      <div class="st-enter-where" role="radiogroup" aria-label="Où afficher ce layer">
        <label class="radio-line"><input type="radio" name="widget_enter_where" value="here" <?= $enterWhere === 'here' ? 'checked' : '' ?>>
          <span><strong>Sur la page en cours</strong> <small class="muted">— sans changer de page ; à la fermeture, le layer habituel reprend.</small></span></label>
        <label class="radio-line"><input type="radio" name="widget_enter_where" value="results" <?= $enterWhere === 'results' ? 'checked' : '' ?>>
          <span><strong>Sur la page de résultats du site</strong> <small class="muted">— la page de résultats s'ouvre (adresse ci-dessous) et DeepFind y affiche ce layer à la place de ses résultats.</small></span></label>
      </div>
    <?php endif; ?>
  </div>
  <div class="st-enter-url">
    <label for="st-widget_results_url">Adresse de la page de résultats du site</label>
    <input id="st-widget_results_url" name="widget_results_url" value="<?= e($resultsUrl) ?>" class="code" placeholder="https://www.monsite.fr/catalogsearch/result/?q=" inputmode="url">
    <small class="muted">La recherche est ajoutée à la fin : terminez par le paramètre de recherche du site (souvent <code>?q=</code>). Ex. <code>/catalogsearch/result/?q=</code> donne <code>/catalogsearch/result/?q=palme</code>.
      Vide : l'attribut <code>data-results-url</code> du code du site, sinon le formulaire de recherche du site. <code>data-results-url</code> reste prioritaire s'il est renseigné. Sert aussi au lien « Tout voir ».
      Aucune adresse trouvée : les résultats s'ouvrent sur la page en cours.</small>
  </div>
  <div class="st-see-all" role="radiogroup" aria-labelledby="st-see-all-title">
    <strong id="st-see-all-title">Bouton « Tout voir » (en haut des résultats)</strong>
    <label class="radio-line"><input type="radio" name="widget_see_all" value="results" <?= $seeAll === 'results' ? 'checked' : '' ?>>
      <span><strong>Ouvrir la page de résultats du site</strong> <small class="muted">— par défaut ; affiché seulement si une adresse de page de résultats est connue.</small></span></label>
    <label class="radio-line"><input type="radio" name="widget_see_all" value="enter" <?= $seeAll === 'enter' ? 'checked' : '' ?>>
      <span><strong>Faire comme la touche Entrée</strong> <small class="muted">— ex. lance le layer choisi ci-dessus ; masqué avec « Rester dans la fenêtre DeepFind » et une fois ce layer ouvert.</small></span></label>
    <label class="radio-line"><input type="radio" name="widget_see_all" value="hidden" <?= $seeAll === 'hidden' ? 'checked' : '' ?>>
      <span><strong>Ne pas l'afficher</strong></span></label>
  </div>
</div>
