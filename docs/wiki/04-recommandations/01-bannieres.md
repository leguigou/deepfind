# Bannières

Image ordinateur + image mobile + lien (téléversement ou adresse), ou contenu HTML (éditeur visuel ou code ; scripts, événements et liens `javascript:` retirés), en haut des résultats pour des termes de recherche ou **par défaut**, en continu ou sur une période. Suivi des **affichages**, **clics** et **CTR**. Les images sont stockées dans `public/uploads/banners/` (à sauvegarder, et accessible en écriture par PHP).

## Au clic dans le champ vide

Case **Au clic dans le champ vide** d'une bannière : elle s'affiche en haut de la fenêtre DeepFind dès que le visiteur clique dans la barre de recherche, **avant de taper** (au-dessus des recherches populaires et des produits proposés, s'il y en a). Dès que le visiteur tape, elle laisse la place à la bannière de sa recherche (termes, ou bannière par défaut).

- Termes facultatifs : une bannière cochée seulement « champ vide » n'apparaît jamais sur une recherche (colonne « Termes » : *Champ vide seulement*).
- Plusieurs bannières cochées : la plus récente, active et en cours de diffusion (dates).
- La fenêtre s'ouvre pour la bannière seule, même sans produit ni recherche populaire réglés (Paramètres › Moteur de recherche › Clic dans le champ vide).
- **Affichages** : une ouverture du champ vide par page au plus (ajoutés aux affichages sur les recherches) ; les **clics** sont comptés comme d'habitude.
- Nécessite le widget `?v=67` et `php bin/console install` (nouvelle colonne et nouvelle table).

## Contenu HTML : éditeur visuel

Pour une bannière ou une popin, le mode **Contenu HTML** remplace l'image par un contenu rédigé comme dans un traitement de texte (onglet **Éditeur visuel**) :
- paragraphe, **titre**, sous-titre ; gras, italique, souligné ; **couleur du texte** ; alignement à gauche, au centre, à droite ; listes à puces ou numérotées ;
- **lien** (sur le texte sélectionné, ou nouveau lien ; option « nouvel onglet » ; adresse vide = retirer le lien) ;
- **bouton** : lien mis en avant, centré, de la couleur choisie pour le texte ;
- **image** : adresse ou téléversement (mêmes formats et poids maximal que les images des bannières) ;
- « Effacer » retire la mise en forme ; annuler / rétablir.

L'onglet **Code HTML** montre et modifie le même contenu (pour les cas que l'éditeur ne couvre pas). Un texte collé depuis Word ou une page web garde sa structure (titres, listes, gras, liens) mais pas sa mise en forme d'origine. L'aperçu de l'éditeur a la largeur maximale de la popin ; le rendu final dépend aussi des styles du site. Le contenu est nettoyé à l'enregistrement, puis par le widget : seules les balises et attributs autorisés sont gardés. Nécessite le widget `?v=26` pour la mise en page des popins au contenu HTML.
