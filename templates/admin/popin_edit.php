<?php
/** @var array $p @var int $maxKb @var array $urlOps @var ?array $stats @var list<array> $templates */
use DeepFind\Rules\Popins;
?>
<p><a href="<?= e(url('/admin/popins')) ?>" class="cr-back">‹ Retour aux popins</a></p>

<form method="post" action="<?= e(url('/admin/popins/save')) ?>" class="form cr-form pp-form" data-popin-form data-max-kb="<?= $maxKb ?>"
      data-popin="<?= e(\DeepFind\Text::json($p)) ?>" data-url-ops="<?= e(\DeepFind\Text::json($urlOps)) ?>"
      data-upload-url="<?= e(url('/admin/popins/upload')) ?>" data-preview-url="<?= e(url('/admin/popins/preview')) ?>"
      data-frame-url="<?= e(url('/admin/live-preview', ['type' => 'popin'])) ?>" data-csrf="<?= e(\DeepFind\Admin\Auth::csrf()) ?>"
      data-templates="<?= e(\DeepFind\Text::json($templates)) ?>" data-templates-url="<?= e(url('/admin/popins/templates')) ?>" data-product-search-url="<?= e(url('/admin/popins/products')) ?>"
      data-template-save-url="<?= e(url('/admin/popins/templates/save')) ?>">
  <?= csrf_field() ?><input type="hidden" name="payload" value="">

  <div class="cr-head">
    <input class="cr-name" data-f="name" maxlength="190" placeholder="Écrire le nom interne (ex. Soldes d'hiver)" aria-label="Nom interne" required>
    <?php if ($stats): ?>
      <div class="cr-kpis" title="30 derniers jours">
        <div><span class="kpi-label">Affichages</span><span class="kpi-value"><?= fmt_n($stats['views']) ?></span></div>
        <div><span class="kpi-label">Clics</span><span class="kpi-value"><?= fmt_n($stats['clicks']) ?></span></div>
        <div><span class="kpi-label">CTR</span><span class="kpi-value"><?= $stats['ctr'] === null ? '—' : fmt_n($stats['ctr'], 1) . ' %' ?></span></div>
        <div><span class="kpi-label">Fermetures</span><span class="kpi-value"><?= fmt_n($stats['closes']) ?></span></div>
        <?php if ($stats['reveals'] > 0 || str_contains($p['html'], 'data-df-code')): ?>
          <div title="Clics sur « Afficher le code promo » (une fois par affichage)"><span class="kpi-label">Codes affichés</span><span class="kpi-value"><?= fmt_n($stats['reveals']) ?><?= $stats['reveal_rate'] === null ? '' : ' <small>(' . fmt_n($stats['reveal_rate'], 1) . ' %)</small>' ?></span></div>
        <?php endif; ?>
        <small class="muted">30 derniers jours</small>
      </div>
    <?php endif; ?>
  </div>

  <div class="card cr-card">
    <div class="cr-row">
      <strong>Statut</strong>
      <label class="toggle"><input type="checkbox" role="switch" data-f="active" aria-label="Popin active"><span class="toggle-track" aria-hidden="true"><span class="toggle-thumb"></span></span></label>
    </div>

    <?php $withTerms = false; $withPeriod = true; include __DIR__ . '/_terms_period.php'; ?>

    <div class="cr-section">
      <?php $pagesNoun = 'de popin'; $pagesWho = 'La popin s\'affiche'; include __DIR__ . '/_pages_fields.php'; ?>
    </div>

    <div class="cr-section">
      <strong>2. Affichage</strong>
      <div class="grid2 pp-grid">
        <label>Appareils
          <select data-f="device"><?php foreach (Popins::DEVICES as $v => $l): ?><option value="<?= e($v) ?>"><?= e($l) ?></option><?php endforeach; ?></select></label>
        <label>Position
          <select data-f="placement"><?php foreach (Popins::PLACEMENTS as $v => $l): ?><option value="<?= e($v) ?>"><?= e($l) ?></option><?php endforeach; ?></select></label>
        <label>Déclenchement
          <select data-f="trigger_mode"><?php foreach (Popins::TRIGGERS as $v => $l): ?><option value="<?= e($v) ?>"><?= e($l) ?></option><?php endforeach; ?></select>
          <small class="muted" data-trigger-help="delay">La popin s'affiche une fois le délai écoulé.</small>
          <small class="muted" data-trigger-help="exit" hidden>Sur ordinateur : quand la souris quitte la page par le haut (vers les onglets, la barre d'adresse ou la croix). Sur mobile, détection approximative : remontée rapide de la page après l'avoir fait défiler. Pas d'affichage si le visiteur ne montre pas ce signe de départ.</small></label>
        <label><span data-delay-label>Délai avant l'affichage (secondes)</span>
          <input data-f="delay_seconds" type="number" min="0" max="600" step="1" inputmode="numeric">
          <small class="muted" data-trigger-help="delay">Compté à partir de l'ouverture de la page. 0 = tout de suite. Si la fenêtre de recherche est ouverte à ce moment-là, la popin attend qu'elle se referme.</small>
          <small class="muted" data-trigger-help="exit" hidden>Temps minimal passé sur la page avant de surveiller la sortie (évite d'afficher la popin à un visiteur qui vient d'arriver). Conseillé : 5 à 15 secondes.</small></label>
        <label>Largeur maximale (pixels)
          <input data-f="max_width" type="number" min="280" max="1200" step="10" inputmode="numeric">
          <small class="muted">Sur mobile, la popin prend au plus la largeur de l'écran.</small></label>
        <label>Hauteur minimale (pixels)
          <input data-f="min_height" type="number" min="0" max="1200" step="10" inputmode="numeric">
          <small class="muted">0 = selon le contenu. Utile pour un contenu HTML court. Jamais plus haute que l'écran.</small></label>
      </div>
    </div>

    <div class="cr-section">
      <strong>3. Fréquence</strong>
      <?php foreach (Popins::REPEATS as $v => $l): ?>
        <label class="check"><input type="radio" name="pp_repeat" value="<?= e($v) ?>"><span><?= e($l) ?></span></label>
      <?php endforeach; ?>
      <label class="pp-remember" data-remember>Une fois fermée (ou cliquée), ne plus l'afficher au visiteur pendant
        <span class="pp-inline"><input data-f="remember_days" type="number" min="0" max="365" step="1" inputmode="numeric" aria-label="Nombre de jours"> jour(s)</span>
        <small class="muted">0 = jusqu'à la fin de sa visite seulement. Mémorisé dans le navigateur du visiteur (sans cookie ni donnée personnelle) : un autre navigateur, une navigation privée ou un effacement des données du site la feront réapparaître.</small></label>
      <?php if ($p['id']): ?>
        <label class="check" data-remember><input type="checkbox" data-f="reset_memory"><span>À l'enregistrement, la <strong>reproposer aux visiteurs qui l'ont déjà fermée</strong> <small class="muted">(utile après un changement de contenu)</small></span></label>
      <?php endif; ?>
    </div>

    <div class="cr-section">
      <strong>4. Contenu de la popin</strong>
      <?php $mediaSizes = ['desktop' => ['Ordinateur', '500 à 800 px de large'], 'mobile' => ['Mobile', '600 à 750 px de large, format portrait possible']];
      include __DIR__ . '/_media_fields.php'; ?>
    </div>
  </div>

  <div class="cr-foot">
    <?php if ($p['id']): ?><button class="btn btn-danger cr-delete-btn" form="cr-delete-form" data-confirm="Supprimer la popin « <?= e($p['name']) ?> » et ses statistiques ?"><?= admin_icon('trash') ?> Supprimer cette popin</button><?php endif; ?>
    <button type="button" class="btn btn-light lv-open" data-live-preview><?= admin_icon('eye') ?> Aperçu ordinateur / mobile</button>
    <a class="btn btn-light" href="<?= e(url('/admin/popins')) ?>">Annuler</a>
    <button class="btn">Enregistrer</button>
  </div>
</form>
<?php if ($p['id']): ?>
  <form method="post" action="<?= e(url('/admin/popins/delete')) ?>" id="cr-delete-form" hidden><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"></form>
<?php endif; ?>
<link rel="stylesheet" href="<?= e(asset('/widget/deepfind.css')) ?>">
<script src="<?= e(asset('/assets/editor-tools.js')) ?>"></script>
<script src="<?= e(asset('/assets/live-preview.js')) ?>"></script>
<script src="<?= e(asset('/assets/popins.js')) ?>"></script>
