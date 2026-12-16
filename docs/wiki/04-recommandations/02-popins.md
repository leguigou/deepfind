# Popins

**Recommandations › Popins** ouvre une fenêtre (« popin ») sur les **pages du site**, même sans recherche : opération commerciale, nouveauté, information de livraison… Le widget, déjà présent sur toutes les pages, l'affiche : rien à ajouter sur le site.

Une popin comprend :
- **Statut** et **Durée** : en continu ou sur une période (dates de début et de fin incluses).
- **Pages concernées** : **toutes les pages**, ou seulement **la page d'accueil** (« / » ou la racine d'une langue, ex. `/fr`) et/ou des **adresses**, avec les mêmes comparaisons que les filtres par page (*contient*, *commence par*, *finit par*, *est exactement*). Ex. contient `/nautisme/` pour une catégorie et ses produits.
  **Pages exclues** (facultatif) : jamais de popin sur ces pages, même si elles correspondent. Conseillé : contient `/checkout` (panier, paiement), contient `/customer/` (compte client).
- **Affichage** : appareils (tous, ordinateur ou mobile, d'après la largeur de l'écran : mobile jusqu'à 900 px), position (au centre avec fond assombri, en bas à droite ou à gauche), **déclenchement** (après le délai, ou **à la sortie du site**, voir plus bas), **délai avant l'affichage** en secondes à partir de l'ouverture de la page (0 à 600), largeur maximale, **hauteur minimale** (0 = selon le contenu ; le contenu est alors centré verticalement ; jamais plus haute que l'écran). La croix de fermeture est placée au-dessus de la popin, à l'extérieur, à droite. Si la fenêtre de recherche est ouverte au bout du délai, la popin attend qu'elle se referme.
- **Fréquence** : **une seule fois par visite** (même si le visiteur ne la ferme pas), **à chaque page concernée** tant qu'il ne l'a pas fermée, ou **toujours** : à chaque page concernée, même s'il l'a fermée (rien n'est mémorisé ; à réserver aux messages importants, car elle revient à chaque page). Une fois **fermée ou cliquée**, elle ne lui est plus proposée pendant **N jours** (0 = jusqu'à la fin de sa visite). Après un changement de contenu, cochez « reproposer aux visiteurs qui l'ont déjà fermée ».
- **Contenu** : comme les bannières, **image** ordinateur + image mobile (facultative) + texte alternatif + lien, ou **contenu HTML** rédigé dans l'**éditeur visuel** ou en code (voir « Contenu HTML : éditeur visuel » ci-dessous). Images stockées dans `public/uploads/banners/`.

## Gabarits de popin

Un **gabarit** est un contenu de popin prêt à l'emploi (mise en page, textes et boutons d'exemple à remplacer). Page **Popins › Gabarits** (bouton en haut de la liste des popins) :
- **Gabarits fournis** (non modifiables, toujours disponibles) :
  - *Deux colonnes* : **Code promo · image à gauche**, **Code promo · image à droite** (colonnes inversées ; sur mobile l'image reste au-dessus), **Mise en avant produit · recherche** (photo du produit à gauche, bouton qui ferme la popin et ouvre la recherche), **Vente flash · image à droite** (code promo et bouton de recherche), **Soldes · rayons en un clic** (boutons de recherche par rayon), **Conseils · guide d'achat** (liste à coches, bouton vers le guide et lien de recherche), **Sortie du site · code promo**, **Page panier · code et livraison** ;
  - *Contenu unique* (une colonne centrée) : **Code promo**, **Mise en avant produit** (bouton de recherche), **Recherches par mots-clés** (plusieurs boutons de recherche rapide, chacun ferme la popin et ouvre la recherche avec ses mots), **Livraison offerte**, **Retrait en magasin** (avantages en liste à coches), **Bienvenue · code et rayons** (code promo et boutons de recherche), **Sortie du site** (code promo court), **Page panier · produits à ajouter** (seuil de livraison offerte et boutons de recherche).
- Gabarits **Sortie du site** : choisissez *Affichage › Déclenchement › à la sortie du site*. Gabarits **Page panier** : ciblez l'adresse du panier (par ex. contient `/checkout/cart`) et retirez `/checkout` des pages exclues si vous l'y aviez mis.
- Les textes, montants, dates et codes des gabarits sont **des exemples** : remplacez-les par vos conditions réelles (et faites-les relire) avant d'activer la popin.
- **Mes gabarits** : les vôtres, communs à toutes les langues du projet, compris dans la sauvegarde et la copie de configuration (rubrique « Gabarits de popin »).
- Sur chaque carte : **Créer une popin** (nouvelle popin avec ce contenu et sa largeur conseillée), **Aperçu** (taille réelle ; clic sur la vignette aussi), **Modifier** et **Supprimer** (vos gabarits), **Copier pour modifier** / **Dupliquer** (copie dans « Mes gabarits »).
- **+ Nouveau gabarit** : nom, largeur conseillée, hauteur minimale et contenu (même éditeur que les popins, avec le bouton « Gabarits » pour partir d'un gabarit existant).

### Gabarits « Produit » : prix toujours à jour

Quatre gabarits (*Contenu unique*) présentent **un produit du catalogue** : **Produit · fiche avec prix**, **Produit en promotion · code promo**, **Produit · format compact** (idéal en bas d'écran) et **Nouveauté produit · avis clients**.
- **Choisir le produit** : à l'insertion du gabarit, le panneau **Produit mis en avant** s'ouvre sous la barre. Tapez un **nom**, une **référence (SKU)**, la référence d'une **déclinaison** (taille, couleur…) ou un **EAN**, puis cliquez sur le produit (ou **Entrée** pour le premier). La référence est inscrite en bas du bloc (« Réf. … ») et l'éditeur montre aussitôt la photo, le nom et le prix actuels.
- **Changer de produit** : cliquez sur la photo, le nom, le prix ou « Réf. … · changer ». **Échap** ferme le panneau. Vous pouvez aussi taper la référence à la main à la place de VOTRE-REF (majuscules ou minuscules ; « Réf. » tapé devant est ignoré).
- **Zoom photo** (100 %, 130 % ou 160 %, dans le même panneau) : si le produit paraît petit au milieu d'un grand fond blanc (photo du flux avec beaucoup de marge), le zoom l'agrandit dans son cadre ; les bords de la photo sont rognés, vérifiez donc dans l'aperçu que le produit n'est pas coupé. Réglage par bloc, gardé quand vous changez de produit. Les gabarits « fiche » (**Produit · fiche avec prix**, **Nouveauté produit**) montrent la photo en grand (toute la largeur, jusqu'à 260 px de haut) ; le format compact la limite à 120 px de large.
- Seule la **référence** est enregistrée : le reste est repris du flux à chaque affichage. Chaque résultat porte un badge « en stock », « rupture » ou « désactivé » : un produit en rupture ou désactivé peut être choisi (un message le rappelle), mais la popin restera cachée tant qu'il n'est pas vendable.
- Sur le site, la photo, la marque, le nom, le **prix**, le prix barré, la remise, le stock, la note et le lien du bouton sont remplis avec les données du produit **telles qu'elles sont dans le dernier import du flux** : si le prix change dans le flux, la popin affiche le nouveau prix (au plus une minute après l'import). Dans l'éditeur, ces champs montrent les valeurs au moment du choix ; l'**aperçu direct** montre le produit tel qu'il sera affiché.
- **Produit introuvable, masqué ou en rupture de stock** : la popin **ne s'affiche pas** (un avertissement le signale à l'enregistrement et dans l'aperçu). Elle réapparaît d'elle-même quand le produit redevient vendable.
- Les textes autour (accroche, bouton, code promo, mentions) restent les vôtres ; un seul produit par bloc, 4 blocs au plus par popin.
- Technique : bloc `div.df-pf` ; référence `.df-pf-sku` (paragraphe `p.df-pf-ref.df-pf-sku`, « Réf. » ajouté par la feuille de style) ; champs `.df-pf-name`, `.df-pf-brand`, `.df-pf-price`, `.df-pf-old`, `.df-pf-discount`, `.df-pf-new`, `.df-pf-stock`, `.df-pf-rating`, `img.df-pf-img`, `a.df-pf-link` (champ vide pour ce produit : retiré) ; format compact `df-pf df-pf-row` ; zoom photo `df-pf-zoom-130` / `df-pf-zoom-160` sur `.df-pf-media` (depuis `?v=57`).

Dans l'éditeur d'une popin, le bouton **Gabarits** de la barre ouvre la liste (vignettes) : un clic **insère** le gabarit (il remplace le contenu, après confirmation) et reprend sa largeur et sa hauteur conseillées. En bas du panneau, **Enregistrer comme gabarit** garde le contenu actuel sous le nom choisi (même nom qu'un gabarit existant : remplacement après confirmation).

Modifier ou supprimer un gabarit **ne change pas les popins déjà créées** avec lui : le contenu y a été recopié. Les gabarits sont nettoyés comme les popins (scripts, événements, liens non sûrs retirés).

> Textes, codes promo et liens des gabarits sont des **exemples** : relisez chaque popin (offre, dates, mentions légales) avant de l'activer ; son contenu engage la personne qui la publie.

## Modèle « 2 colonnes » et code promo

Dans **4. Contenu › Contenu HTML › Éditeur visuel** :
- **Gabarits › Code promo · image à gauche** (anciennement « Modèle 2 colonnes ») : insère une popin prête à l'emploi, **image à gauche et texte à droite (50/50)** : étiquette, accroche et sous-titre sur l'image ; surtitre, titre, texte, encadré « Votre code promo », bouton d'action et mentions légales à droite. Sur mobile (écran de 640 px ou moins), les deux colonnes s'empilent (image en haut, 210 px de haut par défaut, réglable). Conseillé : **largeur maximale 760 à 860 px**.
  - **Image de gauche** : cliquez sur le fond de gauche, puis téléversez l'image (ou collez son adresse). Sans image, le fond de couleur reste affiché. Dans le même panneau :
    - **Cadrage** : *Remplir la colonne* (photo d'ambiance : l'image couvre toute la colonne, recadrée si besoin) ou *Image entière* (produit détouré, logo : l'image n'est pas recadrée et s'affiche au-dessus des textes, sur le fond de couleur).
    - **Taille** (image entière) : très grande, grande, moyenne ou petite.
    - **Position** (grille de 9 cases) : en *Remplir la colonne*, la partie de l'image gardée visible (ex. en haut pour ne pas couper une tête) ; en *Image entière*, la place de l'image dans la colonne.
    - **À la souris** (ou au doigt sur tablette) : cliquez sur l'image pour la sélectionner (cadre bleu). **Glissez-la** (ou la poignée ✥) pour la déplacer, **tirez un coin** pour l'agrandir ou la réduire : ses proportions sont toujours gardées. La colonne passe alors en cadrage **Libre** ; position et taille sont enregistrées en % de la colonne, donc identiques sur le site pour la même largeur de popin. L'image peut dépasser du cadre : la partie qui sort de la colonne est coupée. Choisir un autre cadrage dans la liste annule le placement libre.
    - **Plusieurs images** (ex. produit + logo de la marque + pastille) : cliquez sur une image puis **+ Ajouter une autre image** (ou cliquez sur le fond de la colonne s'il est visible). Autant d'images que vous voulez : chacune se déplace et se redimensionne séparément, la dernière ajoutée passe devant. Les textes de la colonne restent toujours au-dessus des images. Avec plusieurs images, seul le cadrage **Libre** est possible.
    - **Supprimer une image** : cliquez dessus puis sur le **bouton rond rouge ×** du cadre (ou **Retirer** dans le panneau).
    - Le résultat s'affiche aussitôt dans l'éditeur ; **Annuler** remet les réglages d'avant. Sur mobile (écran de 640 px ou moins), l'image entière ou libre est replacée automatiquement au centre, au-dessus des textes : la colonne n'a plus les mêmes proportions.
    - **Taille sur mobile** : *Grande* (image jusqu'à 300 px de haut, colonne d'au moins 290 px ; plusieurs images : 190 px), *Moyenne* (par défaut : 220 px ; plusieurs images côte à côte : 140 px) ou *Petite* (140 px ; plusieurs images : 100 px). En *Remplir la colonne*, règle la hauteur de la colonne (290, 210 ou 160 px). Vérifiez avec **Aperçu ordinateur / mobile** : l'éditeur montre la version ordinateur.
  - **Textes** : cliquez dessus et tapez. **Bouton d'action** et **code promo** : cliquez dessus pour changer l'adresse, le texte ou le code.
  - **Couleurs** (fond de gauche, étiquette, bouton) : onglet **Code HTML**, valeurs `background: #…`.
- **Code promo** (bouton de la barre) : ajoute un bouton « Afficher le code promo ». Au clic, le visiteur voit le code à la place du bouton, et le code est **copié** (message « Code copié »). **La popin reste ouverte.** Le clic est compté une fois par affichage dans **Codes affichés** (fiche et liste). Code : 1 à 40 caractères (lettres sans accent, chiffres, espace, tiret, souligné).
  En code HTML : `<button class="df-code-btn" data-df-code="ETE15">Afficher le code promo</button>`.

- **Bouton qui lance une recherche** : cliquez sur un bouton (ou **Bouton** dans la barre), puis **Au clic › Lancer une recherche sur le site**, et saisissez les **mots recherchés** (ex. `robot piscine dolphin`, 100 caractères au plus). Au clic, la popin se ferme (clic compté) et la **fenêtre de recherche DeepFind s'ouvre avec ces mots**, comme si le visiteur les avait tapés : mêmes résultats, filtres et règles que sa propre recherche.
  - **Moteur de recherche coupé** (Paramètres › Interrupteurs) ou widget indisponible : le bouton envoie vers la **page de secours** si vous en avez indiqué une (ex. la page de résultats du site `/catalogsearch/result/?q=robot+piscine`). Sans page de secours, la popin se ferme simplement.
  - Les mots sont vérifiés à l'avance : testez-les dans la barre de recherche pour voir les produits obtenus.
  - En code HTML : `<a class="df-btn" href="/page-de-secours" data-df-search="robot piscine dolphin">Choisir mon robot</a>`.

> Le code promo reste lisible dans le code de la page du site : ce bouton sert à **mettre en scène** le code et à **mesurer l'intérêt**, pas à le protéger. Ne l'utilisez pas pour un code à usage unique ou confidentiel.

## Popin à la sortie du site

**2. Affichage › Déclenchement › Quand le visiteur s'apprête à quitter le site** :
- **Sur ordinateur** : la popin s'affiche quand la souris quitte la page **par le haut** (vers les onglets, la barre d'adresse ou la croix de fermeture).
- **Sur mobile**, il n'existe pas de signal fiable de départ. La popin s'affiche quand le visiteur **remonte rapidement la page** après l'avoir fait défiler d'au moins un écran. C'est une **approximation** : elle se déclenche moins souvent que sur ordinateur, et parfois chez un visiteur qui ne part pas. Pour ne cibler que l'ordinateur, choisissez **Appareils › Ordinateur uniquement**.
- Le **délai** devient le **temps minimal passé sur la page** avant de surveiller la sortie. Conseillé : 5 à 15 secondes, pour ne pas viser un visiteur qui vient d'arriver.
- Une seule fois par page. Pas d'affichage si la fenêtre de recherche est ouverte. La fréquence et la mémorisation sont les mêmes que pour les autres popins.
- Une popin ne peut pas empêcher le visiteur de fermer l'onglet ou de cliquer sur « Précédent » : les navigateurs l'interdisent. Elle s'affiche seulement **juste avant**, tant que la page est encore ouverte.

**Fonctionnement**
- **Une seule popin par page** : la première de la liste (ordre par glisser-déposer) qui correspond à la page, à l'appareil et que le visiteur n'a pas déjà fermée (ou déjà vue pendant sa visite).
- **Statistiques** (7, 30 ou 90 jours, dans la liste et la fiche) : **affichages**, **clics** sur un lien de la popin, **CTR** (clics / affichages), **fermetures** (croix, touche Échap, clic sur le fond) et **codes affichés** (clics sur « Afficher le code promo », une fois par affichage, avec le taux par rapport aux affichages). Ce sont des totaux par jour, sans donnée personnelle, comptés même si le journal des recherches est désactivé. Les robots et IP bloquées ne sont pas comptés.
- **Délai de prise en compte** : la liste des popins arrive avec la configuration du widget, gardée quelques minutes par les navigateurs. Une création, une modification ou une désactivation est visible sur le site d'ici **6 minutes** au plus.
- **Mémorisation** : dans le navigateur du visiteur (`localStorage` pour les N jours, `sessionStorage` pour la visite), sans cookie ni identifiant, et rien n'est envoyé au serveur. Un autre navigateur, une navigation privée ou un effacement des données du site la font réapparaître.
- **Tester** : le favori « Tester DeepFind » (Paramètres › Intégration) affiche les popins à chaque page, sans les compter ni mémoriser leur fermeture. La page Démo de l'extranet n'affiche pas de popin.
- Projet désactivé : aucune popin. Nécessite le widget `?v=25` ou plus récent (`?v=27` pour la hauteur minimale et la croix à l'extérieur, `?v=57` pour le modèle 2 colonnes, le code promo et la popin à la sortie, `?v=58` pour le bouton qui lance une recherche, `?v=59` pour plusieurs images).

## Ciblage selon la provenance

Une popin peut ne s'afficher que pour les visiteurs venus de certains canaux (newsletter, réseaux sociaux, publicité…) ou d'une campagne UTM : voir [Ciblage selon la provenance](ciblage-par-provenance).

## Détails techniques

- **Données** : table `popins` (réglages), `popin_stats` (affichages, clics, fermetures, codes affichés par jour, sans donnée personnelle). Déclenchement : colonne `popins.trigger_mode` (`delay` ou `exit`), envoyé au widget dans `trigger`. Gabarits : `popin_templates`, page `templates/admin/popin_templates.php`. Code : `src/Rules/Popins.php`, `src/Rules/PopinTemplates.php`, fiche `templates/admin/popin_edit.php` et `public/assets/popins.js`.
- **Diffusion** : les popins en cours arrivent avec `/api/v1/config` ; le choix de la page (adresses, accueil, appareil) se fait **dans le widget**, sans requête supplémentaire par page vue. Configuration gardée 5 minutes dans la session du visiteur et 1 minute par le navigateur : une modification apparaît en 6 minutes au plus.
- **Mémorisation** (navigateur du visiteur, sans cookie) : `localStorage` clé `df-popin:<clé>:<langue>:<id>:<version>` (fermée pour N jours), `sessionStorage` pour la visite. « Reproposer aux visiteurs » change la version. Fréquence **toujours** : rien n'est mémorisé.
- **Mesures** : `POST /api/v1/popin` avec `e=v` (affichée), `c` (clic), `x` (fermée), `r` (code promo affiché) ; jamais en aperçu ni sur la page Démo.
- **Accueil** reconnu : `/`, `/fr`, `/fr_fr` (racine d'une langue ou d'une boutique). Un code de boutique plus long (ex. `/default/`) n'est pas reconnu : utilisez alors une adresse « est exactement ».
- **Modèle 2 colonnes** : classes `df-pp2`, `df-pp2-media`, `df-pp2-body`, `df-pp2-tag`, `df-pp2-big`, `df-pp2-sub`, `df-pp2-kicker`, `df-pp2-title`, `df-pp2-text`, `df-pp2-code`, `df-pp2-cta`, `df-pp2-legal` dans `public/widget/deepfind.css` (`?v=49`) ; colonnes inversées : `df-pp2 df-pp2-rev` ; contenu unique : `df-pp1`, `df-pp1-tag`, `df-pp1-kicker`, `df-pp1-title`, `df-pp1-text`, `df-pp1-code`, `df-pp1-cta`, `df-pp1-chips` / `df-pp1-chip`, `df-pp1-legal` (`?v=53`) ; liste à coches `ul.df-pp-checks`, lien secondaire `a.df-pp-link`, boutons de recherche rapide aussi dans `df-pp2` (`?v=55`). Gabarits fournis : `src/Rules/PopinTemplates.php` (BUILTIN) ; gabarits enregistrés : table `popin_templates`. Bouton de code : `button.df-code-btn[data-df-code]` ; bouton de recherche : `data-df-search` sur un lien ou un bouton ; accepté par les trois filtres HTML (serveur, éditeur, widget), toujours de type `button`.
