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
$fpMore = Settings::int('widget_focus_more') === 1;
$fpDisplay = Suggest::display();
$fpPageRule = Settings::int('widget_focus_page_rule') === 1;
$fpMax = max(Suggest::MAX_PRODUCTS, min(Suggest::MAX_TOTAL, Settings::int('widget_focus_max') ?: 96));
$fqPreview = $fqMode === 'auto' ? Suggest::popular(\DeepFind\Admin\Auth::lang(), $fqCount) : [];
$fqDays = Suggest::queryDays();
$fqMin = Suggest::queryMinVisitors();
$fqExclude = Settings::get('widget_focus_queries_exclude');
$fpRule = Suggest::rule() ?? ['match_all' => true, 'conditions' => []];
// champs proposés dans les conditions (mêmes que les carrousels et les campagnes)
$fpFields = [];
foreach (\DeepFind\Rules\CustomResults::fields(\DeepFind\Admin\Auth::lang()) as $code => [$fLabel, $fType]) {
    $fpFields[] = ['code' => $code, 'label' => $fLabel, 'type' => $fType, 'static' => \DeepFind\Rules\BoostRules::STATIC_VALUES[$code] ?? null];
}
?>
<div class="st-row st-row-long st-focus" data-st-focus data-fields="<?= e(\DeepFind\Text::json($fpFields)) ?>" data-rule="<?= e(\DeepFind\Text::json($fpRule)) ?>"
  data-values-url="<?= e(url('/admin/boost-rules/values')) ?>">
  <div class="st-text"><label>Clic dans le champ de recherche vide</label>
    <small class="muted">Ce que la fenêtre DeepFind affiche quand le visiteur clique dans la barre de recherche, avant de taper : des <strong>produits</strong>
      et, si vous le souhaitez, des recherches populaires. Dès qu'il tape (2 caractères par défaut), les résultats remplacent ces propositions ; s'il efface tout, elles reviennent.
      0 produit et aucune recherche : la fenêtre ne s'ouvre qu'à la saisie.</small></div>

  <div class="st-focus-block st-fp">
    <strong class="st-focus-label">Produits proposés</strong>
    <div class="st-fp-row">
      <label for="st-fp-count">Nombre de produits</label>
      <input id="st-fp-count" name="widget_focus_count" value="<?= $fpCount ?>" inputmode="numeric" class="st-num"> <span class="st-unit">0 = aucun, max. <?= Suggest::MAX_PRODUCTS ?></span>
    </div>
    <?php if ($fpCount === 0): ?><small class="st-fp-off">Aucun produit n'est proposé pour l'instant : indiquez un nombre (ex. 8).</small><?php endif; ?>
    <div class="st-fp-row">
      <label for="st-fp-display">Affichage</label>
      <select id="st-fp-display" name="widget_focus_display">
        <?php foreach (Suggest::DISPLAYS as $k => $lbl): ?><option value="<?= e($k) ?>" <?= $fpDisplay === $k ? 'selected' : '' ?>><?= e($lbl) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="st-fp-row">
      <label for="st-fp-sort">Ordre</label>
      <select id="st-fp-sort" name="widget_focus_sort">
        <?php foreach (Suggest::SORTS as $k => $lbl): ?><option value="<?= e($k) ?>" <?= $fpSort === $k ? 'selected' : '' ?>><?= e($lbl) ?></option><?php endforeach; ?>
      </select>
    </div>
    <label class="radio-line st-fp-stock"><input type="hidden" name="widget_focus_in_stock" value="0"><input type="checkbox" name="widget_focus_in_stock" value="1" <?= $fpStock ? 'checked' : '' ?>>
      <span>En stock uniquement</span></label>
    <label class="radio-line st-fp-more"><input type="hidden" name="widget_focus_more" value="0"><input type="checkbox" name="widget_focus_more" value="1" <?= $fpMore ? 'checked' : '' ?>>
      <span>Charger d'autres produits au défilement <small class="muted">— par lots du nombre ci-dessus : en bas de la grille, ou au bout du slider</small></span></label>
    <div class="st-fp-row st-fp-max">
      <label for="st-fp-max">Jusqu'à</label>
      <input id="st-fp-max" name="widget_focus_max" value="<?= $fpMax ?>" inputmode="numeric" class="st-num"> <span class="st-unit">produits au total (max. <?= Suggest::MAX_TOTAL ?>)</span>
    </div>
    <label class="radio-line st-fp-page"><input type="hidden" name="widget_focus_page_rule" value="0"><input type="checkbox" name="widget_focus_page_rule" value="1" <?= $fpPageRule ? 'checked' : '' ?>>
      <span>Selon la page visitée : appliquer les <a href="<?= e(url('/admin/page-rules')) ?>">Filtres par page</a>
        <small class="muted">— ex. sur une adresse contenant <code>/alimentation</code>, seulement les produits alimentaires, comme pour la recherche (« uniquement », « pré-coché » et « exclure » s'appliquent tous).</small></span></label>
    <div class="st-fp-rule" data-rule-root>
      <strong class="st-focus-label">Limiter aux produits qui… <small class="muted">(facultatif)</small></strong>
      <label class="check"><input type="radio" name="fp_match" value="all"><span>remplissent <strong>toutes</strong> les conditions</span></label>
      <label class="check"><input type="radio" name="fp_match" value="any"><span>remplissent <strong>au moins une</strong> condition</span></label>
      <div class="br-conds" data-conds></div>
      <button type="button" class="btn btn-light br-add-cond" data-add-cond>+ Ajouter une condition</button>
      <input type="hidden" name="widget_focus_rule" value="" data-rule-field>
    </div>
    <small class="muted">Les premiers produits du catalogue, choisis par le moteur avec les <strong>mêmes règles qu'une recherche</strong> : score métier, règles de boost valables pour toutes les recherches, produits désactivés ou absents du flux exclus.
      Les conditions (catégorie, marque, prix, remise, nouveauté…) fonctionnent comme dans les carrousels. Titre modifiable dans Paramètres › Variables (« Nos suggestions »).</small>
  </div>

  <div class="st-focus-block" role="radiogroup" aria-labelledby="st-fq-title">
    <strong id="st-fq-title">Recherches populaires <small class="muted">(facultatif, boutons cliquables au-dessus des produits)</small></strong>
    <?php foreach (Suggest::QUERY_MODES as $v => $lbl): ?>
      <label class="radio-line"><input type="radio" name="widget_focus_queries" value="<?= e($v) ?>" <?= $fqMode === $v ? 'checked' : '' ?>>
        <span><strong><?= e($lbl) ?></strong>
        <?php if ($v === 'auto'): ?><small class="muted">— recherches avec des résultats exacts, selon les critères ci-dessous (celles qui ressemblent à une donnée personnelle sont toujours écartées).</small><?php endif; ?>
        <?php if ($v === 'list'): ?><small class="muted">— vous choisissez les recherches et leur ordre.</small><?php endif; ?></span></label>
    <?php endforeach; ?>
    <div class="st-fq-count">
      <label for="st-fq-count">Nombre affiché</label>
      <input id="st-fq-count" name="widget_focus_queries_count" value="<?= $fqCount ?>" inputmode="numeric" class="st-num"> <span class="st-unit">max. <?= Suggest::MAX_QUERIES ?></span>
    </div>
    <div class="st-fq-auto">
      <div class="st-fp-row">
        <label for="st-fq-days">Période</label>
        <select id="st-fq-days" name="widget_focus_queries_days">
          <?php foreach (Suggest::PERIODS as $d => $lbl): ?><option value="<?= $d ?>" <?= $fqDays === $d ? 'selected' : '' ?>><?= e($lbl) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="st-fp-row">
        <label for="st-fq-min">Visiteurs différents, au moins</label>
        <input id="st-fq-min" name="widget_focus_queries_min" value="<?= $fqMin ?>" inputmode="numeric" class="st-num"> <span class="st-unit">min. <?= Suggest::MIN_VISITORS_FLOOR ?></span>
      </div>
      <label for="st-fq-exclude">Mots à exclure <small class="muted">(un par ligne : une recherche qui en contient un n'est pas proposée)</small></label>
      <textarea id="st-fq-exclude" name="widget_focus_queries_exclude" rows="3" placeholder="concurrent&#10;promo&#10;sav"><?= e($fqExclude) ?></textarea>
      <?php if ($fqMode === 'auto'): ?>
        <small class="muted st-fq-preview">Aujourd'hui : <?= $fqPreview ? e(implode(' · ', $fqPreview)) : 'aucune recherche ne remplit ces critères pour l\'instant (rien ne s\'affiche).' ?></small>
      <?php endif; ?>
    </div>
    <div class="st-fq-list">
      <label for="st-fq-list">Recherches à proposer (une par ligne)</label>
      <textarea id="st-fq-list" name="widget_focus_queries_list" rows="4" placeholder="palmes&#10;masque de plongée&#10;combinaison"><?= e($fqList) ?></textarea>
    </div>
  </div>
</div>
<script src="<?= e(asset('/assets/conditions.js')) ?>"></script>
<script src="<?= e(asset('/assets/focus-setting.js')) ?>"></script>
