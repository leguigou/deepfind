# Utiliser l'extranet

L'extranet s'utilise depuis `/admin`, avec le jeton `ADMIN_TOKEN`. La connexion est mémorisée **10 jours** par défaut, à compter de la connexion, et se ferme après **2 heures d'inactivité** (rouverte seule tant que la connexion est mémorisée) : ces deux durées se règlent dans **Sécurité › Accès à l'extranet**. Le bouton « Se déconnecter » révoque le cookie de ce navigateur ; « Déconnecter tous les navigateurs » (même page) ferme toutes les connexions sauf la vôtre. Il n'y a pas de comptes utilisateurs. Le menu de gauche se replie, et le bouton en bas du menu bascule entre les thèmes sombre et clair ; ces deux choix sont mémorisés.

## Les menus

| Rubrique | Page | À quoi ça sert |
| --- | --- | --- |
|  | Tableau de bord | État du moteur, recherches et taux sans résultat sur 24 h, nombre de produits (et de produits désactivés auto), résumé sécurité (blocages, alertes, contrôle du widget, connexions refusées), derniers imports, alertes de configuration |
| **Analyse** | [Temps réel & charge](../analyse/temps-reel-et-charge) | Supervision en direct : visiteurs actifs, recherches par minute, temps de réponse (moyenne, 95e percentile), pages vues, erreurs, charge du processeur et mémoire ; courbes et carte heure par heure sur 5 jours |
|  | [Parcours](../analyse/parcours) | Chronologie datée de la journée des visiteurs qui ont cherché ou cliqué sur un carrousel : pages, recherches, clics, panier, commande. Sans cookie, conservée 24 h, désactivée par défaut |
|  | [Audience](../analyse/audience) | Statistiques quotidiennes **anonymes** : visiteurs, part qui cherche, recherches par visiteur, clics, mobile / tablette / ordinateur, évolution jour par jour, [parcours d'achat](../analyse/parcours-d-achat), export CSV |
|  | [Statistiques](../analyse/statistiques-et-journal) | Top requêtes, **recherches sans résultat exact** (aucun résultat ou seulement des approchants) avec ajout direct d'un **synonyme**, d'une redirection ou d'un résultat personnalisé, **produits les plus cliqués** (clics, requêtes d'origine, position moyenne), requêtes avec résultats mais sans clic, export CSV |
|  | [Journal des recherches](../analyse/statistiques-et-journal) | Détail filtrable et exportable |
| **Catalogues** | [Flux & mapping](../catalogue/mapping) | Sources (URL complet/delta, authentification), **mapping visuel**, mapping JSON avancé, **test du mapping sans indexer**, **planification des imports**, imports manuels |
|  | [Imports](../catalogue/imports) | Historique paginé (50 par page, du plus récent au plus ancien ; durée, **écart avec l'import précédent**), rapports (motifs de rejet, exemples de SKU rejetés), suivi en direct |
|  | [Produits désactivés](../catalogue/produits-desactives) | Produits retirés des recherches avec le bouton « Désactiver » de l'aperçu interne, avec filtre, « Activer » et « Tout réactiver » |
|  | [Articles de blog](../catalogue/articles-de-blog) | Articles importés depuis le flux du blog : image, titre, catégories, date, lien ; recherche comme sur le site, filtre par catégorie |
|  | [Aperçu interne](../recherche-et-pertinence/pertinence-et-classement) | Résultats avec **marge, score métier, ventes, règles appliquées**, libellés produits affichés, boost rapide, épinglage, désactivation |
| **Optimisations** | [Pertinence de la recherche](../recherche-et-pertinence/pertinence-et-classement) | Correspondance des mots, pertinence minimum, importance des champs (glisser-déposer), bonus « mot au début du nom » |
|  | [Score métier](../recherche-et-pertinence/score-metier) | Poids des critères (stock, marge, ventes, clics, nouveauté, boosts), importance face à la pertinence, ruptures en fin de liste, recalcul des scores |
|  | [Règles de boost](../recherche-et-pertinence/regles-de-boost) | Coefficients appliqués aux produits qui remplissent des conditions |
|  | [Résultats personnalisés](../recherche-et-pertinence/resultats-personnalises) | Produits affichés en premier, seuls ou exclus pour certaines recherches |
|  | [Filtres par page](../recherche-et-pertinence/filtres-par-page) | Résultats selon la **page du site** (adresse), sans mot-clé : uniquement certains produits, filtre pré-coché retirable, ou exclusion |
|  | [Synonymes & alias](../recherche-et-pertinence/synonymes) | Une ligne = des mots qui donnent les mêmes résultats, séparés par des virgules (ex. `ecoflow, ecoflau, ecauflo`) ; option « sens unique » (le 1er mot mène aux suivants) ; recherche et modification dans le tableau ; import CSV (`samples/synonymes.csv`) ; l'Aperçu interne indique les synonymes appliqués à une recherche |
|  | [Redirections](../recherche-et-pertinence/redirections) | Envoyer certaines recherches vers une page |
| **Recommandations** | [Bannières de recherche](../recommandations/bannieres) | Image ou code HTML en haut des résultats |
|  | [Bannières du site](../recommandations/bannieres-du-site) | Image ou code HTML insérés dans un bloc des pages du site choisies : dates, classe(s) et CSS, lien même onglet ou nouvel onglet, duplication, recherche, vues, clics et CTR |
|  | [Popins](../recommandations/popins) | Fenêtre affichée sur les pages du site choisies (accueil, adresses), avec période, délai, fréquence et statistiques ; ciblage selon la provenance du visiteur |
|  | [Carrousels](../recommandations/carrousels) | Bandeaux de produits qui défilent : produits manuels, automatiques, similaires, personnalisés, tendances, achetés ensemble, aussi regardés, page panier (livraison offerte) ; ciblage selon la provenance ; apprentissage par les clics |
|  | [Campagnes](../recommandations/campagnes) | Produits à pousser sur une période (choisis un par un ou par règles) : clics, affichages, paniers, commandes et chiffre d'affaires par produit et par emplacement, comparés à la période précédente |
|  | [Libellés produits](../recommandations/libelles-produits) | Étiquettes (« Promo », « Exclu web »…) sur l'image des produits selon des conditions : style CSS avec aperçu en direct, 9 emplacements, priorité par glisser-déposer, nombre maximum par emplacement |
|  | [Envoi de notifications](../recommandations/notifications) | Messages envoyés aux abonnés (téléphone, ordinateur) : rédaction, destinataires, programmation, affichages et clics, voir et dupliquer un message, import d'image, liste des abonnés, groupe de test |
|  | [Démo du widget](../affichage-du-widget/tester-sur-le-site) | Le widget sur une page de démonstration, avec le **layer de votre choix** |
| **Sécurité** | [Robots & limites](../exploitation/anti-robots) | Limites par IP et robots refusés (réglages), ce que voit un visiteur bloqué (message modifiable ou widget retiré), IP les plus actives, requêtes répétées, alertes |
|  | [IP & plages bloquées](../securite-et-rgpd/securite) | Blocage d'une IP ou d'une **plage** (`203.0.113.0/24`), durée, motif ; requêtes refusées du jour ; déblocage |
|  | [Contrôle du widget](../securite-et-rgpd/securite) | Vérifie que les appels viennent du widget (jeton signé) : désactivé, observation (comptage) ou blocage |
|  | [Accès à l'extranet](../securite-et-rgpd/securite) | IP ou plages autorisées à ouvrir l'extranet (vide = toutes), avec garde-fou |
|  | [Journal de sécurité](../securite-et-rgpd/securite) | Alertes par motif (robots, connexions à l'extranet refusées) et blocages d'IP de la période |
|  | [Alertes e-mail](../securite-et-rgpd/alertes-e-mail) | Adresses prévenues par e-mail : import en échec ou bloqué, produits désactivés en masse, baisse du catalogue, pic de blocages de sécurité |
| **Paramètres** | [Interrupteurs](../exploitation/couper-une-fonction-en-urgence) | Couper en urgence une seule fonction sur le site (moteur de recherche, bannières, carrousels, popins…), sans toucher aux autres |
|  | [Moteur de recherche](../exploitation/moteur-de-recherche) | Clic dans le champ vide (recherches populaires, premiers produits du moteur), touche Entrée, bouton « Tout voir », autocomplétion d'origine, photo au survol, réglages des résultats |
|  | [Projets](../exploitation/projets) | Production, Test… |
|  | [Clés](integrer-le-widget) | Clés publiques et domaines autorisés |
|  | [Intégration](../affichage-du-widget/layers-filtres-et-tris) | Layers, filtres, options de tri, code du site, favori de test |
|  | [Variables](../affichage-du-widget/variables-et-textes) | Variables système (lecture seule), textes du widget modifiables par langue, variables personnalisées `{{code}}` |
|  | [Emplacements](../recommandations/bannieres-du-site) | Emplacements des bannières du site : blocs du site nommés (sélecteur CSS + position) que le webmaster choisit par leur nom dans la fiche d'une bannière du site |
|  | [Notifications](../recommandations/notifications) | Invitation à recevoir les notifications : forme (bandeau, popin, cloche, bloc), appareils (téléphones seulement…), exclusion des iPhone, contenu, style, installation du sw.js |
|  | [Mesure d'audience](../analyse/audience) | Réglages de la mesure : activation, types de mesure (pages vues, recherches, clics, panier), Parcours, empreinte enrichie, consentement (cookie du bandeau cookies), heure de la journée de mesure, pages mesurées |
|  | [Cache](../exploitation/cache) | État et purge des caches |
|  | [Données enregistrées](../exploitation/donnees-enregistrees) | Volume enregistré (recherches, clics, parcours, statistiques…), place en base, plus ancienne donnée, conservation automatique ; purge par type (plus de 30 jours… ou tout) et compactage |
|  | [Paramètres](../exploitation/parametres) | Journaux, sécurité des imports, seuil de livraison offerte (les limites anti-robots sont dans Sécurité › Robots & limites) |
| **Aide** | Aide | Documentation complète (wiki), s'ouvre dans un nouvel onglet : rubriques à gauche ; à droite, toutes les pages de la rubrique à la suite, la page lue étant surlignée à gauche pendant le défilement ; recherche. Adresse `/admin/wiki` (raccourci `/wiki`), connexion à l'extranet requise. Contenu : fichiers Markdown de `docs/wiki/` (voir « Contribuer à l'aide » sur sa page d'accueil) |

> 💡 Le projet affiché en haut du menu (Production, Test…) s'applique à toutes les pages : réglages, règles et statistiques sont propres à chaque projet. Voir [Projets](../exploitation/projets).
