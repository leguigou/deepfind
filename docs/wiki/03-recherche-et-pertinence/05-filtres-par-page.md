# Filtres par page

**Optimisations › Filtres par page** adapte les résultats à la **page du site** où se trouve le visiteur, sans mot-clé ni période. Exemple : sur les pages dont l'adresse contient `/nautisme/`, ne proposer que la catégorie Nautisme.

> 💡 Filtrer ou réordonner ? Un **filtre par page** garde ou retire des produits. Pour seulement faire passer des produits **devant** sur certaines pages, en gardant les autres résultats à la suite, utilisez une [règle de boost](regles-de-boost) avec **Pages du site**.

Un filtre comprend :
1. **Pages concernées** : une ou plusieurs adresses (chemin sans le nom de domaine, majuscules ignorées) qui **contiennent**, **commencent par**, **finissent par** ou **sont exactement** un texte ; il suffit qu'une adresse corresponde. Une adresse complète collée (`https://www.example.com/fr/nautisme.html`) est réduite à son chemin. L'adresse est obligatoire (*commence par* `/` : toutes les pages).
2. **Action**, au choix :
   - **Filtre pré-coché** : seuls ces produits sortent au départ, avec un bandeau « Résultats limités à **Nautisme ✕** » ; un clic sur ✕ élargit à tout le catalogue (« Revenir à Nautisme » le remet). Le texte du bandeau se règle dans le filtre ;
   - **Afficher uniquement** ces produits (filtre imposé, non retirable) ;
   - **Exclure** ces produits.
   - **Quand ?** **À l'ouverture et pendant la recherche** (par défaut) ; **Uniquement à l'ouverture** : seulement les produits proposés au clic dans le champ vide, avant que le visiteur tape — dès qu'il tape, la recherche porte sur tout le catalogue ; **Uniquement pendant la recherche** : l'inverse. Un filtre ignoré à ce moment-là laisse sa place au filtre suivant de la liste qui correspond à la page.
3. **Produits concernés** : conditions comme pour les résultats personnalisés (marque, catégorie, type, SKU, attributs : *est* / *n'est pas* / *contient* / *ne contient pas* / *est vide* / *n'est pas vide* (attribut absent du flux = vide) ; disponibilité, promotion, nouveauté ; prix ou marge supérieur / inférieur à), toutes ou au moins une.
   - **contient** (plusieurs textes possibles, il suffit d'un) : toutes les valeurs du catalogue qui contiennent le texte, sans majuscules ni accents. Ex. Catégorie *contient* « alimentation » couvre « Alimentation », « Alimentation chien »… **ne contient pas** : aucune de ces valeurs. DeepFind recherche ces valeurs dans le catalogue (jusqu'à 100 par texte, les plus fréquentes en premier) et les recalcule après chaque import. Si aucune valeur ne contient le texte, *contient* n'affiche aucun produit.

**Fonctionnement**
- Un interrupteur active ou désactive chaque filtre. **Seul le premier filtre actif de la liste dont une adresse correspond s'applique** : l'ordre se change par glisser-déposer (enregistré au lâcher).
- Le filtre devient un filtre du moteur : nombre de résultats, pagination et filtres du widget (marques, catégories…) restent justes. Il s'ajoute aux autres réglages (résultats personnalisés, boosts, filtres choisis par le visiteur). Les articles de blog ne sont pas concernés.
- Avec **Afficher uniquement**, une règle de boost sur les mêmes pages n'a plus d'effet visible sur les produits retirés.
- Champ vide (clic dans la barre, rien de tapé) : les filtres « Uniquement à l'ouverture » s'appliquent toujours aux produits proposés ; les filtres « À l'ouverture et pendant la recherche » seulement si *Paramètres › Moteur de recherche › Selon la page visitée* est coché. Si le filtre ne laisse aucun produit (conditions trop strictes, ex. catégorie + prix ≥ 79 € + en stock), les produits habituels sont proposés à la place.
- **Vérifier un filtre** : **Aperçu interne**, champ « Page du site » (ex. `/fr/nautisme/kayak.html`) : le filtre appliqué est indiqué au-dessus des résultats.
- Nécessite le widget `?v=23` ou plus récent : il envoie le chemin de la page (sans paramètres) avec chaque recherche.
