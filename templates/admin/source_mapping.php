<?php
/** @var array $source @var ?array $insp */
$id = (int) $source['id'];
$isProducts = $kind === 'products';
$renderRows = static function (array $rows, string $prefix, array $opts, bool $required): void {
    foreach ($rows as $field => $r): ?>
      <tr class="<?= trim(($r['path'] === '' && $required ? 'map-missing' : '') . (!empty($r['lost']) ? ' map-changed' : '')) ?>">
        <td class="map-field">
          <strong><?= e($r['label']) ?></strong><?= $required ? ' <span class="req" title="Obligatoire">*</span>' : '' ?>
          <div class="muted"><code><?= e($field) ?></code><?= $r['help'] !== '' ? ' · ' . e($r['help']) : '' ?></div>
        </td>
        <td class="map-arrow" aria-hidden="true">←</td>
        <td class="map-source">
          <?= select_paths($prefix . '[' . $field . '][path]', $opts, $r['path'], $r['fixed'] !== null ? '— valeur fixe : ' . $r['fixed'] . ' —' : '— non mappé —', 'aria-label="Champ du flux pour ' . e($r['label']) . '" data-map-scope="' . e($prefix) . '" data-map-use="' . e($r['label']) . '"', in_array($field, ['in_stock', 'enabled'], true)) ?>
          <?php if ($r['auto']): ?><span class="badge badge-info badge-auto" title="Pré-sélectionné automatiquement d'après le nom du champ">auto</span><?php endif; ?>
          <?php if (!empty($r['lost'])): ?><div class="map-lost">« <?= e($r['lost']) ?> » n'existe plus dans ce fichier<?= $r['auto'] ? ' : balise équivalente proposée, vérifiez-la.' : ' : choisissez la balise qui la remplace.' ?></div><?php endif; ?>
          <div class="map-sample muted" data-sample-out></div>
        </td>
        <td class="map-transform">
          <input name="<?= e($prefix . '[' . $field . '][transform]') ?>" value="<?= e($r['transform']) ?>" placeholder="ex. to_float, divide:100" aria-label="Transformations">
        </td>
      </tr>
    <?php endforeach;
};
$tableHead = '<thead><tr><th>Champ DeepFind</th><th></th><th>Champ détecté dans le flux</th><th>Transformations (facultatif)</th></tr></thead>';
?>
<p>
  <a href="<?= e(url('/admin/sources')) ?>">← Flux &amp; mapping</a> ·
  <a href="<?= e(url('/admin/sources/mapping', ['id' => $id, 'refresh' => 1])) ?>">Retélécharger et réanalyser le flux</a> ·
  <a href="<?= e(url('/admin/sources/test', ['id' => $id])) ?>">Tester le résultat</a> ·
  <a href="<?= e(url('/admin/sources/edit', ['id' => $id])) ?>">Mode avancé (JSON)</a>
</p>
<?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>

<?php if (!empty($changes['changed'])):
    $serious = $changes['item'] !== null || $changes['missing'] !== [];
    $list = static fn (array $paths): string => implode(', ', array_map(static fn ($p) => '<code>' . e($p) . '</code>', array_slice($paths, 0, 20))) . (count($paths) > 20 ? ' … (+' . (count($paths) - 20) . ')' : ''); ?>
<div class="flash <?= $serious ? 'flash-warn' : 'flash-info' ?> map-changes" role="<?= $serious ? 'alert' : 'status' ?>" data-map-changes>
  <strong><?= $serious ? 'La structure du fichier a changé : le mapping est à vérifier.' : 'Le fichier contient de nouvelles balises ou en a perdu.' ?></strong>
  <span class="muted"><?= $savedStructure ? 'Comparé au fichier analysé lors du dernier enregistrement du mapping (' . fmt_dt((string) $savedStructure['at']) . ').' : 'Comparé au mapping enregistré.' ?></span>
  <ul>
    <?php if ($changes['item'] !== null): ?>
      <li>L'élément produit <code>&lt;<?= e($changes['item'][0]) ?>&gt;</code> n'existe plus dans ce fichier : <code>&lt;<?= e($changes['item'][1]) ?>&gt;</code> est utilisé à la place.</li>
    <?php endif; ?>
    <?php if ($changes['missing'] !== []): ?>
      <li><?= count($changes['missing']) ?> champ(s) mappé(s) introuvable(s) dans ce fichier :
        <?= implode(', ', array_map(static fn ($m) => e($m['label']) . ' (<code>' . e($m['path']) . '</code>)', array_slice($changes['missing'], 0, 8))) ?><?= count($changes['missing']) > 8 ? ' … et ' . (count($changes['missing']) - 8) . ' autre(s)' : '' ?>.
        Les lignes concernées sont en rouge ci-dessous ; une balise équivalente est proposée quand il y en a une (badge « auto »).</li>
    <?php endif; ?>
    <?php if ($changes['added'] !== []): ?>
      <li>Nouvelles balises (<?= count($changes['added']) ?>) : <?= $list($changes['added']) ?>.</li>
    <?php endif; ?>
    <?php if ($changes['removed'] !== []): ?>
      <li>Balises disparues, non utilisées par le mapping (<?= count($changes['removed']) ?>) : <?= $list($changes['removed']) ?>.</li>
    <?php endif; ?>
  </ul>
  <span>Rien n'est modifié tant que vous ne cliquez pas sur « Enregistrer le mapping » : d'ici là, les imports utilisent l'ancien mapping.</span>
</div>
<?php endif; ?>

<?php if ($insp): ?>
<form method="get" action="<?= e(url('/admin/sources/mapping')) ?>" class="card form inline map-analyse">
  <input type="hidden" name="id" value="<?= $id ?>">
  <div class="muted span-all">Flux analysé : <strong><?= e($feedFile) ?></strong> · <?= fmt_n($insp['total'] ?? $insp['scanned']) ?> élément(s) parcouru(s) (exemples tirés des <?= fmt_n($insp['scanned']) ?> premiers) · <?= fmt_n(count($insp['paths'])) ?> champ(s) détecté(s), y compris les balises vides ou rares
    <?php if (!empty($insp['partial'])): ?><br><span class="ko">Fichier très volumineux : parcours arrêté au bout de <?= (int) \DeepFind\Import\FeedInspector::FULL_SCAN_SECONDS ?> s, certaines balises rares peuvent manquer.</span><?php endif; ?></div>
  <label>Élément qui représente <?= $isProducts ? 'un produit' : 'un article' ?>
    <?php $cands = []; foreach (array_slice($insp['candidates'], 0, 15, true) as $n => $c) { $cands[$n] = '<' . $n . '> × ' . fmt_n($c); } ?>
    <?= select_simple('item', $cands, $insp['item'], '', 'data-autosubmit') ?>
  </label>
  <?php if ($isProducts): ?>
  <label>Produits enfants (variantes)
    <?= select_simple('mode', ['nested' => 'Imbriqués dans le parent', 'flat' => 'Sur leurs propres lignes (avec parent_id)'], $mode, '', 'data-autosubmit') ?>
  </label>
  <?php if ($mode === 'nested'): ?>
  <label>Groupe des variantes
    <?php $g = ['-' => '— aucun (produits simples) —']; foreach ($groups as $gp) { $g[$gp] = $gp; } ?>
    <?= select_simple('variants', $g, $variantsPath === '' ? '-' : $variantsPath, '', 'data-autosubmit') ?>
  </label>
  <?php endif; ?>
  <?php endif; ?>
  <noscript><button class="btn btn-sm">Réanalyser</button></noscript>
</form>

<form method="post" action="<?= e(url('/admin/sources/mapping/save')) ?>" class="form">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= $id ?>">
  <input type="hidden" name="item_element" value="<?= e($insp['item']) ?>">
  <input type="hidden" name="variant_mode" value="<?= e($mode) ?>">
  <input type="hidden" name="variants_path" value="<?= e($variantsPath) ?>">

  <h2>Champs obligatoires</h2>
  <table class="table map-table"><?= $tableHead ?><tbody><?php $renderRows($required, 'f', $root, true); ?></tbody></table>

  <h2>Champs secondaires</h2>
  <table class="table map-table"><?= $tableHead ?><tbody><?php $renderRows($secondary, 'f', $root, false); ?></tbody></table>

  <?php if ($isProducts && $mode === 'flat'): ?>
  <h2>Rattachement des enfants</h2>
  <div class="card"><label>La valeur de « parent_id » d'un enfant correspond au…
    <?= select_simple('parent_match', ['id' => 'champ « Identifiant » du parent', 'sku' => 'champ « SKU » du parent'], $parentMatch, '') ?></label></div>
  <?php else: ?>
  <input type="hidden" name="parent_match" value="<?= e($parentMatch) ?>">
  <?php endif; ?>

  <?php if ($variantRows): ?>
  <h2>Variantes <code><?= e($variantsPath) ?></code></h2>
  <p class="muted">Chemins relatifs à chaque élément &lt;<?= e(basename($variantsPath)) ?>&gt;.</p>
  <table class="table map-table"><?= $tableHead ?><tbody><?php $renderRows($variantRows, 'v', $varOpts, false); ?></tbody></table>
  <?php endif; ?>

  <?php if ($isProducts): ?>
  <h2>Catégories</h2>
  <div class="card grid4">
    <label>Élément catégorie <?= select_simple('cat[path]', $catCandidates, $cat['path'], '— aucune —') ?></label>
    <?php $catAttrs = $cat['attrs'][$cat['path']] ?? array_values(array_unique(array_merge(...array_values($cat['attrs'] ?: [[]])))); ?>
    <label>Attribut « chemin complet » <?= select_simple('cat[path_path]', $catAttrs, $cat['path_path']) ?></label>
    <label>Attribut « identifiant » <?= select_simple('cat[id_path]', $catAttrs, $cat['id_path']) ?></label>
    <label>Séparateur du chemin <input name="cat[separator]" value="<?= e($cat['separator']) ?>" size="3"></label>
  </div>

  <h2>Attributs filtrables (filtres du widget)</h2>
  <?php
  $renderBlock = static function (string $prefix, array $groups, array $state): void {
      if (!$groups) {
          echo '<p class="muted">Aucune liste d\'attributs « par code » détectée (ex. &lt;attribute code="couleur"&gt;). Utilisez les attributs simples ci-dessous.</p>';
          return;
      }
      $paths = [];
      foreach ($groups as $g) {
          $paths[$g['path']] = $g['path'] . ' (' . $g['count'] . ' codes : ' . implode(', ', array_slice($g['codes'], 0, 6)) . (count($g['codes']) > 6 ? '…' : '') . ')';
      }
      $attrs = [];
      foreach ($groups as $g) {
          if ($g['path'] === $state['path']) {
              $attrs = $g['attrs'];
          }
      } ?>
      <div class="card map-attribute-card">
        <div class="grid4">
          <label>Liste d'attributs <?= select_simple($prefix . '[path]', $paths, $state['path'], '— ne pas utiliser —') ?></label>
          <label>Code <?= select_simple($prefix . '[code_path]', $attrs, $state['code_path'], '') ?></label>
          <label>Libellé <?= select_simple($prefix . '[label_path]', $attrs, $state['label_path'], '— le code —') ?></label>
          <label>Indicateur « filtrable » <?= select_simple($prefix . '[filterable_path]', $attrs, $state['filterable_path'], '— aucun —') ?></label>
        </div>
        <?php if ($state['codes']): ?>
        <p class="muted">Codes à proposer comme filtres (en plus de ceux marqués filtrables dans le flux) :</p>
        <div class="code-checks">
          <?php foreach ($state['codes'] as $c): ?>
            <label class="toggle toggle-sm"><input type="checkbox" role="switch" name="<?= e($prefix) ?>[filterable_codes][]" value="<?= e($c) ?>" <?= in_array(\DeepFind\Import\Mapper::code($c), $state['filterable_codes'], true) ? 'checked' : '' ?>><span class="toggle-track" aria-hidden="true"><span class="toggle-thumb"></span></span><span class="toggle-text"><?= e($c) ?></span></label>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>
  <?php };
  $renderExtra = static function (string $prefix, array $rows, array $opts): void { ?>
      <table class="table compact map-table">
        <thead><tr><th>Champ du flux</th><th>Libellé du filtre</th><th>Filtrable</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $i => $r): ?>
          <tr>
            <td><?= select_paths($prefix . '[' . $i . '][path]', $opts, $r['path'], '— choisir —', 'data-map-scope="' . ($prefix === 'vextra' ? 'v' : 'f') . '" data-map-extra aria-label="Champ du flux de l\'attribut ' . ($i + 1) . '"') ?><div class="map-sample muted" data-sample-out></div><div class="map-dup" data-map-dup hidden></div></td>
            <td><input name="<?= e($prefix . '[' . $i . '][label]') ?>" value="<?= e($r['label']) ?>" placeholder="Couleur"></td>
            <td><label class="toggle toggle-sm"><input type="checkbox" role="switch" name="<?= e($prefix . '[' . $i . '][filterable]') ?>" value="1" <?= $r['filterable'] ? 'checked' : '' ?> aria-label="Filtrable"><span class="toggle-track" aria-hidden="true"><span class="toggle-thumb"></span></span></label></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
  <?php };
  $renderBlock('attr', $codeGroups, $attrBlock); ?>
  <h3>Attributs simples (un champ du flux = un attribut)</h3>
  <?php $renderExtra('extra', $extra, $root); ?>

  <?php if ($variantRows): ?>
  <h3>Attributs des variantes (taille, couleur…)</h3>
  <?php $renderBlock('vattr', $vcodeGroups, $vattrBlock); $renderExtra('vextra', $vextra, $varOpts); ?>
  <?php endif; ?>

  <h2 id="exclure">Exclure des produits de l'import</h2>
  <div class="card cr-card map-exclude" data-map-exclude data-map-rule="exclude" data-match-name="ex_match" data-exclude="<?= e(\DeepFind\Text::json($exclude)) ?>"
       data-fields="<?= e(\DeepFind\Text::json($excludeFields)) ?>" data-values-url="<?= e(url('/admin/boost-rules/values')) ?>">
    <p class="muted">Les produits qui remplissent ces conditions ne sont <strong>pas importés</strong> : absents de la recherche, des carrousels et des
      recommandations (ex. <em>Exclu produit est UNIQUEMENT_MAGASIN</em>). Mêmes conditions que les règles de boost, testées sur le produit tel qu'il sera indexé.
      Sans condition, aucun produit n'est exclu. S'applique au prochain <strong>import complet</strong>.</p>
    <label class="check"><input type="radio" name="ex_match" value="all" checked><span>Exclure les produits qui remplissent <strong>toutes</strong> les conditions</span></label>
    <label class="check"><input type="radio" name="ex_match" value="any"><span>Exclure les produits qui remplissent <strong>au moins une</strong> condition</span></label>
    <div data-ex-conds class="br-conds"></div>
    <button type="button" class="btn btn-light br-add-cond" data-ex-add>+ Ajouter une condition</button>
    <small class="muted">Les attributs proposés sont ceux du dernier import : un attribut tout juste ajouté au mapping apparaît après un import complet.</small>
    <input type="hidden" name="exclude" value="">
  </div>

  <h2 id="rupture">Ne pas considérer en rupture</h2>
  <div class="card cr-card map-exclude" data-map-keep data-map-rule="keep_in_stock" data-match-name="ks_match" data-exclude="<?= e(\DeepFind\Text::json($keepInStock)) ?>"
       data-fields="<?= e(\DeepFind\Text::json($excludeFields)) ?>" data-values-url="<?= e(url('/admin/boost-rules/values')) ?>">
    <p class="muted">Les produits <strong>en rupture dans le flux</strong> qui remplissent ces conditions sont comptés <strong>en stock</strong> :
      pas d'étiquette « Rupture », pas relégués en fin de liste, gardés par les filtres et carrousels « en stock uniquement »
      (ex. <em>Uniquement magasin est 1</em> et <em>Stock uniquement magasin n'est pas 0</em> : vendus en magasin, sans stock en ligne).
      Un libellé produit (ex. « Disponible en magasin ») basé sur l'attribut reste affiché ; s'il utilise <em>Disponibilité est non</em>, il disparaît. S'applique au prochain import (complet ou delta).</p>
    <label class="check"><input type="radio" name="ks_match" value="all" checked><span>Les produits qui remplissent <strong>toutes</strong> les conditions</span></label>
    <label class="check"><input type="radio" name="ks_match" value="any"><span>Les produits qui remplissent <strong>au moins une</strong> condition</span></label>
    <div data-ex-conds class="br-conds"></div>
    <button type="button" class="btn btn-light br-add-cond" data-ex-add>+ Ajouter une condition</button>
    <small class="muted">Le stock du flux reste visible dans Imports › Trouver un produit. Sans condition, aucun produit n'est concerné.</small>
    <input type="hidden" name="keep_in_stock" value="">
  </div>
  <script src="<?= e(asset('/assets/conditions.js')) ?>"></script>
  <script src="<?= e(asset('/assets/mapping-exclude.js')) ?>"></script>
  <?php endif; ?>

  <div class="actions sticky-actions actions-end">
    <a class="btn btn-light" href="<?= e(url('/admin/sources/test', ['id' => $id])) ?>">Tester le résultat</a>
    <button class="btn">Enregistrer le mapping</button>
  </div>
</form>
<?php endif; ?>
