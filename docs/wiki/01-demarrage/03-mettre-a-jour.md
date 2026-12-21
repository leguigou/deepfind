# Mettre à jour DeepFind

Une mise à jour suit toujours les mêmes étapes, d'abord sur la **recette**, puis en production.

## Étapes

1. **Récupérer le code** de la version voulue (`git pull` sur la branche de production, ou déploiement habituel).
2. **Mettre à jour la base** : `php bin/console install`. Commande rejouable : elle crée les tables manquantes, ajoute les colonnes et élargit les listes de valeurs, sans rien effacer.
3. **Import complet** si la mise à jour le demande (nouveau champ indexé, ex. adresse des produits pour les carrousels « similaires ») : bouton dans *Catalogues › Imports* ou `php bin/console import:run --source=produits_fr`.
4. **Numéro du widget** : remplacer `?v=…` dans la balise du site par le numéro affiché dans *Paramètres › Intégration* (voir plus bas).
5. **Vérifier** : recherche sur le site, *Analyse › Temps réel & charge*, popins et carrousels avec l'aperçu.

## Le numéro `?v=` du widget

Le serveur renvoie **toujours le dernier fichier** du widget, quel que soit le numéro. Le numéro ne sert qu'à forcer les navigateurs à ne pas réutiliser leur copie en mémoire (gardée **24 heures**, réglage Apache de `/widget/`).

- Sans changer le numéro : les nouveaux visiteurs et la navigation privée reçoivent tout de suite la nouvelle version ; les autres jusqu'à 24 h plus tard. Un cache placé devant DeepFind (CDN, Varnish) peut aussi garder l'ancienne version jusqu'à son expiration.
- En changeant le numéro : tout le monde reçoit la nouvelle version immédiatement. **Recommandé à chaque mise à jour.**
- Le style (`deepfind.css`) suit automatiquement : c'est le script qui le charge, avec son propre numéro.

## Versions du widget

| Version | Nouveautés principales |
|---|---|
| 25 | Popins |
| 26 | Popins au contenu HTML (éditeur visuel) |
| 27 | Hauteur minimale des popins, croix à l'extérieur |
| 28 | Carrousels de produits |
| 29 | Aperçu direct, modèle de carte par carrousel |
| 30 | Variable `{{url}}` dans le modèle de carte |
| 31 | Lien de la carte modifiable |
| 32 | Fréquence « toujours » des popins |
| 33 | Flèches en chevron fin, classes du titre des carrousels |
| 34 | Textes du widget et variables personnalisées |
| 35 | Parcours d'achat : barre ouverte, fermeture sans clic, panier et commandes (DeepFind.track, dataLayer GA4), pages vues pour les parcours |
| 36 | Ciblage selon la provenance, panier du visiteur pour les recommandations (DeepFind.cart, panier Magento), message de livraison offerte, produit de la page pour « aussi regardé » |
| 37 | Notifications : invitation à s'abonner (bandeau, popin, cloche, bloc), abonnement Web Push |
| 38 | Notifications : croix de fermeture en haut à droite (invitation et fenêtre de la cloche), compteurs par appareil |
| 39 | Articles de blog aussi dans la colonne des résultats sur mobile (sous les premiers produits, ou sous « Aucun résultat ») ; feuille de style `?v=33` |
| 40 | Notifications : cloche cachée une fois le visiteur abonné (réglage) ; croix de fermeture dessinée (parfaitement centrée) ; abonnement vérifié auprès de DeepFind (message « Inscription impossible… » en cas d'échec, au lieu d'un échec silencieux) ; abonnement fait avec d'autres clés (autre serveur DeepFind) refait automatiquement ; feuille de style `?v=34` |
| 41 | Filtres : petit espace entre les valeurs (deux valeurs cochées ne se collent plus) ; feuille de style `?v=35` |
| 42 | Libellés produits sur l'image des cartes (recherche et carrousels) ; feuille de style `?v=37` |
| 43 | Jeton du widget renvoyé dans chaque appel (Sécurité › Contrôle du widget) ; configuration relue et nouvel essai si le jeton est refusé |
| 44 | Visiteur bloqué : message modifiable à la place des résultats, ou widget retiré au profit de la recherche du site (Sécurité › Robots & limites) |
| 45 | Touche Entrée : lancer un autre layer (ex. « Intégré »), sur la page en cours ou sur la page de résultats du site (Paramètres › Moteur de recherche) |
| 46 | Clic dans le champ de recherche vide : recherches populaires cliquables et premiers produits du moteur, mêmes règles qu'une recherche ou tri au choix (Paramètres › Moteur de recherche) ; feuille de style `?v=38` |
| 47 | Clic dans le champ vide : produits suivants chargés au défilement (option) ; plus jamais de défilement horizontal dans la fenêtre (cartes ou images trop larges) ; feuille de style `?v=39` |
| 48 | Clic dans le champ vide : produits en **slider** (rangée qui défile avec flèches, suite chargée au bout) au choix ; adresse de la page envoyée pour appliquer les filtres par page (option) ; feuille de style `?v=40` |
| 49 | Clic dans le champ vide : **colonne de gauche** (dernières recherches du visiteur avec croix et « Tout effacer », recherches populaires, catégories, valeurs d'un attribut, derniers articles du blog) ; clic sur une catégorie = produits filtrés ; flèches du slider de chaque côté ; bouton Fermer plus grand ; feuille de style `?v=41` |
| 50 | **Bannières du site** : bannières insérées dans un bloc des pages du site (classe(s) et CSS, lien même onglet ou nouvel onglet, vues et clics comptés) ; bouton Fermer de la même taille que le champ de recherche et centré sur lui ; slider du champ vide défilable au doigt même si un script du site bloque les gestes, et en glissant à la souris ; colonne de gauche : valeurs d'un attribut même s'il n'est pas un filtre du layer, articles de blog à adresse relative acceptés ; barre de défilement du slider masquée, flèches fines comme les carrousels ; dernières recherches du visiteur en pastilles (✕ et « Tout effacer ») au-dessus des produits ; fenêtre du champ vide limitée à la hauteur de son contenu, page grisée dessous (ordinateur) ; feuille de style `?v=48` |
| 51 | **Interrupteurs** (Paramètres › Interrupteurs) : moteur de recherche coupable seul, la barre de recherche du site reste alors d'origine pendant que bannières, carrousels et popins continuent ; feuille de style `?v=48` |
| 52 | **Bannières du site** : insérées seulement une fois l'image chargée et la feuille de style du widget appliquée (3 s au plus), pour éviter un bref clignotement à l'affichage |
| 53 | **Bannières du site** : si le thème reconstruit le bloc après le chargement (la bannière disparaît puis revient sans image), la bannière d'origine est remise aussitôt à sa place pendant 15 s : plus de clignotement |
| 54 | **Libellés produits** : variables du flux dans le texte (`{bon_achat}`, `{marque|majuscules}`…), remplacées pour chaque produit |
| 55 | **Libellés produits** : marge autour des libellés réglable (0 = alignés sur la marque et le nom du produit) |
| 56 | **Libellés produits** : la marge autour des libellés s'applique quel que soit l'ordre de chargement des styles sur le site |
| 57 | **Popins** : modèle « 2 colonnes », bouton « Afficher le code promo » (clic compté), affichage à la sortie du site ; feuille de style `?v=50` (image de gauche : cadrage, taille, position) |
| 58 | **Popins** : bouton « Lancer une recherche » : la popin se ferme et la fenêtre de recherche DeepFind s'ouvre avec les mots choisis (page de secours si le moteur est coupé) ; image de gauche du modèle déplaçable et redimensionnable à la souris ; feuille de style `?v=51` |
| 59 | **Popins** : plusieurs images dans la colonne de gauche du modèle (chacune déplaçable, redimensionnable, supprimable), côte à côte sur mobile ; feuille de style `?v=52` |
| 60 | **Popins** : gabarits « image à droite » (`df-pp2-rev`) et « contenu unique » (`df-pp1`, boutons de recherche rapide `df-pp1-chip`) ; feuille de style `?v=53` |
| 61 | **Popins** : images plus grandes sur mobile (colonne de gauche du modèle 2 colonnes) et réglage « Taille sur mobile » (`df-pp2-ml` grande, `df-pp2-ms` petite) ; feuille de style `?v=54` |
| 62 | **Popins** : 10 nouveaux gabarits fournis (vente flash, soldes, guide d'achat, livraison offerte, retrait en magasin, bienvenue, sortie du site ×2, page panier ×2) ; menu des listes en bouton rond ; feuille de style `?v=55` |
| 63 | **Popins** : gabarits « Produit » (photo, nom, prix, prix barré, remise, stock et note du produit remplis avec les données du dernier import ; popin non affichée si le produit est introuvable ou en rupture) ; feuille de style `?v=56` |
| 64 | **Popins** : zoom photo des gabarits « Produit » (130 % ou 160 %, pour les photos avec beaucoup de marge blanche) ; feuille de style `?v=57` |
| 65 | **Recherche** : cases « En stock » / « En promotion » stylisées (plus grandes, coins arrondis, coche blanche sur la couleur d'accent `--df-accent`) ; feuille de style `?v=58` |
| 66 | **Recherche** : classe `df-input` posée sur le champ de recherche du site pris en charge par DeepFind (retirée si le widget se retire) : style possible dans *Paramètres › Intégration › CSS*, ex. `.df-input { border: solid 2px #22114c; }` |
| 67 | **Bannières de recherche** : bannière affichée **au clic dans le champ vide**, avant la saisie (case « Au clic dans le champ vide » de la bannière) ; feuille de style `?v=59` ; nouvelle colonne et table (`php bin/console install`) |
| 68 | **Clic dans le champ vide** : dernières recherches gardées au choix dans le navigateur du visiteur ou par **empreinte du jour, côté serveur** (rien dans le navigateur, reproposées le jour même) ([Moteur de recherche](../exploitation/moteur-de-recherche)) |
| 69 | **Audience** : empreinte enrichie facultative (langue du navigateur et résolution d'écran jointes aux appels si le réglage est actif) ([Audience](../analyse/audience)) |
| 70 | *Numéro non utilisé* : déjà présent dans la balise du site Cabesto alors qu'elle chargeait le widget v66 (un navigateur pourrait garder l'ancien fichier en cache) |
| 71 | **Consentement** : lecture du cookie du bandeau du site (Axeptio…), réponse globale du visiteur (accepté, partiel, refusé, sans réponse) comptée dans l'Audience et affichée dans les Parcours ; carrousels personnalisés **à la journée** sans consentement, prolongés dans le navigateur avec consentement ; **durée de l'historique** dans le navigateur réglable de 1 à 90 jours (`php bin/console install`) ([Audience](../analyse/audience), [Personnalisation et consentement](../recommandations/carrousels/personnalisation-et-consentement)) |

## Nouveautés récentes (extranet)

À installer avec `php bin/console install` (nouvelles colonnes et tables), puis widget `?v=50`.

| Où | Nouveauté |
|---|---|
| Paramètres › Moteur de recherche (nouvelle page) | **Touche Entrée** : page de résultats du site, fenêtre DeepFind, ou **autre layer** (ex. « Intégré ») sur la page en cours ou sur la page de résultats ; **adresse de la page de résultats** réglable dans l'extranet (sans toucher au code du site) ; bouton **« Tout voir »** : page de résultats, comme la touche Entrée, ou masqué ; **clic dans le champ vide** : recherches populaires et/ou premiers produits du moteur ; réglages des résultats déplacés depuis Paramètres ([Moteur de recherche](../exploitation/moteur-de-recherche)) |
| Paramètres › Données enregistrées | Nouvelle page : volume enregistré et place en base par type de données, conservation, purge et compactage ([Données enregistrées](../exploitation/donnees-enregistrees)) |
| Menu | **Résultats personnalisés** et **Filtres par page** passent de Recommandations à **Optimisations** (sous Règles de boost) : ils changent les produits affichés par la recherche. Adresses et fonctionnement inchangés |
| Projets | **Importer une configuration (JSON)** : contenu du fichier en arborescence, comparé au projet ; copier ou importer une valeur, un élément, une rubrique ou tout le fichier ; fusion ou copie exacte ; sauvegarde automatique avant chaque import. **Filtres par page** ajoutés à l'export, à la copie entre projets et aux sauvegardes ([Projets](../exploitation/projets)) |
| Sécurité (nouveau menu) | **Robots & limites** (déplacé depuis Catalogues, réglages des limites sur la même page), **IP & plages bloquées** (plages comme `203.0.113.0/24`), **Contrôle du widget** (jeton signé, mode observation par défaut), **Accès à l'extranet** (IP autorisées, désactivé par défaut), **Journal de sécurité** (dont connexions à l'extranet refusées) ; **visiteur bloqué** : message modifiable ou widget retiré ; configuration du widget protégée ; résumé sécurité sur le **Tableau de bord** ([Sécurité](../securite-et-rgpd/securite)) |
| Recommandations › Libellés produits | Nouvelle page : étiquettes sur l'image des produits selon des conditions, style CSS avec **aperçu en direct**, **9 emplacements**, **priorité** par glisser-déposer, nombre maximum **par emplacement**, période facultative ([Libellés produits](../recommandations/libelles-produits)) |
| Recommandations › Campagnes | Produits choisis **par règles** (comme les boosts) ; **mise en avant pendant la campagne** dans la recherche et les carrousels ; résultats et formulaire sur deux pages, bouton « Modifier » ([Campagnes](../recommandations/campagnes)) |
| Recommandations › Envoi de notifications | **Groupe de test**, liste des abonnés, **Voir** et **Dupliquer** un message, **Importer une image** ([Notifications](../recommandations/notifications)) |
| Catalogues › Articles de blog | Nouvelle page : articles importés, recherche, catégories ([Articles de blog](../catalogue/articles-de-blog)) |
| Catalogues › Aperçu interne | Déplacé depuis Recommandations |
| Catalogues › Flux & mapping | Blog en **sitemap** (identifiant facultatif, `loc`, `lastmod`, balises à préfixe), page **Tester** plus parlante ([Mapping](../catalogue/mapping), [Formats des flux](../catalogue/formats-des-flux)) |
| Catalogues › Flux & mapping | **Changement de fichier détecté** : nouvelle adresse analysée tout de suite, champs mappés disparus et nouvelles balises signalés sur le mapping et dans le rapport d'import ([Mapping](../catalogue/mapping)) |
| Catalogues › Imports | Historique **paginé** ; page d'un import : résumé en 5 cartes, produits vendables et désactivés auto ([Imports](../catalogue/imports)) |
| Recommandations › Filtres par page | Nouveau nom du menu « Règles » (fonctionnement inchangé) ([Filtres par page](../recherche-et-pertinence/filtres-par-page)) |
| Optimisations › Règles de boost | **Pages du site** : règle appliquée seulement quand le visiteur cherche depuis certaines pages (ex. adresse contient `/alimentation`) ; nouvelle colonne `pages` (`php bin/console install`) ([Règles de boost](../recherche-et-pertinence/regles-de-boost)) |
| Catalogues › Flux & mapping | **Exclure des produits de l'import** selon des conditions (ex. attribut « Exclu produit ») ([Mapping](../catalogue/mapping)) |
| Optimisations › Règles de boost | Produit affiché sous chaque SKU, **fiche complète** au clic ([Règles de boost](../recherche-et-pertinence/regles-de-boost)) |
| Paramètres › Intégration › Filtres | **Valeurs masquées** (ex. catégories « Destockage, Soldes »), en **tags** avec bouton « + » et aperçu des valeurs concernées ([Layers, filtres et tris](../affichage-du-widget/layers-filtres-et-tris)) |
| Widget (v39 à v44) | Articles de blog sous les premiers produits sur mobile ; croix des notifications centrée ; espace entre les valeurs des filtres ; libellés produits ; jeton du widget ; visiteur bloqué |
