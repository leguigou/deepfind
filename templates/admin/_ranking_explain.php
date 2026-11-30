<?php /** Encadré commun : $focus = search (Pertinence de la recherche) ou business (Score métier). */ ?>
<div class="card explain">
  <h3>Comment un produit est classé</h3>
  <ol>
    <li class="<?= $focus === 'search' ? 'is-focus' : '' ?>"><strong>Correspondance des mots</strong> : tous les mots de la recherche doivent être trouvés (<a href="<?= e(url('/admin/relevance')) ?>">Pertinence de la recherche</a>).</li>
    <li class="<?= $focus === 'business' ? 'is-focus' : '' ?>"><strong>Tri choisi par le visiteur</strong> (prix, nouveautés) ; sinon, si l'option est activée, les <strong>ruptures passent en fin de liste</strong> (<a href="<?= e(url('/admin/business-score')) ?>">Score métier</a>).</li>
    <li class="<?= $focus === 'search' ? 'is-focus' : '' ?>"><strong>Fautes de frappe</strong> (moins il y en a, mieux c'est) et <strong>proximité</strong> des mots entre eux.</li>
    <li class="<?= $focus === 'search' ? 'is-focus' : '' ?>"><strong>Champ où le mot a été trouvé</strong> : l'importance des champs (un mot dans le nom compte plus que dans la description).</li>
    <li class="<?= $focus === 'search' ? 'is-focus' : '' ?>"><strong>Exactitude</strong> (mot complet plutôt que début de mot).</li>
    <li class="<?= $focus === 'business' ? 'is-focus' : '' ?>"><strong>Score métier</strong> : stock, marge, popularité, clics, nouveauté, boosts, et son importance face à la pertinence (<a href="<?= e(url('/admin/business-score')) ?>">Score métier</a>).</li>
  </ol>
  <p class="muted">Les produits mis en avant par un <a href="<?= e(url('/admin/custom-results')) ?>">résultat personnalisé</a> passent avant tout cela. Vérifiez l'effet de vos réglages dans l'<a href="<?= e(url('/admin/preview')) ?>">aperçu interne</a> (pertinence et score de chaque produit).</p>
</div>

