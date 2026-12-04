<?php
/**
 * Paramètres › Moteur de recherche › Clic dans le champ vide : recherches populaires et premiers produits du moteur.
 * Inclus par _settings_form.php.
 */
use DeepFind\Settings;
use DeepFind\Widget\Suggest;

$fqMode = Suggest::queryMode();
$fqCount = max(1, min(Suggest::MAX_QUERIES, Settings::int('widget_focus_queries_count') ?: 6));
$fqList = Settings::get('widget_focus_queries_list');
$fpCount = Suggest::productCount();
$fpSort = Suggest::sort();
$fpStock = Settings::int('widget_focus_in_stock') === 1;
$fqPreview = $fqMode === 'auto' ? Suggest::popular(\DeepFind\Admin\Auth::lang(), $fqCount) : [];
?>
<div class="st-row st-row-long st-focus" data-st-focus>
  <div class="st-text"><label>Clic dans le champ de recherche vide</label>
    <small class="muted">Ce que la fenêtre DeepFind affiche quand le visiteur clique dans la barre de recherche, avant de taper. Dès qu'il tape (2 caractères par défaut), les résultats remplacent ces propositions ; s'il efface tout, elles reviennent. Rien de coché : la fenêtre ne s'ouvre qu'à la saisie.</small></div>

  <div class="st-focus-block" role="radiogroup" aria-labelledby="st-fq-title">
    <strong id="st-fq-title">Recherches populaires (cliquables)</strong>
    <?php foreach (Suggest::QUERY_MODES as $v => $lbl): ?>
      <label class="radio-line"><input type="radio" name="widget_focus_queries" value="<?= e($v) ?>" <?= $fqMode === $v ? 'checked' : '' ?>>
        <span><strong><?= e($lbl) ?></strong>
        <?php if ($v === 'auto'): ?><small class="muted">— les recherches des 30 derniers jours faites par au moins <?= Suggest::MIN_VISITORS ?> visiteurs, avec des résultats exacts (celles qui ressemblent à une donnée personnelle sont écartées).</small><?php endif; ?>
        <?php if ($v === 'list'): ?><small class="muted">— vous choisissez les recherches et leur ordre.</small><?php endif; ?></span></label>
    <?php endforeach; ?>
    <div class="st-fq-count">
      <label for="st-fq-count">Nombre affiché</label>
      <input id="st-fq-count" name="widget_focus_queries_count" value="<?= $fqCount ?>" inputmode="numeric" class="st-num"> <span class="st-unit">max. <?= Suggest::MAX_QUERIES ?></span>
    </div>
    <?php if ($fqMode === 'auto'): ?>
      <small class="muted st-fq-preview">Aujourd'hui : <?= $fqPreview ? e(implode(' · ', $fqPreview)) : 'aucune recherche assez fréquente pour l\'instant (rien ne s\'affiche).' ?></small>
    <?php endif; ?>
    <div class="st-fq-list">
      <label for="st-fq-list">Recherches à proposer (une par ligne)</label>
      <textarea id="st-fq-list" name="widget_focus_queries_list" rows="4" placeholder="palmes&#10;masque de plongée&#10;combinaison"><?= e($fqList) ?></textarea>
    </div>
  </div>

  <div class="st-focus-block">
    <strong class="st-focus-label">Produits proposés</strong>
    <div class="st-fp-row">
      <label for="st-fp-count">Nombre de produits</label>
      <input id="st-fp-count" name="widget_focus_count" value="<?= $fpCount ?>" inputmode="numeric" class="st-num"> <span class="st-unit">0 = aucun, max. <?= Suggest::MAX_PRODUCTS ?></span>
    </div>
    <div class="st-fp-row">
      <label for="st-fp-sort">Ordre</label>
      <select id="st-fp-sort" name="widget_focus_sort">
        <?php foreach (Suggest::SORTS as $k => $lbl): ?><option value="<?= e($k) ?>" <?= $fpSort === $k ? 'selected' : '' ?>><?= e($lbl) ?></option><?php endforeach; ?>
      </select>
    </div>
    <label class="radio-line st-fp-stock"><input type="hidden" name="widget_focus_in_stock" value="0"><input type="checkbox" name="widget_focus_in_stock" value="1" <?= $fpStock ? 'checked' : '' ?>>
      <span>En stock uniquement</span></label>
    <small class="muted">Les premiers produits du catalogue, choisis par le moteur avec les <strong>mêmes règles qu'une recherche</strong> : score métier, règles de boost valables pour toutes les recherches, produits désactivés ou absents du flux exclus.
      Ils s'affichent en grille, comme des résultats, sous les recherches populaires. Titre modifiable dans Paramètres › Variables (« Nos suggestions »).</small>
  </div>
</div>
