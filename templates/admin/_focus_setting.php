<?php
/**
 * Paramètres › Widget sur le site › Clic dans le champ de recherche vide : recherches populaires et produits d'un carrousel.
 * Inclus par _settings_form.php.
 */
use DeepFind\Rules\Carousels;
use DeepFind\Settings;
use DeepFind\Widget\Suggest;

$fqMode = Suggest::queryMode();
$fqCount = max(1, min(Suggest::MAX_QUERIES, Settings::int('widget_focus_queries_count') ?: 6));
$fqList = Settings::get('widget_focus_queries_list');
$fpId = (int) Settings::get('widget_focus_products');
$fpCarousels = Carousels::all(\DeepFind\Admin\Auth::lang());
$fpMissing = $fpId > 0 && !in_array($fpId, array_column($fpCarousels, 'id'), true);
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
    <label for="st-fp" class="st-focus-label">Produits proposés</label>
    <?php if ($fpMissing): ?>
      <div class="flash flash-warn">Le carrousel choisi n'existe plus : aucun produit n'est proposé. Choisissez-en un autre.</div>
    <?php endif; ?>
    <select id="st-fp" name="widget_focus_products">
      <option value="0">— Aucun produit —</option>
      <?php foreach ($fpCarousels as $c): ?>
        <option value="<?= (int) $c['id'] ?>" <?= $c['id'] === $fpId ? 'selected' : '' ?>><?= e($c['name']) ?> (<?= e(mb_strtolower(explode(' :', Carousels::SOURCES[$c['source']])[0])) ?><?= $c['active'] ? '' : ', désactivé sur les pages' ?>)</option>
      <?php endforeach; ?>
    </select>
    <small class="muted">Les produits sont choisis comme dans ce carrousel (<a href="<?= e(url('/admin/carousels')) ?>">Recommandations › Carrousels</a>) : sélection manuelle, tendances, meilleures ventes, nouveautés, historique du visiteur…, <?= Suggest::MAX_PRODUCTS ?> au plus ; son titre s'affiche au-dessus.
      Le carrousel peut rester <strong>désactivé</strong> : il sert alors seulement de source, sans apparaître sur les pages. Ses vues et clics s'ajoutent à ses statistiques.
      Les sources liées à la page (produits similaires, achetés ensemble, page panier) ne donnent rien ici.</small>
  </div>
</div>
