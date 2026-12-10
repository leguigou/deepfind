# Imports

## Imports complet et delta

![Historique des imports](docs/screenshots/14-imports.png)

**Depuis l'extranet :** **Catalogues › Flux & mapping** › menu **« ⋮ »** de la ligne du flux › **« Lancer un import complet »** (ou **« Lancer un import delta »**), ou bouton **« Importer maintenant »** en haut de la fiche de la source.
- L'import est mis en file d'attente puis traité **en arrière-plan** par le worker (Supervisor), ou par la tâche cron `schedule:run --work` sans Supervisor. Vous arrivez directement sur sa **page de suivi**, qui se met à jour toute seule toutes les 2 secondes. Vous pouvez la quitter : l'import continue.
- **Étapes affichées** : téléchargement (Mo reçus / Mo total), comptage des éléments du flux, lecture, regroupement parents/enfants (flux à plat), indexation dans Meilisearch, bascule. Avec le pourcentage global, le temps écoulé et le **temps restant estimé**.
- **Résumé sous la progression** : **statut** et date ; **source** et type (import complet, mise à jour delta, scores) ; **produits du flux** (lus, indexés, rejetés) ; **durée** et mémoire ; **index en ligne** : documents au total, dont **vendables** (comparés à l'import précédent) et **désactivés auto** (produits absents du flux, gardés 90 jours sans être affichés, voir [Produits désactivés](produits-desactives)). C'est pourquoi l'index peut compter plus de documents que de produits indexés. Puis, si le fichier ne ressemble plus à celui du mapping (élément produit renommé, champs mappés disparus, nouvelles balises), un encadré d'alerte avec un lien vers le mapping (voir [Mapping](mapping)) ; les attributs filtrables détectés et, s'il y en a, les motifs de rejet.
- **Historique** (*Catalogues › Imports*, 50 imports par page, du plus récent au plus ancien, avec « Plus récents », « Précédents », « Suivants », « Plus anciens ») : début, fin, **durée**, éléments lus, indexés, rejetés, et **écart** avec l'import complet précédent : en vert les produits nouveaux ou revenus dans le flux, en rouge les produits désactivés auto (détail au survol).
- **Résultats immédiats** : dès la bascule, la recherche renvoie les nouveaux résultats. Tous les caches sont invalidés automatiquement.

**En ligne de commande** (affiche la progression par tranche de 10 %) :

```bash
php bin/console import:run --source=produits_fr
```

**Flux volumineux :** le fichier est téléchargé sur disque, puis lu au fil de l'eau. La mémoire reste constante quelle que soit sa taille.
- Mesure en test (environ 15 000 produits avec variantes) : **20 Mo de mémoire** pour un flux de **40 Mo**, comptage préalable en moins d'une seconde.
- La durée totale dépend surtout de l'indexation par Meilisearch, à mesurer sur votre serveur. L'import complet relit aussi l'index en ligne pour calculer l'écart.

## Flux toujours à jour (contournement du cache du site)

À chaque téléchargement (import, « Tester la connexion », mapping), DeepFind demande une version **fraîche** du flux :
- il ajoute à l'adresse un paramètre qui change à chaque fois, par ex. `…/products_fr.xml?_df=1765201234a1b2c3` (ou `&_df=…` si l'adresse contient déjà un `?`) : le cache du site, d'un CDN (Cloudflare…) ou d'un proxy ne peut pas renvoyer une ancienne copie ;
- il envoie aussi les en-têtes `Cache-Control: no-cache` et `Pragma: no-cache`.

Le paramètre n'est **pas ajouté** aux adresses signées (liens temporaires S3, Azure, Google Cloud : paramètres `X-Amz-Signature`, `signature`, `sig`, `se`, `expires`, `token`), car la signature ne serait plus valide. Si un serveur refuse les paramètres inconnus, désactivez-le sur le serveur DeepFind : `FEED_NO_CACHE_PARAM=0` dans `.env` (les en-têtes restent envoyés).

À savoir : chaque import télécharge alors le flux depuis le site lui-même (pas depuis le cache) ; pour un très gros flux, cela sollicite un peu plus le serveur du site.

## Planification

Dans la fiche de chaque flux (**Flux & mapping › nom du flux**), section « Planification des imports » :
- choisissez un préréglage (« Chaque nuit à 3 h 15 », « Toutes les 15 min de 6 h à 23 h »…) ou saisissez une expression cron standard (`minute heure jour mois jour-semaine`, ex. `30 2 * * 1-6`) ;
- les **3 prochaines exécutions** s'affichent après l'enregistrement, et la liste des flux montre la prochaine ;
- les horaires sont ceux du serveur (`APP_TIMEZONE`, Europe/Paris par défaut) ;
- un import n'est lancé que si la source est **active** et si l'import précédent de cette source est terminé (sinon le créneau est sauté) ;
- l'import delta planifié n'a lieu que si une URL de flux delta est renseignée ;
- le tableau de bord signale un planificateur arrêté (aucun passage depuis 5 minutes alors que des imports sont planifiés).

## Produits absents du flux : désactivation automatique

À chaque **import complet**, DeepFind compare le flux avec l'index en ligne, par SKU :
- un produit **absent du flux** (ou rejeté, par exemple `enabled = 0` ou prix nul) devient **non vendable** : il est gardé **90 jours** dans l'index, sans jamais être proposé aux visiteurs, puis retiré ;
- s'il **revient dans le flux complet**, il est **réactivé automatiquement** ;
- une **désactivation manuelle** reste indépendante du flux.

Le contrôle de sécurité de l'import (« Bloquer l'import si le catalogue baisse de plus de … % » (Paramètres › Imports du catalogue), 20 % par défaut) porte sur les produits vendables. Le tableau de bord compte les produits désactivés auto à part.

> Après une mise à jour qui apporte cette fonction, lancez un **import complet** : le filtre « vendable » ne s'active qu'une fois l'index reconstruit.

## Trouver un produit dans les flux

En haut de **Catalogues › Imports**, saisissez une référence : **SKU** d'un produit, **SKU enfant** (déclinaison : taille, couleur…) ou **EAN**, puis **Trouver un produit dans les flux**. La page indique :
- **dans la recherche du site** : le produit qui porte cette référence (avec son SKU parent s'il s'agit d'une déclinaison), en ligne ou désactivé automatiquement, en stock ou non, et un lien vers l'aperçu interne ;
- **pour chaque flux de produits** du projet : si la référence est dans le fichier du **dernier import complet** et dans celui du **dernier delta** (fichiers gardés sur le serveur ; à défaut, le dernier téléchargement du flux), à quelle position, et **l'extrait XML du produit** tel qu'il a été reçu, avec la ligne de la référence surlignée et son emplacement (ex. `product/variants/variant[2]/sku`) ;
- **le produit dans les derniers imports** de ce flux (déplier) : indexé, rejeté (avec le motif), exclu, supprimé par un delta ou absent du fichier, avec le prix et le stock à chaque fois.

La recherche porte sur la **valeur entière** (majuscules et minuscules confondues) : « C4-PREDATOR-40 » ne trouve pas « C4-PREDATOR-40-41 ». Elle trouve la référence :
- seule dans une balise ou un attribut (`<sku>NU-0022419-7064</sku>`) ;
- dans une **liste** de références (`<enfants>NU-0022419-7064,NU-0022419-7065</enfants>`, séparateurs `,` `;` `|`) ;
- **construite par le mapping** quand elle n'est pas écrite telle quelle dans le fichier (ex. préfixe « PC » ajouté au SKU parent, remplacement) : chaque produit est alors passé au mapping, comme à l'import ; la page l'explique (champ, chemin, transformations) et surligne la valeur d'origine. Les fichiers très volumineux sont parcourus en flux ; si la recherche dépasse environ 90 secondes, elle est interrompue et signalée (téléchargez alors le XML complet). Les fichiers ne sont gardés que pendant la durée réglée dans **Paramètres › Imports du catalogue** (5 jours par défaut).

## Historique des modifications d'un produit

Depuis la page **Trouver un produit dans les flux**, bouton **Historique des modifications** sur la carte du flux (ou directement **Catalogues › Imports › Historique des modifications**, adresse `/admin/imports/changes`). Le produit est relu dans **chaque fichier gardé** du flux (les 30, 60 ou 100 derniers imports), puis comparé d'un fichier à l'autre, **balise par balise et attribut par attribut**, tel qu'il a été reçu : prix, prix final, tarifs, stock, `dispo_produit`, désactivation, libellés…
- **Modifications** (du plus récent au plus ancien) : pour chaque import où quelque chose a changé, la date, le numéro d'import (lien) et, champ par champ, la valeur **avant** et **après** (« (absent) » : balise ajoutée ou retirée du flux). Sont aussi signalés : produit **absent d'un import complet**, **de retour** dans le flux, **suppression demandée par un delta**. Les imports sans changement pour ce produit sont seulement comptés.
- **Filtrer les champs** : tapez un mot (« price », « dispo ») ou cliquez sur l'un des champs les plus souvent modifiés.
- **Valeurs actuelles** (déplier) : chaque champ du produit dans le dernier fichier où il apparaît, avec la date de sa dernière modification.
- **Exporter l'historique (CSV)** : une ligne par champ modifié (date, import, champ, avant, après), séparateur « ; ».

Bon à savoir :
- Les champs portent leur **chemin dans le flux** (ex. `price`, `attributes/attribute[code=dispo_produit]`, `variants/variant/in_stock`) ; quand le mapping lit ce chemin, le champ DeepFind correspondant est indiqué à côté.
- **SKU enfant** porté par une déclinaison (`<variant>`) : seule **cette déclinaison** est suivie, avec les champs du produit parent ; les autres déclinaisons sont ignorées. SKU parent : toutes les déclinaisons sont suivies (`variant[1]`, `variant[2]`…).
- **SKU enfant écrit dans une liste** du produit parent (ex. `<skus_enfants>NT-0014401-B1DB-XS_M,NT-0014401-B1DB-M_L,…</skus_enfants>`) : il n'a pas de fiche à lui dans le flux, l'historique suit donc **le produit parent** (prix, dispo… communs à ses déclinaisons) et la page le précise. Le tableau **Présence de … dans les fichiers lus** (avec une frise verte / rouge) indique pour chaque import : **dans la liste**, **pas dans la liste (parent présent)**, produit absent du fichier, non concerné par le delta. Le retrait de la liste (ou le retour) apparaît dans les modifications (« retiré de la liste des SKU enfants ») ; pour une liste modifiée, les références **retirées** et **ajoutées** sont détaillées sous la nouvelle valeur.
- **Delta** : seul ce que le delta contient est comparé (un champ absent d'un delta n'est pas considéré comme retiré).
- L'historique ne remonte pas plus loin que les fichiers gardés (**Paramètres › Imports du catalogue**, 5 jours par défaut, 90 au plus) : allongez cette durée pour suivre un produit plus longtemps (place disque en conséquence). Si la lecture dépasse environ 90 secondes, les fichiers les plus anciens ne sont pas lus (signalé) : rechargez la page, les fichiers déjà lus sont mémorisés.

## Historique des fichiers : consulter, télécharger, comparer

Chaque import garde sur le serveur, pendant **5 jours** par défaut (**Paramètres › Imports du catalogue › Garder les fichiers d'import**, de 0 à 90 jours, commun à tous les projets) :
- le **flux reçu**, compressé ; il se télécharge en XML ;
- la **liste des produits** de l'import (SKU, nom, marque, prix, stock, statut : indexé, rejeté avec son motif, exclu par le mapping ; pour un delta : mis à jour ou supprimé).

Dans **Catalogues › Imports** :
- la colonne **Fichiers** propose **XML** (flux) et **CSV** (liste des produits) ; on les retrouve aussi en haut de la fiche d'un import ;
- **Comparer deux imports** : choisissez le premier fichier (avant) et le second (après). Les produits sont classés en **Disparus du flux**, **Rejetés ou exclus**, **Passés hors stock**, **Prix modifié**, **De retour** et **Nouveaux**, avec l'état dans chaque fichier ;
- **Exporter en CSV** (tout, ou une seule catégorie) : séparateur point-virgule, s'ouvre directement dans Excel.

La page affiche pour chaque import sa source, sa date, le nombre de produits indexés, rejetés ou exclus et ses téléchargements. Si les deux fichiers reçus sont **identiques** (même contenu, octet pour octet), elle le signale au lieu d'afficher une comparaison vide ; choisir deux fois le même import est aussi signalé.

Comparez de préférence deux **imports complets de la même source** : un delta ne contient que les produits modifiés. Les imports en échec n'apparaissent pas dans la comparaison. À 0 jour, plus rien n'est gardé et les fichiers existants sont supprimés au prochain import.

**Remettre en ligne un produit disparu** : il se réactive tout seul dès qu'il revient dans un import complet. Corrigez donc le flux (ou le produit dans le site marchand : activé, en stock, prix renseigné), puis relancez un import complet. La comparaison sert à repérer les produits concernés.

> Place disque : le flux est gardé compressé (souvent 5 à 10 fois plus petit). Pour un flux de 300 Mo importé toutes les heures, comptez de l'ordre de quelques Go sur 5 jours : ajustez la durée si besoin et vérifiez l'espace disponible avec le service informatique.

## Premier import

1. Connectez-vous à `https://search.example.com/admin` (votre `APP_URL` suivi de `/admin`) avec le jeton `ADMIN_TOKEN`.
2. **Catalogues › Flux & mapping** : remplacez l'URL d'exemple de `produits_fr` par l'URL de votre flux Magento, puis faites de même pour `blog_fr`. Si le flux est protégé par mot de passe (.htaccess), renseignez l'utilisateur et le mot de passe dans **Accès au flux**, puis cliquez sur **Tester la connexion**.
3. **Mapping** (mapping visuel) : DeepFind analyse le flux. Pour chaque champ (obligatoires en premier), choisissez à droite le champ du flux correspondant, puis enregistrez. Voir la section 5.
4. **Tester** : vérifiez que le mapping produit le bon document, sans rien indexer.
5. **Planification des imports** (dans la fiche du flux) : choisissez par exemple « Chaque nuit à 3 h 15 » pour l'import complet et « Toutes les 15 min de 6 h à 23 h » pour le delta.
6. **Import complet** pour un premier chargement immédiat, puis suivez l'avancement dans **Catalogues › Imports**.
7. **Paramètres › Clés** : créez une clé pour le domaine de votre site (ex. `example.com`), puis testez avec **Recommandations › Démo du widget**.
8. **Paramètres › Intégration** : copiez le code à ajouter sur le site ([Intégrer le widget](../demarrage/integrer-le-widget)) et réglez l'affichage ([Layers, filtres et tris](../affichage-du-widget/layers-filtres-et-tris)).

## Sécurité de l'import complet

Un import complet construit un index temporaire (`<index>_tmp`), vérifie que le catalogue n'a pas baissé de plus du seuil réglé (*Paramètres*, « Bloquer l'import si le catalogue baisse de plus de … % » (Paramètres › Imports du catalogue)), puis bascule d'un coup. Un flux vide, tronqué ou illisible lève une erreur **avant** la bascule : la recherche du site n'est jamais vidée.
