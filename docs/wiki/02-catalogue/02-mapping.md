# Mapping des flux

## Fiche d'une source

**Catalogues › Flux & mapping** liste les sources : code, type et langue, adresses du flux (complet, et delta en dessous), planification, dernier import, **Statut** (interrupteur Active / Désactivée, enregistré aussitôt), bouton **Mapping** et menu **« ⋮ »** (modifier, tester, lancer un import complet ou delta).

En ouvrant une source :
- **En haut, l'état de la source** : grand interrupteur **Source active / Source désactivée** (enregistré tout de suite, sans toucher au reste du formulaire), type et langue, **dernier import** (statut, date, lien vers son rapport), **prochain import** planifié, et les raccourcis **Mapping visuel**, **Tester**, **Importer maintenant**. Désactivée, le bandeau passe en orange : plus aucun import automatique, le lancement manuel reste possible, les horaires de planification sont conservés.
- Puis quatre blocs numérotés : **1. Fichier du flux** (code, langue, adresses), **2. Accès au flux** (mot de passe, en-têtes, « Tester la connexion »), **3. Planification des imports**, **4. Mapping** (lien vers le mapping visuel ; le **mapping JSON** et l'aide des champs internes sont repliés dans « Mode avancé »).

## Mapping visuel (recommandé)

![Mapping visuel](docs/screenshots/13-mapping-visuel.png)

**Catalogues › Flux & mapping › Mapping** : DeepFind télécharge le flux (ou réutilise le téléchargement de moins d'une heure), détaille ses 300 premiers éléments (exemples de valeurs, groupes répétés) puis parcourt **tout le fichier** pour lister **toutes les balises**, même celles qui n'apparaissent que plus loin, ou qui sont absentes quand elles sont vides. Le taux de présence est calculé sur tout le flux ; une balise toujours vide est signalée « (toujours vide) » et n'est jamais pré-sélectionnée. Parcours limité à 60 secondes (environ 1,5 s pour 40 Mo), résultat gardé en cache tant que le fichier ne change pas.

**Ce qui est détecté :**
- L'élément qui représente un produit ou un article (`<product>`, `<item>`, `<url>` d'un sitemap…), modifiable. Les éléments qui contiennent d'autres balises passent avant les simples valeurs : dans un sitemap, `<url>` est proposé et non `<cabesto:category>`, même si cette balise est plus fréquente (plusieurs catégories par article).
- Le mode des variantes : imbriqué, ou « à plat » si un champ parent est trouvé et qu'il n'y a pas de groupe répété.
- Le groupe des variantes (ex. `variants/variant`).
- **Tous les champs** : éléments, attributs XML (`@id`), et attributs identifiés par un code (`attributes/attribute[@code='couleur']`).

**Présentation de l'écran :**
- **À gauche**, les champs DeepFind : d'abord les **obligatoires** (marqués d'un `*`, surlignés tant qu'ils ne sont pas mappés), puis les **secondaires**.
- **À droite**, une liste déroulante des champs détectés, avec un **exemple de valeur** et le **taux de présence** (ex. `url_key (22 %)` : présent seulement sur les parents d'un flux à plat).
- Les champs sont **pré-sélectionnés automatiquement** d'après les noms usuels (badge « auto ») : `url_key` pour l'URL, `special_price` pour le prix final, `manufacturer` pour la marque, `is_in_stock`, `qty`… Vérifiez toujours ces suggestions.
- Choisir **« — non mappé — »** pour un champ est mémorisé : il n'est plus re-proposé automatiquement.
- Pour les champs oui/non (stock, activé), l'écran montre comment chaque valeur d'exemple sera comprise (`in_stock = oui, out_of_stock = non`).
- Une colonne facultative permet d'ajouter des **transformations** (ex. `to_float, divide:100` pour une marge en %).
- **Sections suivantes** : variantes, catégories (chemin et identifiant), **attributs filtrables** (liste « par code » détectée, ou champs simples comme `color` et `size`, proposés automatiquement).
- **Attributs simples** : autant de lignes que nécessaire (3 lignes vides de plus après chaque enregistrement). Un champ du flux déjà choisi plus haut (ex. pour « Marque ») ou sur une autre ligne est grisé avec la mention **déjà sélectionné** : chaque champ ne sert qu'une fois.

Le résultat est enregistré dans le mapping JSON de la source, qui reste modifiable en **mode avancé**.

## Exclure des produits de l'import

En bas du mapping visuel, **Exclure des produits de l'import** : les produits qui remplissent les conditions ne sont **pas importés** (ni recherche, ni carrousels, ni recommandations). Ex. *Exclu produit est UNIQUEMENT_MAGASIN*, ou *Marque est X* **et** *Prix ≤ 5*.

- Mêmes conditions que les [règles de boost](../recherche-et-pertinence/regles-de-boost) (marque, catégorie, attributs du flux, prix, stock…), testées sur le produit tel qu'il sera indexé ; **toutes** les conditions ou **au moins une**. Sans condition, rien n'est exclu.
- Appliqué au prochain **import complet**. Les produits exclus sont **retirés de l'index** : ils ne comptent ni dans les « désactivés auto » ni dans le **seuil de sécurité** (une exclusion voulue ne bloque pas l'import). Retirez la condition : ils reviennent au prochain import complet.
- Le rapport d'import indique le nombre de produits **exclus** et des exemples de SKU ; **Tester le résultat** signale un produit exclu.

## Ne pas considérer en rupture

Juste après, **Ne pas considérer en rupture** : les produits **en rupture dans le flux** qui remplissent les conditions sont comptés **en stock** dans DeepFind. Cas typique : produits vendus en magasin mais sans stock en ligne, ex. *Uniquement magasin est 1* **et** *Stock uniquement magasin n'est pas 0*.

- Conséquences : pas d'étiquette « Rupture », pas relégués en fin de liste (« Ruptures en fin de liste »), gardés par les filtres, carrousels et popins « en stock uniquement », stock compté dans le score business. Vos [libellés produits](../recommandations/libelles-produits) (ex. « Disponible en magasin ») s'affichent normalement, **sauf** s'ils ont la condition *Disponibilité est non* : ces produits étant désormais en stock, basez plutôt le libellé sur l'attribut (ex. *Uniquement magasin est 1*).
- Mêmes conditions que l'exclusion (attributs du flux, marque, catégorie…) ; la règle n'agit que sur les produits en rupture : un produit déjà en stock n'est pas modifié.
- Appliqué au prochain import (complet ou delta) ; le recalcul des scores garde le choix. Retirez les conditions : ces produits redeviennent en rupture au prochain import.
- Le stock d'origine du flux n'est pas perdu (champ `raw_in_stock` ; `stock_forced` = 1 pour les produits concernés) et reste visible dans *Imports › Trouver un produit*.
- Les attributs proposés sont ceux du dernier import : l'attribut (ex. `stock_uniquement_magasin`) doit être mappé.

> ⚠️ Ces produits ne sont pas achetables en ligne : gardez un libellé explicite (« Disponible en magasin ») pour que le client le comprenne avant de cliquer.
- Les mises à jour (delta) d'un produit exclu sont ignorées (« SKU inconnu ou exclu par le mapping »).
- Les attributs proposés sont ceux du dernier import : un attribut tout juste ajouté au mapping apparaît après un import complet.
- Enregistré dans le mapping (clé `exclude` du mode avancé JSON) : copié avec la configuration du projet.

## Changement de fichier : structure vérifiée

À chaque enregistrement du mapping, DeepFind **mémorise la structure du fichier** qui a servi (élément produit, balises présentes et leur taux de présence). Si vous changez de fichier ensuite, les écarts sont signalés :

- **Nouvelle adresse du flux** (fiche de la source) : l'ancien téléchargement est oublié, le mapping visuel analyse tout de suite le nouveau fichier (plus besoin d'attendre une heure ou de cliquer « Retélécharger »). Un message orange invite à ouvrir le mapping visuel.
- **Mapping visuel** : un encadré en haut de l'écran compare le fichier analysé à celui du dernier enregistrement :
  - **orange** : l'élément produit a changé de nom (ex. `<product>` devenu `<item>`), ou des **champs mappés n'existent plus** dans le fichier. Ces lignes sont en rouge, avec l'ancienne balise (« `brand` n'existe plus dans ce fichier ») ; une balise équivalente est proposée quand il y en a une (badge « auto ») ;
  - **bleu** : rien de bloquant, mais de **nouvelles balises** sont apparues (à mapper si elles sont utiles) ou des balises non utilisées ont disparu.
- **Rien n'est modifié** tant que vous ne cliquez pas sur « Enregistrer le mapping » : d'ici là, les imports utilisent l'ancien mapping.
- **Imports complets** : les 300 premiers éléments du fichier téléchargé sont comparés à la structure mémorisée. En cas d'écart, le journal et la page de l'import affichent un encadré « Le fichier importé ne ressemble plus à celui du mapping », avec un lien vers le mapping. L'import continue (la [protection du catalogue](imports) reste active). Une balise rare (présente sur moins de la moitié des produits) absente de ces 300 éléments n'est pas signalée, pour éviter les fausses alertes.
- Les chemins avancés (expressions XPath) et les valeurs fixes ne sont pas vérifiés.
- Pour une source dont le mapping n'a pas été réenregistré depuis cette nouveauté : les champs mappés introuvables sont déjà signalés ; le reste (nouvelles balises) le sera après le prochain enregistrement du mapping.

## Tester le résultat

**Tester** (liste des flux, ou « Tester le résultat » sur l'écran de mapping) montre les **3 premiers éléments** du flux : XML d'origine, valeurs après mapping et document indexé (produits). Rien n'est indexé.

- En haut : fichier analysé, **date et heure de son téléchargement**, flux complet ou delta, et **nombre d'éléments** trouvés dans le flux (ex. « 354 éléments `<url>` »). Zéro élément : l'élément choisi pour un produit / un article n'est pas le bon (écran de mapping, « Élément qui représente… »).
- **Retélécharger le flux** : télécharge à nouveau le fichier (sinon le téléchargement de moins d'une heure est réutilisé). Le lien affiche « Téléchargement du flux… » pendant le chargement, puis un message vert « Flux retéléchargé à … ».
- Les balises à préfixe (`cabesto:title`, `image:image/image:loc`, `g:price`) sont lues par leur nom, que le préfixe soit déclaré ou non dans l'élément : un article sans image ne bloque plus l'import.

## Syntaxe du mapping (JSON, mode avancé)

```json
"fields": {
  "brand":       {"path": "manufacturer", "transform": ["trim", "uppercase"]},
  "final_price": {"path": "special_price", "transform": ["default:0"]},
  "margin_rate": {"path": "marge_pct", "transform": ["to_float", "divide:100"]},
  "id":          {"path": "@id"},
  "type":        {"value": "simple"}
}
```

- **Chemins** :
  - `nom` : élément enfant ;
  - `a/b` : sous-élément ;
  - `@attr` : attribut ;
  - `a/@attr` : attribut d'un enfant ;
  - `.` : texte de l'élément ;
  - toute autre expression est lue comme du XPath (`g:price`, `attribute[@code='color']`).
- **Transformations** : `trim`, `lowercase`, `uppercase`, `ucfirst`, `strip_html`, `to_float`, `to_int`, `to_bool` (accepte 1/0, oui/non, « En stock »…), `divide:N`, `multiply:N`, `default:X`, `split:SEP`, `prefix:X`, `suffix:X`, `replace:A|B`, `truncate:N`, `date_iso`.
- **Attributs simples** d'un flux à plat : `"extra_attributes": {"couleur": {"path": "color", "label": "Couleur", "filterable": true}}`.

> 🔒 Le flux produits contient la marge : protégez son URL côté Magento (mot de passe .htaccess / .htpasswd, jeton, filtrage IP, HTTPS).

**Accès au flux** (fiche de la source, Catalogues › Flux & mapping) :
- **Utilisateur et mot de passe** d'un flux protégé par le serveur web (.htaccess / .htpasswd, authentification Basic ou Digest). Le mot de passe est **chiffré** dans la base (clé dérivée de `APP_SECRET`), n'est jamais réaffiché (laisser le champ vide le conserve, une case permet de le supprimer) et n'est envoyé qu'au serveur du flux, jamais à un autre site en cas de redirection. Si `APP_SECRET` change, ressaisissez-le.
- **En-têtes HTTP supplémentaires** (jeton…), un par ligne.
- **Tester la connexion** : vérifie le flux complet et le flux delta avec les valeurs saisies, sans enregistrer ni télécharger tout le fichier (premiers Ko seulement). Résultat : code HTTP (200 = fichier trouvé ; 401 = protégé, ou identifiants refusés ; 403 = accès refusé ; 404 = adresse introuvable ; serveur injoignable), protection détectée ou non, taille, date de modification, redirection, et nature du contenu (XML, fichier .gz, ou page HTML par erreur). Fonctionne aussi pour un flux sans protection et pour un chemin local.
- Le téléchargement JSON de la configuration (Projets) ne contient ni mot de passe ni en-têtes d'accès ; la copie entre projets les reprend avec les adresses des flux.
