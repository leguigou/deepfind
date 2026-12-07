<?php
/** @var array $b @var int $maxKb @var array $urlOps @var ?array $stats @var array $daily @var array $slots */
use DeepFind\Rules\SiteBanners;

$st = $b['id'] ? SiteBanners::status($b) : null;
$badges = ['live' => 'badge-ok', 'scheduled' => 'badge-info', 'ended' => 'badge-warn', 'off' => ''];
$maxDay = max(1, ...array_map(static fn ($d) => $d['views'], $daily ?: [['views' => 0]]));
?>
<p><a href="<?= e(url('/admin/site-banners')) ?>" class="cr-back">‹ Retour aux bannières du site</a></p>

<form method="post" action="<?= e(url('/admin/site-banners/save')) ?>" class="form cr-form pp-form sb-form" data-site-banner-form data-max-kb="<?= $maxKb ?>"
      data-banner="<?= e(\DeepFind\Text::json($b)) ?>" data-url-ops="<?= e(\DeepFind\Text::json($urlOps)) ?>"
      data-slots="<?= e(\DeepFind\Text::json(array_map(static fn ($sl) => ['id' => $sl['id'], 'note' => $sl['note'], 'where' => SiteBanners::INSERTS[$sl['insert_mode']] . ' ' . $sl['selector']], $slots))) ?>"
      data-upload-url="<?= e(url('/admin/site-banners/upload')) ?>" data-csrf="<?= e(\DeepFind\Admin\Auth::csrf()) ?>">
  <?= csrf_field() ?><input type="hidden" name="payload" value="">

  <div class="cr-head">
    <input class="cr-name" data-f="name" maxlength="190" placeholder="Écrire le nom interne (ex. Soldes d'hiver accueil)" aria-label="Nom interne" required>
    <?php if ($stats): ?>
      <div class="cr-kpis" title="30 derniers jours">
        <div><span class="kpi-label">Vues</span><span class="kpi-value"><?= fmt_n($stats['views']) ?></span></div>
        <div><span class="kpi-label">Clics</span><span class="kpi-value"><?= fmt_n($stats['clicks']) ?></span></div>
        <div><span class="kpi-label">CTR</span><span class="kpi-value"><?= $stats['ctr'] === null ? '—' : fmt_n($stats['ctr'], 1) . ' %' ?></span></div>
        <small class="muted">30 derniers jours</small>
      </div>
    <?php endif; ?>
  </div>

  <?php if ($daily && $stats && $stats['views'] > 0): ?>
    <div class="card sb-daily" aria-label="Vues et clics par jour, 30 derniers jours">
      <strong>Vues et clics par jour</strong> <small class="muted">(30 derniers jours ; barre = vues, nombre au survol)</small>
      <div class="sb-bars">
        <?php foreach ($daily as $d): ?>
          <span class="sb-bar" title="<?= e(date('d/m', (int) strtotime($d['day'])) . ' : ' . $d['views'] . ' vue(s), ' . $d['clicks'] . ' clic(s)') ?>">
            <span class="sb-bar-v" style="--h: <?= round(100 * $d['views'] / $maxDay) ?>%"></span>
            <?php if ($d['clicks'] > 0): ?><span class="sb-bar-c" style="--h: <?= round(100 * min($d['views'], $d['clicks']) / $maxDay) ?>%"></span><?php endif; ?>
          </span>
        <?php endforeach; ?>
      </div>
      <small class="muted sb-legend"><span class="sb-key sb-key-v"></span> vues <span class="sb-key sb-key-c"></span> clics</small>
    </div>
  <?php endif; ?>

  <div class="card cr-card">
    <div class="cr-row">
      <strong>Statut <?php if ($st): ?><span class="badge <?= $badges[$st] ?>"><?= e(SiteBanners::STATUSES[$st]) ?></span><?php endif; ?></strong>
      <label class="toggle"><input type="checkbox" role="switch" data-f="active" aria-label="Bannière active"><span class="toggle-track" aria-hidden="true"><span class="toggle-thumb"></span></span></label>
    </div>

    <?php $withTerms = false; $withPeriod = true; include __DIR__ . '/_terms_period.php'; ?>

    <div class="cr-section">
      <?php $pagesNoun = 'de bannière'; $pagesWho = 'La bannière s\'affiche'; include __DIR__ . '/_pages_fields.php'; ?>
    </div>

    <div class="cr-section">
      <strong>2. Emplacement sur la page</strong>
      <div class="grid2 ca-grid">
        <label>Emplacement
          <select data-f="slot_id">
            <?php foreach ($slots as $sl): ?><option value="<?= (int) $sl['id'] ?>"><?= e($sl['name']) ?></option><?php endforeach; ?>
            <option value="0">Autre (avancé) : saisir le sélecteur CSS</option>
          </select>
          <small class="muted sb-slot-note" data-slot-note></small></label>
        <label>Appareils
          <select data-f="device"><?php foreach (SiteBanners::DEVICES as $v => $l): ?><option value="<?= e($v) ?>"><?= e($l) ?></option><?php endforeach; ?></select></label>
      </div>
      <?php if (!$slots): ?><p class="muted small">Aucun emplacement nommé pour l'instant : un administrateur peut les créer dans
        <a href="<?= e(url('/admin/site-banner-slots')) ?>">Paramètres › Emplacements</a> (bloc et position), pour qu'il suffise ensuite de choisir un nom.</p><?php endif; ?>
      <div class="sb-custom" data-sb-custom hidden>
        <p class="muted small">Le bloc de la page où insérer la bannière, désigné par son <strong>identifiant</strong> (<code>#maincontent</code>) ou sa <strong>classe</strong>
          (<code>.category-view</code>). Pour le trouver : clic droit sur la zone de la page › <em>Inspecter</em>, puis relevez l'attribut <code>id</code> ou <code>class</code>.
          Pour un bloc utilisé souvent, mieux vaut créer un emplacement nommé dans <a href="<?= e(url('/admin/site-banner-slots')) ?>">Paramètres › Emplacements</a>.</p>
        <div class="grid2 ca-grid">
          <label>Sélecteur CSS du bloc
            <input data-f="selector" maxlength="300" placeholder="#deepfind-banniere" spellcheck="false" autocomplete="off"></label>
          <label>Position par rapport au bloc
            <select data-f="insert_mode"><?php foreach (SiteBanners::INSERTS as $v => $l): ?><option value="<?= e($v) ?>"><?= e($l) ?></option><?php endforeach; ?></select></label>
        </div>
      </div>
      <small class="muted">Si le bloc n'existe pas sur une page, la bannière n'y est pas affichée (le widget l'attend 10 secondes, le temps que la page se construise).
        Plusieurs bannières au même emplacement : dans l'ordre de la liste.</small>
    </div>

    <div class="cr-section">
      <strong>3. Contenu de la bannière</strong>
      <?php $mediaSizes = ['desktop' => ['Ordinateur', 'la largeur du bloc, ex. 1200 à 1600 px'], 'mobile' => ['Mobile', '750 à 900 px de large']];
      $mediaTarget = true;
      include __DIR__ . '/_media_fields.php'; ?>
    </div>

    <div class="cr-section">
      <strong>4. Style <small class="muted">(facultatif)</small></strong>
      <label>Classe(s) CSS ajoutée(s) à la bannière
        <input data-f="css_class" maxlength="500" spellcheck="false" autocomplete="off" placeholder="ex. container mb-4 promo-banner">
        <small class="muted">Classes de votre thème ou les vôtres, séparées par des espaces (lettres, chiffres, <code>- _ : / [ ] . % # !</code>). La bannière a toujours
          <code>df-site-banner</code> et <code>df-site-banner-<?= $b['id'] ?: 'N' ?></code>.</small></label>
      <div class="bn-code-head"><span>CSS personnalisé</span></div>
      <textarea data-f="custom_css" class="bn-code-area" rows="6" spellcheck="false" placeholder=".df-site-banner-<?= $b['id'] ?: 'N' ?> { margin: 16px 0; border-radius: 12px; overflow: hidden; }&#10;@media (max-width: 900px) { .df-site-banner-<?= $b['id'] ?: 'N' ?> { margin: 8px 0; } }"></textarea>
      <small class="muted">Inséré tel quel sur les pages où la bannière s'affiche (balises, <code>@import</code> et expressions retirés). Visez
        <code>.df-site-banner-<?= $b['id'] ?: 'N' ?></code> pour ne toucher que cette bannière. Des propriétés seules, sans sélecteur ni accolades
        (ex. <code>margin: 0 auto; max-width: 1536px;</code>), s'appliquent directement à la bannière.</small>
    </div>
  </div>

  <div class="cr-foot">
    <?php if ($b['id']): ?>
      <button class="btn btn-danger cr-delete-btn" form="cr-delete-form" data-confirm="Supprimer la bannière « <?= e($b['name']) ?> » et ses statistiques ?"><?= admin_icon('trash') ?> Supprimer</button>
      <button class="btn btn-light" form="sb-duplicate-form" title="Créer une copie désactivée (les modifications non enregistrées ne sont pas copiées)"><?= admin_icon('copy') ?> Dupliquer</button>
    <?php endif; ?>
    <a class="btn btn-light" href="<?= e(url('/admin/site-banners')) ?>">Annuler</a>
    <button class="btn">Enregistrer</button>
  </div>
</form>
<?php if ($b['id']): ?>
  <form method="post" action="<?= e(url('/admin/site-banners/delete')) ?>" id="cr-delete-form" hidden><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $b['id'] ?>"></form>
  <form method="post" action="<?= e(url('/admin/site-banners/duplicate')) ?>" id="sb-duplicate-form" hidden><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $b['id'] ?>"></form>
<?php endif; ?>
<script src="<?= e(asset('/assets/editor-tools.js')) ?>"></script>
<script src="<?= e(asset('/assets/site-banners.js')) ?>"></script>
