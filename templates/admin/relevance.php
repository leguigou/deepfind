<?php
use DeepFind\Search\Relevance;
$w = static fn (string $k) => e($values[$k] ?? '');
$toggle = static function (string $name, bool $on, string $title, string $help): void { ?>
    <label class="toggle toggle-block">
      <input type="checkbox" role="switch" name="<?= e($name) ?>" value="1" <?= $on ? 'checked' : '' ?>>
      <span class="toggle-track" aria-hidden="true"><span class="toggle-thumb"></span></span>
      <span class="toggle-text"><strong><?= e($title) ?></strong><small class="muted"><?= e($help) ?></small></span>
    </label>
<?php };
$radios = static function (string $name, array $options, string $current): void {
    foreach ($options as $k => [$label, $help]): ?>
      <label class="choice">
        <input type="radio" name="<?= e($name) ?>" value="<?= e($k) ?>" <?= $current === $k ? 'checked' : '' ?>>
        <span class="choice-text"><strong><?= e($label) ?></strong><small class="muted"><?= e($help) ?></small></span>
      </label>
    <?php endforeach;
};
?>
<?php $focus = 'search'; include __DIR__ . '/_ranking_explain.php'; ?>

<form method="post" action="<?= e(url('/admin/relevance/save')) ?>" class="form has-fixed-actions">
  <?= csrf_field() ?>

  <h2>1. Correspondance des mots</h2>
  <div class="card">
    <?php $radios('matching_mode', Relevance::MATCHING, (string) ($values['matching_mode'] ?? 'exact_then_approx')); ?>
    <div class="rel-opts rel-opts-sep">
      <div class="rel-opt">
        <div class="rel-opt-text"><label for="rel-min">Pertinence minimum</label>
          <small class="muted">Écarte les produits trop peu pertinents. 0 = désactivé. Réglez-le en regardant la colonne « Pertinence » de l'aperçu interne (ex. 0,5). Appliqué immédiatement.</small></div>
        <div class="rel-opt-ctrl"><input id="rel-min" name="min_relevance" value="<?= $w('min_relevance') ?>" inputmode="decimal" class="rel-num" placeholder="0"><span class="st-unit">0 à 1</span></div>
      </div>
    </div>
  </div>

  <h2>2. Importance des champs dans la recherche texte</h2>
  <p class="muted">Faites glisser les lignes (poignée ⠿), ou numérotez de 1 (le plus important) au dernier ; désactivez un champ pour qu'il ne soit plus cherchable.
    <strong>Pas de poids chiffré par champ</strong> : Meilisearch classe uniquement par <em>ordre</em> des champs. Pour que cet ordre pèse davantage, activez l'option ci-dessous. Appliqué immédiatement.</p>
  <table class="table compact rel-fields">
    <thead><tr><th class="ly-grip-col"></th><th class="num">Rang</th><th>Champ</th><th>Rôle</th><th>Cherchable</th></tr></thead>
    <tbody data-rank-list>
    <?php foreach ($fields as $i => $r): [$label, $help, $canDisable] = Relevance::FIELDS[$r['field']]; ?>
      <tr class="<?= $r['enabled'] ? '' : 'dim' ?>" draggable="true" data-rank-row>
        <td class="ly-grip"><span class="ly-handle" title="Faire glisser pour changer le rang"><?= admin_icon('grip-vertical') ?></span></td>
        <td class="num"><input type="number" name="fields[<?= e($r['field']) ?>][pos]" value="<?= $i + 1 ?>" min="1" max="20" class="rank" aria-label="Rang de <?= e($label) ?>"></td>
        <td><strong><?= e($label) ?></strong><br><code><?= e($r['field']) ?></code></td>
        <td class="muted"><?= e($help) ?></td>
        <td><?php if ($canDisable): ?><label class="toggle toggle-sm" data-dim-row><input type="checkbox" role="switch" name="fields[<?= e($r['field']) ?>][enabled]" value="1" <?= $r['enabled'] ? 'checked' : '' ?> aria-label="<?= e($label) ?> cherchable"><span class="toggle-track" aria-hidden="true"><span class="toggle-thumb"></span></span></label><?php else: ?><label class="toggle toggle-sm" title="Toujours cherchable"><input type="checkbox" role="switch" checked disabled aria-label="<?= e($label) ?> toujours cherchable"><span class="toggle-track" aria-hidden="true"><span class="toggle-thumb"></span></span><span class="toggle-text muted">toujours</span></label><input type="hidden" name="fields[<?= e($r['field']) ?>][enabled]" value="1"><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <div class="card rel-opts">
    <div class="rel-opt">
      <div class="rel-opt-text"><label for="rel-npw">Bonus « mot recherché au début du nom »</label>
        <small class="muted">0 = désactivé, 0,5 recommandé, 1 = fort. Un mot de la recherche en 1re position du nom vaut 1, en 2e 1/2, en 3e 1/3…
          Ex. « pompe paddle » : « Pompe électrique… » passe devant « Pack Paddle … (Pompe…) ».</small></div>
      <div class="rel-opt-ctrl"><input id="rel-npw" name="name_position_weight" value="<?= $w('name_position_weight') ?>" inputmode="decimal" class="rel-num" placeholder="0.5"><span class="st-unit">0 à 1</span></div>
    </div>
    <div class="rel-opt">
      <div class="rel-opt-text"><label for="rel-rw">Résultats réordonnés</label>
        <small class="muted">Le bonus ci-dessus s'applique aux N premiers résultats (100 = 5 pages du widget).</small></div>
      <div class="rel-opt-ctrl"><input id="rel-rw" name="rerank_window" value="<?= $w('rerank_window') ?>" inputmode="numeric" class="rel-num" placeholder="100"><span class="st-unit">résultats</span></div>
    </div>
    <div class="rel-opt">
      <div class="rel-opt-text"><label for="rel-af">Priorité au champ où le mot est trouvé</label>
        <small class="muted">Un produit dont le NOM contient le mot passe devant un produit qui ne le contient que dans sa description, même avec moins de fautes de frappe. Recommandé si des produits « hors sujet » remontent à cause de leur description.</small></div>
      <div class="rel-opt-ctrl"><label class="toggle"><input id="rel-af" type="checkbox" role="switch" name="attribute_first" value="1" <?= ($values['attribute_first'] ?? '0') === '1' ? 'checked' : '' ?>><span class="toggle-track" aria-hidden="true"><span class="toggle-thumb"></span></span></label></div>
    </div>
  </div>

  <div class="fixed-actions sticky-actions actions-end">
    <button class="btn">Enregistrer</button>
  </div>
</form>
