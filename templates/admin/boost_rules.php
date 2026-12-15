<?php
/** @var array $rules @var array $fields @var string $lang @var array<string, array> $skuProducts @var array $attrLabels */
use DeepFind\Rules\BoostRules;

$fmtBoost = static fn (float $b) => '×' . rtrim(rtrim(number_format($b, 2, ',', ''), '0'), ',');
$copyTargets = array_values(array_filter(\DeepFind\Project::all(), static fn ($p) => (int) $p['id'] !== \DeepFind\Project::id()));
?>
<div class="page-head">
  <p class="muted br-intro">Langue <?= e(strtoupper($lang)) ?>. Une règle <strong>multiplie la pertinence</strong> des produits qui remplissent ses conditions :
    <strong>1</strong> = neutre, <strong>1,5</strong> ou <strong>2</strong> = plus haut, <strong>0,5</strong> = plus bas, <strong>0</strong> = en fin de liste.
    Sans terme de recherche, elle s'applique à toutes les recherches. Effet immédiat, en tri « pertinence », sur les
    <a href="<?= e(url('/admin/relevance')) ?>">premiers résultats réordonnés</a>. Vérifiez le résultat dans l'<a href="<?= e(url('/admin/preview')) ?>">aperçu interne</a>.</p>
  <button type="button" class="btn" data-br-open>+ Ajouter une règle</button>
</div>

<?php if ($rules): ?>
<div class="br-bulk" data-br-bulk>
  <span class="small" data-br-count aria-live="polite">Aucune règle cochée</span>
  <button type="button" class="btn btn-sm btn-light" data-dialog-open="br-copy-dialog" data-br-copy disabled
    <?= $copyTargets ? '' : 'data-br-noproject title="Un seul projet : créez-en un autre dans Projets"' ?>><?= admin_icon('upload') ?> Copier la sélection vers un projet…</button>
</div>
<?php endif; ?>
<div class="table-scroll">
<table class="table br-table">
  <thead><tr><th class="br-check"><?php if ($rules): ?><input type="checkbox" data-br-all aria-label="Cocher toutes les règles"><?php endif; ?></th><th>Statut</th><th>Nom</th><th class="num">Boost</th><th>Termes de recherche</th><th>Conditions</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rules as $r): ?>
    <tr class="<?= $r['active'] ? '' : 'dim-soft' ?>">
      <td class="br-check"><input type="checkbox" name="ids[]" value="<?= (int) $r['id'] ?>" form="br-copy-form" data-br-pick aria-label="Cocher la règle <?= e($r['name']) ?>"></td>
      <td>
        <form method="post" action="<?= e(url('/admin/boost-rules/toggle')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
          <label class="toggle toggle-sm"><input type="checkbox" role="switch" data-autosubmit <?= $r['active'] ? 'checked' : '' ?> aria-label="Activer la règle <?= e($r['name']) ?>"><span class="toggle-track" aria-hidden="true"><span class="toggle-thumb"></span></span></label>
          <noscript><button class="btn btn-sm">Basculer</button></noscript>
        </form>
      </td>
      <td><strong><?= e($r['name']) ?></strong></td>
      <td class="num"><span class="badge <?= $r['boost'] > 1 ? 'badge-ok' : ($r['boost'] < 1 ? 'badge-ko' : 'badge-info') ?>"><?= e($fmtBoost($r['boost'])) ?></span></td>
      <td><?php if ($r['terms'] === []): ?><span class="muted">Toutes les recherches</span><?php else: ?>
        <div class="chips"><?php foreach ($r['terms'] as $t): ?><span class="chip" title="<?= $t['match'] === 'broad' ? 'Correspondance large' : 'Correspondance exacte' ?>"><span class="chip-ico"><?= $t['match'] === 'broad' ? '≈' : '=' ?></span><?= e($t['term']) ?></span><?php endforeach; ?></div>
      <?php endif; ?>
        <?php if ($r['pages'] !== []): ?><div class="small br-pages"><span class="muted">Pages :</span> <?= e(implode(' ou ', array_map(static fn ($u) => (\DeepFind\Rules\PageRules::URL_OPS[$u['match']] ?? $u['match']) . ' « ' . $u['text'] . ' »', $r['pages']))) ?></div><?php endif; ?></td>
      <td class="br-desc"><?= e(BoostRules::describe($r, $lang)) ?>
        <?php $prods = []; foreach ($r['conditions'] as $cd) { if (($cd['field'] ?? '') === 'sku') { foreach ((array) ($cd['values'] ?? []) as $sv) { $prods[mb_strtoupper(trim((string) $sv), 'UTF-8')] = (string) $sv; } } }
        if ($prods !== []): ?>
          <ul class="br-prods">
          <?php foreach (array_slice($prods, 0, 20, true) as $up => $sv): $doc = $skuProducts[$up] ?? null; ?>
            <li><?php if ($doc === null): ?><code><?= e($sv) ?></code> <span class="badge badge-ko">introuvable dans le catalogue</span>
              <?php else: ?><button type="button" class="br-prod" data-dialog-open="br-p-<?= e(md5($up)) ?>" title="Voir la fiche du produit">
                <?php if (!empty($doc['image'])): ?><img src="<?= e((string) $doc['image']) ?>" alt="" loading="lazy"><?php endif; ?>
                <span><strong><?= e((string) $doc['name']) ?></strong><small class="muted"><?= e($sv) ?><?= !empty($doc['brand']) ? ' · ' . e((string) $doc['brand']) : '' ?>
                  · <?= fmt_n((float) ($doc['final_price'] ?? 0), 2) ?> €<?= empty($doc['in_stock']) ? ' · rupture' : '' ?></small></span></button><?php endif; ?></li>
          <?php endforeach; ?>
          <?php if (count($prods) > 20): ?><li class="muted small">et <?= count($prods) - 20 ?> autre(s)</li><?php endif; ?>
          </ul>
        <?php endif; ?></td>
      <td class="actions">
        <button type="button" class="btn btn-sm btn-light" data-br-open data-rule="<?= e(\DeepFind\Text::json($r)) ?>">Modifier</button>
        <form method="post" action="<?= e(url('/admin/boost-rules/delete')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
          <button class="btn btn-sm btn-danger" data-confirm="Supprimer la règle « <?= e($r['name']) ?> » ?">Supprimer</button></form>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rules): ?><tr><td colspan="7" class="muted">Aucune règle. Exemple : « Plongée en avant sur palme » — boost 1,5, terme ≈ palme, condition Catégorie : Plongée.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>

<?php // fiches des produits nommés par SKU (même fenêtre que « Détails » de l'aperçu interne)
$standalone = true; $words = [];
foreach ($skuProducts as $up => $doc) {
    $pr = $doc + ['details' => $doc, 'matched' => []];
    $dlgId = 'br-p-' . md5($up);
    $isDisabled = (int) ($doc['available'] ?? 1) === 0;
    $disLabel = 'désactivé auto';
    include __DIR__ . '/_preview_product.php';
}
?>
<dialog id="br-dialog" class="modal" aria-labelledby="br-title">
  <form method="post" action="<?= e(url('/admin/boost-rules/save')) ?>" class="form modal-form" data-boost-rule-form
        data-fields="<?= e(\DeepFind\Text::json($fields)) ?>" data-values-url="<?= e(url('/admin/boost-rules/values')) ?>"
        data-url-ops="<?= e(\DeepFind\Text::json(\DeepFind\Rules\PageRules::URL_OPS)) ?>">
    <?= csrf_field() ?><input type="hidden" name="payload" value="">
    <div class="modal-head">
      <div class="modal-title"><h2 id="br-title">Ajouter une règle de boost</h2></div>
      <button type="button" class="icon-btn modal-close" data-dialog-close aria-label="Fermer">✕</button>
    </div>
    <div class="modal-body">
      <label class="toggle br-status"><span class="toggle-text">Statut</span><input type="checkbox" role="switch" data-f="active" checked><span class="toggle-track" aria-hidden="true"><span class="toggle-thumb"></span></span></label>

      <label>Nom de la règle
        <input data-f="name" maxlength="190" placeholder="Saisissez un nom" required>
        <small class="muted">Pour retrouver la règle dans la liste (ex. « Plongée en avant sur palme »).</small></label>

      <label>Boost
        <input data-f="boost" type="number" step="0.1" min="0" max="10" value="1" class="br-boost" required>
        <small class="muted">Coefficient appliqué à la pertinence : 1 = neutre, 2 = deux fois plus, 0,5 = moitié moins, 0 = en fin de liste.</small></label>

      <div class="br-section">
        <div class="br-row">
          <div><strong>Termes de recherche</strong><br><small class="muted">Appliquer cette règle uniquement à ces recherches :</small></div>
          <label class="toggle"><input type="checkbox" role="switch" data-f="terms_enabled" aria-label="Limiter à des termes de recherche"><span class="toggle-track" aria-hidden="true"><span class="toggle-thumb"></span></span></label>
        </div>
        <div class="br-terms" data-terms-box hidden>
          <div class="br-term-input">
            <select data-f="term_match" aria-label="Type de correspondance">
              <option value="exact">= Correspondance exacte</option>
              <option value="broad">≈ Correspondance large</option>
            </select>
            <input data-f="term" placeholder="Saisir un terme de recherche" aria-label="Terme de recherche">
            <button type="button" class="btn" data-add-term>Ajouter un terme</button>
          </div>
          <small class="muted">Exacte : la recherche est exactement ce terme. Large : la recherche contient tous les mots du terme (« palme » couvre « palmes de plongée »).</small>
          <div class="chips" data-terms></div>
        </div>
      </div>

      <div class="br-section">
        <div class="br-row">
          <div><strong>Pages du site</strong><br><small class="muted">Appliquer cette règle uniquement quand le visiteur cherche depuis ces pages :</small></div>
          <label class="toggle"><input type="checkbox" role="switch" data-f="pages_enabled" aria-label="Limiter à des pages du site"><span class="toggle-track" aria-hidden="true"><span class="toggle-thumb"></span></span></label>
        </div>
        <div class="br-terms" data-pages-box hidden>
          <div class="pr-urls" data-pages></div>
          <button type="button" class="btn btn-light btn-sm" data-add-page>+ Ajouter une adresse</button>
          <small class="muted">Adresse de la page où se trouve le visiteur, sans le domaine (ex. contient <code>/alimentation</code> : la catégorie Alimentation et ses sous-catégories).
            Testez dans <em>Catalogues › Aperçu interne</em> avec « Page du site ».</small>
        </div>
      </div>

      <div class="br-section">
        <strong>Conditions</strong>
        <label class="check"><input type="radio" name="br_match" value="all" checked><span>Les produits remplissent <strong>toutes</strong> les conditions</span></label>
        <label class="check"><input type="radio" name="br_match" value="any"><span>Les produits remplissent <strong>au moins une</strong> condition</span></label>
        <div data-conds class="br-conds"></div>
        <button type="button" class="btn btn-light br-add-cond" data-add-cond>+ Ajouter une condition</button>
      </div>
    </div>
    <div class="modal-foot">
      <button type="button" class="btn btn-light" data-dialog-close>Annuler</button>
      <button class="btn">Enregistrer</button>
    </div>
  </form>
</dialog>
<?php if ($rules && $copyTargets): ?>
<dialog id="br-copy-dialog" class="modal" aria-labelledby="br-copy-t">
  <form method="post" action="<?= e(url('/admin/boost-rules/copy')) ?>" class="form modal-form" id="br-copy-form">
    <?= csrf_field() ?>
    <div class="modal-head">
      <div class="modal-title"><h2 id="br-copy-t">Copier les règles cochées vers un autre projet</h2></div>
      <button type="button" class="icon-btn modal-close" data-dialog-close aria-label="Fermer">✕</button>
    </div>
    <div class="modal-body">
      <p data-br-copy-list class="small"></p>
      <label>Projet de destination
        <select name="project" required><?php foreach ($copyTargets as $pj): ?><option value="<?= (int) $pj['id'] ?>"><?= e($pj['name']) ?></option><?php endforeach; ?></select></label>
      <p class="muted small">Même langue (<?= e(strtoupper($lang)) ?>). Termes, pages, conditions et coefficient sont repris tels quels.</p>
      <strong>Si une règle du même nom existe déjà dans ce projet</strong>
      <label class="check"><input type="radio" name="on_conflict" value="copy" checked><span><strong>Ajouter une copie</strong> à côté (« … (copie) »), <strong>désactivée</strong> : vous la vérifiez puis l'activez dans ce projet.</span></label>
      <label class="check"><input type="radio" name="on_conflict" value="replace"><span><strong>La remplacer</strong> par celle-ci : elle garde son statut (active ou non).
        <em>Si elle est active, le classement des résultats de ce projet change immédiatement.</em></span></label>
      <p class="muted small">Une règle absente du projet de destination y est toujours ajoutée désactivée. Les SKU et valeurs de conditions doivent exister dans le catalogue de ce projet.</p>
    </div>
    <div class="modal-foot">
      <button type="button" class="btn btn-light" data-dialog-close>Annuler</button>
      <button class="btn">Copier</button>
    </div>
  </form>
</dialog>
<?php endif; ?>
<script src="<?= e(asset('/assets/conditions.js')) ?>"></script>
<script src="<?= e(asset('/assets/boost-rules.js')) ?>"></script>
