<?php
/** @var array $l @var array $fields @var array $others @var array $samples @var array<string,int> $maxes @var string $lang */
use DeepFind\Rules\Labels;

$presets = [
    'Pastille rouge' => "background: #e30613;\ncolor: #fff;\nborder-radius: 999px;\npadding: 4px 10px;\nfont-weight: 700;",
    'Contour' => "background: #fff;\ncolor: #1d2b4f;\nborder: 1px solid #1d2b4f;\nborder-radius: 999px;\npadding: 3px 10px;\nfont-weight: 600;",
    'Noir' => "background: #111;\ncolor: #fff;\nborder-radius: 2px;\npadding: 4px 8px;\nfont-weight: 700;\ntext-transform: uppercase;\nletter-spacing: .04em;",
    'Vert' => "background: #2e7d32;\ncolor: #fff;\nborder-radius: 4px;\npadding: 3px 8px;\nfont-weight: 600;",
    'Jaune' => "background: #ffd400;\ncolor: #111;\nborder-radius: 4px;\npadding: 3px 8px;\nfont-weight: 700;",
    'Rond' => "background: #e30613;\ncolor: #fff;\nwidth: 48px;\nheight: 48px;\nborder-radius: 50%;\ndisplay: grid;\nplace-items: center;\npadding: 0;\nfont-size: 13px;\nfont-weight: 800;",
];
$othersCss = '';
foreach ($others as $o) {
    $othersCss .= '.lb-preview .df-lbl.df-lbl-' . (int) $o['id'] . '{' . $o['css'] . "}\n"; // déjà nettoyé (ni balise, ni accolade)
}
$othersJs = array_map(static fn ($o) => ['id' => $o['id'], 'text' => $o['text'], 'pos' => $o['position'], 'priority' => $o['priority'], 'name' => $o['name']], $others);
?>
<link rel="stylesheet" href="<?= e(asset('/widget/deepfind.css')) ?>">
<?php if ($othersCss !== ''): ?><style><?= $othersCss ?></style><?php endif; ?>
<style>.lb-preview .df-lbls { padding: <?= (int) ($inset ?? Labels::INSET_DEFAULT) ?>px; }</style>
<p><a href="<?= e(url('/admin/labels')) ?>" class="cr-back">‹ Retour aux libellés</a></p>

<form method="post" action="<?= e(url('/admin/labels/save')) ?>" class="form lb-form" data-label-form
      data-label="<?= e(\DeepFind\Text::json($l)) ?>" data-fields="<?= e(\DeepFind\Text::json($fields)) ?>" data-values-url="<?= e(url('/admin/boost-rules/values')) ?>"
      data-samples="<?= e(\DeepFind\Text::json($samples)) ?>" data-matched="<?= (int) ($matched ?? 0) ?>" data-samples-url="<?= e(url('/admin/labels/samples')) ?>" data-others="<?= e(\DeepFind\Text::json($othersJs)) ?>" data-maxes="<?= e(\DeepFind\Text::json($maxes)) ?>">
  <?= csrf_field() ?><input type="hidden" name="payload" value="">

  <div class="cr-head">
    <input class="cr-name" data-f="name" maxlength="190" placeholder="Écrire le nom interne (ex. Promotion)" title="Facultatif : par défaut, le texte affiché" aria-label="Nom interne">
  </div>

  <div class="lb-layout">
    <div class="lb-main">
      <div class="card cr-card">
        <div class="cr-row lb-status" data-lb-status>
          <strong>Statut</strong>
          <label class="toggle"><input type="checkbox" role="switch" data-f="active" aria-label="Libellé actif"><span class="toggle-track" aria-hidden="true"><span class="toggle-thumb"></span></span>
            <span class="toggle-text lb-state" data-lb-state aria-hidden="true"></span></label>
        </div>

        <?php $withTerms = false; $withPeriod = true; include __DIR__ . '/_terms_period.php'; ?>

        <div class="cr-section">
          <strong>1. Texte affiché</strong>
          <input data-f="text" maxlength="60" placeholder="ex. Exclu web" aria-label="Texte affiché" required>
          <div class="lb-vars">
            <select data-var-code aria-label="Variable à insérer">
              <optgroup label="Produit">
                <?php foreach (Labels::FIXED_VARS as $vc => $vl): ?><option value="<?= e($vc) ?>"><?= e($vl) ?></option><?php endforeach; ?>
              </optgroup>
              <?php $attrVars = array_filter($fields, static fn ($fd) => str_starts_with($fd['code'], 'attr.')); ?>
              <?php if ($attrVars !== []): ?><optgroup label="Attributs du flux">
                <?php foreach ($attrVars as $fd): ?><option value="<?= e(substr($fd['code'], 5)) ?>"><?= e($fd['label']) ?></option><?php endforeach; ?>
              </optgroup><?php endif; ?>
            </select>
            <select data-var-case aria-label="Casse">
              <option value="">Telle quelle</option>
              <?php foreach (Labels::CASES as $ck => $cl): ?><option value="<?= e($ck) ?>"><?= e($cl) ?></option><?php endforeach; ?>
            </select>
            <button type="button" class="btn btn-sm" data-var-insert>+ Insérer la variable</button>
          </div>
          <small class="muted">Variables remplacées pour chaque produit : <code><?= e(Labels::VAR_DISCOUNT) ?></code> = remise (« -<?= e(Labels::VAR_DISCOUNT) ?>% » donne « -20% »), <code>{marque}</code>, <code>{nom}</code> ou un attribut du flux par son code (ex. <code>{bon_achat}</code>). Casse : <code>{bon_achat|majuscules}</code>, <code>|minuscules</code> ou <code>|capitale</code>. Si la valeur est vide ou absente du flux pour un produit, le libellé n'y est pas affiché.</small>
        </div>

        <div class="cr-section">
          <strong>2. Produits concernés</strong>
          <label class="check"><input type="radio" name="lb_match" value="all" checked><span>Les produits remplissent <strong>toutes</strong> les conditions</span></label>
          <label class="check"><input type="radio" name="lb_match" value="any"><span>Les produits remplissent <strong>au moins une</strong> condition</span></label>
          <div data-conds class="br-conds"></div>
          <button type="button" class="btn btn-light br-add-cond" data-add-cond>+ Ajouter une condition</button>
          <small class="muted">Mêmes conditions que les règles de boost : marque, catégorie, attributs du flux, prix, remise, stock, nouveauté…</small>
        </div>

        <div class="cr-section">
          <strong>3. Emplacement sur l'image</strong>
          <div class="lb-pos">
            <div class="lb-grid" role="radiogroup" aria-label="Emplacement sur l'image">
              <?php foreach (Labels::POSITIONS as $code => $label): ?>
                <label class="lb-cell" title="<?= e($label) ?>"><input type="radio" name="lb_position" value="<?= e($code) ?>" aria-label="<?= e($label) ?>"><span></span></label>
              <?php endforeach; ?>
            </div>
            <p class="muted small">Cliquez sur une case. Plusieurs libellés au même emplacement s'empilent, dans l'ordre de priorité ; le nombre affiché par produit se règle pour chaque emplacement, dans la liste.
              <br><strong data-pos-label></strong></p>
          </div>
        </div>

        <div class="cr-section">
          <strong>4. Style</strong>
          <div class="lb-presets" aria-label="Styles prêts à l'emploi">
            <span class="muted small">Partir d'un modèle :</span>
            <?php foreach ($presets as $name => $css): ?>
              <button type="button" class="btn btn-sm btn-light" data-preset="<?= e($css) ?>"><?= e($name) ?></button>
            <?php endforeach; ?>
          </div>
          <div class="lb-quick">
            <label>Fond <input type="color" data-quick="background"></label>
            <label>Texte <input type="color" data-quick="color"></label>
            <label>Arrondi <select data-quick="border-radius">
              <option value="">—</option><option value="0">Carré</option><option value="4px">Léger</option><option value="8px">Moyen</option><option value="999px">Pilule</option>
            </select></label>
            <label>Taille <select data-quick="font-size">
              <option value="">—</option><option value="11px">Petite</option><option value="12px">Normale</option><option value="14px">Grande</option><option value="16px">Très grande</option>
            </select></label>
          </div>
          <label>CSS du libellé
            <textarea data-f="css" rows="9" class="code lb-css" spellcheck="false" autocomplete="off" placeholder="background: #e30613;&#10;color: #fff;"></textarea>
            <small class="muted">Déclarations CSS seulement, une par ligne (ex. <code>background: #e30613;</code>, <code>border: 1px solid #fff;</code>, <code>text-transform: uppercase;</code>).
              Elles s'appliquent à ce libellé uniquement ; l'aperçu se met à jour pendant la saisie.</small>
          </label>
        </div>
      </div>
      <div class="cr-foot">
        <a class="btn btn-light" href="<?= e(url('/admin/labels')) ?>">Annuler</a>
        <button class="btn">Enregistrer</button>
      </div>
    </div>

    <aside class="lb-side">
      <div class="card lb-preview-card">
        <strong>Aperçu en direct</strong>
        <div class="lb-preview" data-preview>
          <div class="df-card">
            <div class="df-media" data-pv-media><img class="df-img" data-pv-img alt=""></div>
            <div class="df-brand" data-pv-brand></div>
            <div class="df-name" data-pv-name>Nom du produit</div>
            <div class="df-price"><span class="df-final" data-pv-price></span></div>
          </div>
        </div>
        <div class="lb-nav">
          <button type="button" class="icon-btn" data-pv-prev aria-label="Produit précédent">‹</button>
          <small class="muted" data-pv-info></small>
          <button type="button" class="icon-btn" data-pv-next aria-label="Produit suivant">›</button>
        </div>
        <p class="lb-matched" data-pv-matched aria-live="polite"></p>
        <?php if ($others): ?>
          <label class="check"><input type="checkbox" data-pv-others><span>Afficher aussi les autres libellés actifs
            <small class="muted">(maximum de chaque emplacement appliqué selon la priorité)</small></span></label>
        <?php endif; ?>
        <p class="muted small">Produits d'exemple du catalogue : en premier, ceux qui remplissent les conditions <strong>en cours de saisie</strong> (mis à jour à chaque changement, sans enregistrer).
          Le rendu final dépend aussi du thème du site.</p>
      </div>
    </aside>
  </div>
</form>
<style data-lb-live></style>
<script src="<?= e(asset('/assets/editor-tools.js')) ?>"></script>
<script src="<?= e(asset('/assets/conditions.js')) ?>"></script>
<script src="<?= e(asset('/assets/labels.js')) ?>"></script>
