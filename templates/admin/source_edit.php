<?php use DeepFind\Admin\Auth; ?>
<?php
$id = (int) $source['id'];
$isProducts = $source['kind'] === 'products';
$kindLabel = $isProducts ? 'Flux produits' : 'Flux articles de blog';
?>
<?php if ($id): ?>
<section class="card src-status <?= $source['active'] ? 'is-on' : 'is-off' ?>" aria-label="État de la source">
  <form method="post" action="<?= e(url('/admin/sources/active')) ?>" class="src-switch">
    <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="active" value="<?= $source['active'] ? '0' : '1' ?>">
    <label class="toggle">
      <input type="checkbox" role="switch" <?= $source['active'] ? 'checked' : '' ?> data-autosubmit data-src-active aria-describedby="src-active-help">
      <span class="toggle-track" aria-hidden="true"><span class="toggle-thumb"></span></span>
      <span class="toggle-text"><strong><?= $source['active'] ? 'Source active' : 'Source désactivée' ?></strong>
        <small id="src-active-help" class="muted"><?= $source['active'] ? 'Les imports planifiés tournent.' : 'Aucun import automatique. Le lancement manuel reste possible.' ?></small></span>
    </label>
    <noscript><button class="btn btn-sm btn-light"><?= $source['active'] ? 'Désactiver' : 'Activer' ?></button></noscript>
  </form>
  <dl class="src-facts">
    <div><dt>Type</dt><dd><?= e($kindLabel) ?> · <?= e(strtoupper((string) $source['lang'])) ?></dd></div>
    <div><dt>Dernier import</dt><dd><?php if ($lastRun): ?><?= badge((string) $lastRun['status']) ?>
      <a href="<?= e(url('/admin/imports/view', ['id' => $lastRun['id']])) ?>"><?= fmt_dt((string) ($lastRun['finished_at'] ?? $lastRun['created_at'])) ?></a><?php if ((int) $lastRun['items_indexed'] > 0): ?> <span class="muted">· <?= fmt_n((int) $lastRun['items_indexed']) ?> indexés</span><?php endif; ?>
      <?php else: ?><span class="muted">jamais</span><?php endif; ?></dd></div>
    <div><dt>Prochain import</dt><dd><?php if (!$source['active']): ?><span class="muted">aucun (source désactivée)</span>
      <?php elseif ($nextRun): ?><?= e($nextRun[0]->format('d/m H:i')) ?> <span class="muted">· <?= e($nextRun[1]) ?></span>
      <?php else: ?><span class="muted">aucun planifié</span><?php endif; ?></dd></div>
  </dl>
  <div class="src-actions">
    <a class="btn btn-sm btn-light" href="<?= e(url('/admin/sources/mapping', ['id' => $id])) ?>"><?= admin_icon('hierarchy') ?> Mapping visuel</a>
    <a class="btn btn-sm btn-light" href="<?= e(url('/admin/sources/test', ['id' => $id])) ?>"><?= admin_icon('eye') ?> Tester</a>
    <form method="post" action="<?= e(url('/admin/sources/import')) ?>"><?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="type" value="full">
      <button class="btn btn-sm" data-confirm="Lancer maintenant un import complet de <?= e($source['code']) ?> ?"><?= admin_icon('download') ?> Importer maintenant</button></form>
  </div>
</section>
<?php endif; ?>

<form method="post" action="<?= e(url('/admin/sources/save')) ?>" class="form src-form">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= $id ?>">
  <input type="hidden" name="kind" value="<?= e($source['kind']) ?>">
  <?php if ($id): ?>
    <?php if ($source['active']): ?><input type="hidden" name="active" value="1"><?php endif; ?>
  <?php endif; ?>

  <fieldset class="card">
    <legend>1. Fichier du flux</legend>
    <div class="grid2">
      <label>Code de la source <input name="code" value="<?= e($source['code']) ?>" placeholder="magento_fr" required pattern="[a-z0-9_\-]+">
        <small class="muted">Lettres minuscules, chiffres, - et _ (ex. produits_fr).</small></label>
      <label>Langue
        <select name="lang"><?php foreach (Auth::langs() as $l): ?><option <?= $source['lang'] === $l ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
      </label>
    </div>
    <label>Flux complet
      <input name="url" value="<?= e($source['url']) ?>" placeholder="https://www.example.com/media/feeds/search_fr.xml.gz" required>
      <small class="muted">Adresse http(s), ou chemin d'un fichier sur le serveur (dossiers autorisés : FEED_LOCAL_DIRS).</small></label>
    <?php if ($isProducts): ?>
    <label>Flux delta <span class="muted">(facultatif)</span>
      <input name="delta_url" value="<?= e($source['delta_url']) ?>" placeholder="https://www.example.com/media/feeds/search_fr_delta.xml">
      <small class="muted">Mises à jour rapides : stock, prix, suppressions.</small></label>
    <?php endif; ?>
    <?php if (!$id): ?>
    <label class="toggle toggle-sm"><input type="checkbox" role="switch" name="active" <?= $source['active'] ? 'checked' : '' ?>><span class="toggle-track" aria-hidden="true"><span class="toggle-thumb"></span></span><span class="toggle-text">Source active (les imports planifiés ne tournent que si la source est active)</span></label>
    <?php endif; ?>
  </fieldset>

  <fieldset class="card src-access" data-src-access data-check-url="<?= e(url('/admin/sources/check')) ?>">
    <legend>2. Accès au flux</legend>
    <p class="muted small">Le flux contient des données confidentielles (marge) : protégez-le côté serveur (mot de passe .htaccess, jeton, filtrage d'adresse IP).</p>
    <div class="grid2">
      <label>Utilisateur (protection .htaccess / .htpasswd)
        <input name="auth_user" value="<?= e((string) ($source['auth_user'] ?? '')) ?>" autocomplete="off" placeholder="(flux non protégé)"></label>
      <div>
        <label>Mot de passe
          <input type="password" name="auth_password" value="" autocomplete="new-password"
            placeholder="<?= $hasPassword ? '•••••••• enregistré (laisser vide pour le conserver)' : '' ?>"></label>
        <?php if ($hasPassword && !$passwordReadable): ?><small class="ko">Mot de passe enregistré illisible (APP_SECRET a changé) : saisissez-le de nouveau.</small><?php endif; ?>
        <?php if ($hasPassword): ?>
          <label class="check small"><input type="checkbox" name="auth_password_clear" value="1"><span>Supprimer le mot de passe enregistré</span></label>
        <?php endif; ?>
      </div>
    </div>
    <small class="muted">Le mot de passe est chiffré dans la base et n'est jamais réaffiché. Il n'est envoyé qu'au serveur du flux (jamais à un autre site en cas de redirection).</small>
    <details class="src-headers"<?= trim((string) $source['auth_header']) !== '' ? ' open' : '' ?>>
      <summary>En-têtes HTTP supplémentaires (jeton…), facultatif</summary>
      <label>Un par ligne
        <textarea name="auth_header" rows="2" placeholder="Authorization: Bearer xxxxx"><?= e($source['auth_header']) ?></textarea></label>
    </details>
    <div class="src-check">
      <button type="button" class="btn btn-light" data-src-check>Tester la connexion</button>
      <span class="muted small">Vérifie l'accès au flux complet<?= $source['kind'] === 'products' ? ' et au flux delta' : '' ?> avec les valeurs saisies, sans enregistrer ni télécharger tout le fichier.</span>
    </div>
    <div class="src-check-results" data-src-check-results aria-live="polite"></div>
  </fieldset>
  <fieldset class="card">
    <legend>3. Planification des imports</legend>
    <?php if ($id && !$source['active']): ?><p class="flash flash-warn">Source désactivée : ces horaires sont conservés mais ne s'appliquent pas. Réactivez la source en haut de la page.</p><?php endif; ?>
    <p class="muted small">Heures du serveur (<?= e(date_default_timezone_get()) ?>). Le planificateur doit tourner chaque minute
      (<code>* * * * * php bin/console schedule:run</code>, voir README). Format libre : cron standard « minute heure jour mois jour-semaine ».</p>
    <?php
    $schedRows = ['cron_full' => ['Import complet', \DeepFind\Import\Cron::PRESETS_FULL]];
    if ($isProducts) {
        $schedRows['cron_delta'] = ['Import delta (stock / prix)', \DeepFind\Import\Cron::PRESETS_DELTA];
    }
    foreach ($schedRows as $col => [$label, $presets]):
        $cur = (string) ($source[$col] ?? '');
        $isPreset = array_key_exists($cur, $presets);
        $next = \DeepFind\Import\Cron::nextRuns($cur, 3); ?>
      <div class="grid3 sched-row">
        <label><?= e($label) ?>
          <select data-cron-preset="<?= e($col) ?>">
            <?php foreach ($presets as $expr => $pl): ?><option value="<?= e($expr) ?>" <?= $isPreset && $cur === $expr ? 'selected' : '' ?>><?= e($pl) ?></option><?php endforeach; ?>
            <option value="__custom" <?= $isPreset ? '' : 'selected' ?>>Personnalisé…</option>
          </select>
        </label>
        <label>Expression cron
          <input name="<?= e($col) ?>" id="<?= e($col) ?>" value="<?= e($cur) ?>" placeholder="(désactivé)" class="code" spellcheck="false">
        </label>
        <div class="muted sched-next"><?php if ($cur === ''): ?>Aucune exécution automatique.<?php elseif ($next): ?>Prochaines exécutions :<br><?= e(implode(' · ', array_map(static fn ($d) => $d->format('d/m H:i'), $next))) ?>
          <?php else: ?><span class="ko">Expression invalide ou sans exécution dans l'année.</span><?php endif; ?>
          <?php if ($col === 'cron_delta' && trim((string) $source['delta_url']) === '' && $cur !== ''): ?><br><span class="ko">Aucune URL de flux delta : la planification delta est ignorée.</span><?php endif; ?></div>
      </div>
    <?php endforeach; ?>
  </fieldset>

  <fieldset class="card">
    <legend>4. Mapping</legend>
    <?php if ($id): ?>
    <div class="src-map">
      <p>Le <strong>mapping visuel</strong> analyse le fichier et associe chaque champ DeepFind à une balise du flux, avec des exemples de valeurs. C'est la méthode conseillée.</p>
      <a class="btn btn-sm" href="<?= e(url('/admin/sources/mapping', ['id' => $id])) ?>"><?= admin_icon('hierarchy') ?> Ouvrir le mapping visuel</a>
    </div>
    <?php else: ?>
    <p class="flash flash-info">Enregistrez d'abord la source (code + adresse du flux) : le mapping visuel analysera ensuite le fichier.</p>
    <?php endif; ?>
    <details class="src-json"<?= $id ? '' : ' open' ?>>
      <summary>Mode avancé : mapping en JSON</summary>
      <label>Correspondance entre votre flux et les champs internes
        <textarea name="mapping" rows="22" class="code" spellcheck="false"><?= e($source['mapping']) ?></textarea></label>
      <?php if ($id): ?><p><button class="btn btn-sm btn-light" formaction="<?= e(url('/admin/sources/test', ['id' => $id])) ?>">Tester ce JSON (sans enregistrer)</button></p><?php endif; ?>
      <details class="help">
        <summary>Aide : champs internes disponibles</summary>
          <p>Chaque champ interne se mappe avec <code>{"path": "chemin", "transform": ["…"]}</code>. Chemins : <code>name</code>, <code>prices/final</code>,
    <code>@id</code> (attribut), <code>category/@path</code>, <code>.</code> (texte), ou XPath (<code>g:price</code>, <code>attribute[@code='color']</code>).
    Valeur fixe : <code>{"value": "simple"}</code>.</p>
  <p>Transformations : <code>trim, lowercase, uppercase, ucfirst, strip_html, to_float, to_int, to_bool, divide:100, multiply:N, default:X, split:|, prefix:X, suffix:X, replace:A|B, truncate:N, date_iso</code>.</p>
  <table class="table compact">
    <thead><tr><th>Champ</th><th>Type</th></tr></thead>
    <tbody><?php foreach ($fields as $f => $t): ?><tr><td><code><?= e($f) ?></code></td><td><?= e($t) ?></td></tr><?php endforeach; ?></tbody>
  </table>
  <?php if ($source['kind'] === 'products'): ?>
  <p><strong>Variantes</strong> : <code>"variant_mode": "nested"</code> (enfants dans <code>&lt;variants&gt;</code>) ou <code>"flat"</code>
    (enfants sur leurs propres lignes avec <code>parent_id</code> ; <code>"parent_match": "id"</code> ou <code>"sku"</code>).
    Champs de variante : <?= e(implode(', ', array_keys($variantFields))) ?>.</p>
  <p><strong>Attributs filtrables</strong> : bloc <code>attributes</code> (liste générique code/libellé/valeur) et/ou
    <code>extra_attributes</code> : <code>{"couleur": {"path": "color", "label": "Couleur", "filterable": true}}</code>.</p>
  <?php endif; ?>
      </details>
    </details>
  </fieldset>

  <div class="cr-foot">
    <?php if ($id): ?>
      <button class="btn btn-danger cr-delete-btn" form="cr-delete-form" data-confirm="Supprimer définitivement cette source ?"><?= admin_icon('trash') ?> Supprimer la source</button>
    <?php endif; ?>
    <button class="btn btn-light" name="to_mapping" value="1">Enregistrer et ouvrir le mapping visuel</button>
    <button class="btn">Enregistrer</button>
  </div>
</form>

<?php if ($source['id']): ?>
<form method="post" action="<?= e(url('/admin/sources/delete')) ?>" id="cr-delete-form" hidden>
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $source['id'] ?>">
</form>
<?php endif; ?>


<script src="<?= e(asset('/assets/source-edit.js')) ?>"></script>
