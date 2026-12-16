# Règles de boost

![Règles de boost](docs/screenshots/15-regles-de-boost.png)

- Une règle a un nom, un statut, un **coefficient** (1 = neutre, 2 = double, 0,5 = moitié, 0 = en fin de liste), des **termes de recherche** facultatifs (exacte : la recherche est exactement ce terme ; large : elle contient tous ses mots) et des **conditions** (toutes, ou au moins une).
- **Pages du site** (facultatif) : la règle ne s'applique que si le visiteur cherche **depuis ces pages** (adresse sans le domaine : *contient*, *commence par*, *finit par*, *est exactement* ; majuscules ignorées). Ex. contient `/alimentation` : sur les pages de la catégorie Alimentation, les produits *Univers est Alimentation* passent devant, les autres résultats restent affichés ensuite. Sans adresse : toutes les pages. Testez dans *Catalogues › Aperçu interne* en renseignant « Page du site ». Pour **garder ou retirer** des produits selon la page (et non les réordonner) : [Filtres par page](filtres-par-page).
- **Conditions** :
  - champ à valeurs (marque, catégorie, type, SKU, attributs) : **est** (valeurs cochées), **n'est pas** (aucune des valeurs cochées ; attribut absent du flux compris), **contient**, **ne contient pas**, **commence par**, **finit par**, sans tenir compte des majuscules ni des accents ;
  - pour **contient**, **commence par** et **finit par**, plusieurs textes peuvent être saisis (Entrée entre chaque) : il suffit que l'un d'eux corresponde (OU). Avec **ne contient pas**, le produit ne doit contenir aucun d'eux ;
  - **est vide** / **n'est pas vide** (champs à valeurs, nom du produit, attributs) : rien à saisir. *Est vide* = aucune valeur, valeur blanche **ou attribut absent du flux** pour ce produit (balise non trouvée). Ex. *Bon d'achat n'est pas vide* = les produits qui ont un bon d'achat. Non proposé pour les champs oui / non et les nombres ;
  - **nom du produit** : contient, ne contient pas, commence par, finit par (sans majuscules ni accents). Exemple : Marque *est* ECOFLOW **et** Nom du produit *contient* « batterie » booste les batteries sans les accessoires ;
  - champ oui/non (disponibilité, en promotion, nouveauté) : valeurs à cocher ;
  - champ chiffré (prix, remise, marge, ventes) : supérieur ou égal, inférieur ou égal.
- La liste des valeurs à cocher montre les 100 premières ; tapez dans « Rechercher… » pour chercher parmi **toutes** les valeurs du catalogue.
- La pertinence des produits concernés est multipliée par le coefficient (plusieurs règles se multiplient), lors du réordonnancement des premiers résultats (*Résultats réordonnés* dans la pertinence, 100 par défaut), en tri « pertinence » uniquement. La règle **change l'ordre**, jamais la liste : un produit qui ne correspond pas à la recherche n'est pas ajouté.
- **Pour faire passer tout un groupe de produits devant** (et non seulement « un peu plus haut ») : coefficient élevé (5 à 10). Avec ×2, un produit du groupe peu pertinent peut rester derrière un autre produit très pertinent.
- **Boost rapide d'un produit** : dans l'aperçu interne, la liste « Boost » crée une règle « Produit SKU » (toutes les recherches).
- **Produits nommés par SKU** : dans la liste des règles, sous chaque condition « SKU », le produit est affiché (photo, nom, marque, prix, rupture). Un clic ouvre sa **fiche complète** (prix, stock, marge, ventes et clics 30 jours, score métier, catégories, attributs, variantes, descriptions), la même que « Détails » dans l'aperçu interne. Un SKU absent du catalogue est signalé « introuvable dans le catalogue ».

## Copier des règles vers un autre projet

Cochez une ou plusieurs règles (la case de l'en-tête coche tout), puis **Copier la sélection vers un projet…** au-dessus du tableau. Choisissez le projet de destination (ex. du projet Test vers Production) ; même langue, termes, pages, conditions et coefficient repris tels quels.
- Règle absente du projet de destination : elle y est **ajoutée désactivée**. Passez dans ce projet (sélecteur en haut à gauche) pour la vérifier puis l'activer.
- Une règle **du même nom** existe déjà : au choix, **ajouter une copie** à côté (« … (copie) », désactivée) ou **la remplacer** : elle reçoit le coefficient, les termes, les pages et les conditions copiés, et garde son statut. *Si elle est active, le classement des résultats de ce projet change immédiatement.*
- Les SKU et valeurs des conditions (marque, catégorie…) doivent exister dans le catalogue du projet de destination : vérifiez dans son aperçu interne.
