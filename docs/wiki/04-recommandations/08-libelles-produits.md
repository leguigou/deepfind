# Libellés produits

*Recommandations › Libellés produits* affiche de petites étiquettes (« Promo », « Exclu web », « Made in France », « -20% »…) sur l'**image des produits** qui remplissent des conditions, dans la **recherche** et les **carrousels** du widget.

## La liste

Les libellés sont regroupés en **une carte par emplacement** (en haut à gauche, en haut à droite, en bas au centre…), dans l'ordre de la grille. Seuls les emplacements utilisés apparaissent.

- **+ Nouveau libellé** ouvre la fiche ; **Modifier** ou un clic sur le **nom** ouvre celle d'un libellé existant. Pour changer un libellé d'emplacement : dans sa fiche.
- Colonnes : **Priorité**, **Nom** (avec « En continu » ou la période), **Statut**, **Libellé** (aperçu avec son style), **Conditions**.
- L'interrupteur **Statut** active ou désactive le libellé, sans le supprimer. **Programmé** (pas encore commencé) et **terminé** sont signalés, la ligne est alors grisée.
- **Au plus N affiché(s) ici par produit**, en haut de chaque carte (de 1 à 9, 2 par défaut) : le maximum **de cet emplacement**. Ex. 2 en haut à gauche, 1 en haut à droite, 1 en bas au centre.
- **Priorité** : faites glisser les lignes à l'intérieur d'une carte (poignée à gauche) ; l'ordre est enregistré au lâcher. Si un produit remplit les conditions de plus de libellés d'un emplacement que son maximum, seuls les **premiers** sont affichés.

> 💡 Exemple : en haut à gauche « Promo » en 1, « Exclu web » en 2, « Nouveau » en 3, au plus 2 ; en haut à droite « Rentable », au plus 1. Un produit en promotion, exclusif web, nouveau et rentable affiche « Promo » et « Exclu web » à gauche, « Rentable » à droite.

## La fiche d'un libellé

En haut, le **nom interne** (facultatif, par défaut le texte affiché) : il sert à retrouver le libellé dans la liste, par exemple deux « Promo » de styles différents. Puis le **statut** (*Actif* / *Inactif*) et la **durée** :

- **Appliquer en continu à partir d'aujourd'hui** ;
- **Définir une période** : date de début et date de fin dans le calendrier (incluses, heure de Paris). Hors période, le libellé n'est pas affiché ; il s'arrête tout seul le lendemain de la date de fin.

1. **Texte affiché** sur l'image (60 caractères au plus). `{remise}` est remplacé par la remise du produit : « -{remise}% » donne « -20% ». Un produit **sans remise** n'affiche pas ce libellé (et il ne compte pas dans le maximum de son emplacement).
   - **Variables du flux** : `{marque}`, `{nom}` ou n'importe quel **attribut du flux par son code**, ex. `{bon_achat} EN BON ACHAT` donne « 10 € EN BON ACHAT ». Plusieurs valeurs : séparées par une virgule.
   - **Majuscules / minuscules** : `{bon_achat|majuscules}`, `{marque|minuscules}`, `{usage|capitale}` (première lettre en majuscule).
   - **Bouton « + Insérer la variable »** sous le champ : choisissez la variable et la casse, elle est insérée à l'endroit du curseur.
   - Si la variable est **vide ou absente du flux** pour un produit, le libellé n'y est pas affiché (comme `{remise}` sans remise). L'aperçu l'indique (« [bon_achat vide] »). Astuce : ajoutez la condition *Bon d'achat n'est pas vide*.
2. **Produits concernés** : mêmes conditions que les [règles de boost](../recherche-et-pertinence/regles-de-boost) — marque, catégorie, type, SKU, nom du produit, disponibilité, promotion, nouveauté, prix, remise, marge, ventes, **attributs du flux** (ex. *Exclusivité est « Web »*) ; *est*, *n'est pas*, *contient*, *ne contient pas*, *commence par*, *finit par*, *est vide*, *n'est pas vide* (attribut absent du flux = vide), *≥*, *≤* ; **toutes** les conditions ou **au moins une**.
3. **Emplacement sur l'image** : cliquez sur l'une des **9 cases** (en haut à gauche, au centre, en bas à droite…). Plusieurs libellés au même emplacement s'empilent, dans l'ordre de priorité, avec **la même largeur** (celle du plus long, texte centré).
4. **Style** :
   - **Partir d'un modèle** : pastille rouge, contour, noir, vert, jaune, rond ;
   - **réglages rapides** : couleur du fond, du texte, arrondi, taille ;
   - **CSS du libellé** : déclarations CSS, une par ligne (`background: #e30613;`, `border: 1px solid #fff;`, `text-transform: uppercase;`…). Elles s'appliquent à ce libellé seulement.

L'**aperçu en direct**, à droite, montre le libellé sur une carte produit pendant la saisie (texte, emplacement, style). Les flèches **‹ ›** passent d'un produit d'exemple à l'autre ; en premier, ceux qui remplissent les conditions **en cours de saisie** : l'aperçu se met à jour à chaque changement de condition, sans enregistrer, et indique combien de produits sont concernés (parmi les 1000 plus vendus). Un libellé à variable (`{bon_achat}`) ne compte que les produits où la variable a une valeur. **Afficher aussi les autres libellés actifs** montre les chevauchements et la limite par produit.

> ⚠️ Le CSS est nettoyé à l'enregistrement : pas d'accolade, pas de `@` (`@import`, `@media`), pas de balise, `url()` seulement en `https://`. Un message prévient si une partie a été retirée. Le rendu final dépend aussi du thème du site : vérifiez sur la **recette** ([Tester sur le site](../affichage-du-widget/tester-sur-le-site)).

## Sur le site

- Les libellés apparaissent dans la recherche et les carrousels **d'ici quelques minutes** (configuration du widget gardée 1 à 5 minutes par les navigateurs). Widget **version 42** ou plus.
- Ils sont posés dans le bloc image de la carte (`.df-media`). Avec un [modèle de carte](../affichage-du-widget/modele-de-carte) personnalisé sans ce bloc, ils se placent sur la carte entière.
- Les pastilles d'origine de la carte (remise, nouveau, rupture) restent affichées : si un libellé les remplace, retirez-les du modèle de carte pour éviter les doublons.
- Personnaliser pour tous les libellés (CSS du site ou d'*Intégration*) : `.df-lbl` (chaque libellé, `.df-lbl-<numéro>` pour un seul), `.df-lbls` (groupe d'un emplacement, `.df-lbls-tl` … `.df-lbls-br`).

## Un libellé ne s'affiche pas sur un produit

Dans *Catalogues › Aperçu interne*, cherchez le produit et ouvrez **Détails** : la partie **Libellés affichés sur le site** liste ceux qu'il porte réellement dans la recherche (avec leur style et leur emplacement). Elle n'apparaît pas si le produit n'en a aucun. Si un libellé attendu n'y est pas, vérifiez, dans cet ordre :

1. **Les conditions.** Comparez-les aux valeurs de la fiche produit (*Catalogues › Aperçu interne*, partie *Attributs*) : `EXCLU_WEB` n'est pas `Web` ni `EXCLU WEB` (majuscules et accents ne comptent pas, le reste oui). Choisissez la valeur dans la liste proposée, ou utilisez *contient*. Avec **toutes** les conditions, une seule condition non remplie suffit à écarter le produit. Dans la fiche du libellé, l'aperçu montre en premier les produits qui le portent : s'il n'en montre aucun, les conditions ne trouvent rien.
2. **Le maximum de l'emplacement.** Si les libellés placés au-dessus remplissent déjà le maximum (*Au plus N*, en haut de la carte), les suivants ne s'affichent pas sur ce produit.
3. **Le statut et la période** : actif, et la date du jour dans la période.
4. **`{remise}`** : un produit sans remise n'affiche pas ce libellé.
5. **Un changement récent** : la liste des libellés est gardée jusqu'à 5 minutes par le navigateur ; un libellé tout juste créé peut ne pas encore apparaître. Vérifiez dans une fenêtre de navigation privée.
6. **Le bon produit** : vérifiez sur un produit **visible dans la recherche** (une déclinaison ou un modèle voisin n'a pas forcément les mêmes attributs).

## Copier vers un autre projet

Les libellés et le maximum de chaque emplacement font partie de **Projets › Copier sa configuration…** (élément *Libellés produits*) et des sauvegardes de la configuration.

## Ce que reçoit le site

Le widget reçoit le **texte, l'emplacement et le style** des libellés actifs, et chaque produit ne porte que les **numéros** de ses libellés. Les conditions (marge, ventes…) restent sur le serveur.

## Aligner les libellés sur le texte

Par défaut, les libellés sont à 6 px du bord de l'image. Dans **Recommandations › Libellés produits**, **Marge autour des libellés** : choisissez **0 px** pour les aligner sur la marque et le nom du produit (ou une autre valeur, jusqu'à 20 px). Le réglage vaut pour tous les libellés du site (widget v56 ou plus récent : vérifiez `?v=` dans le code d'intégration). Si un espace reste, vérifiez le **CSS du libellé** (pas de `margin`) et le thème du site.
