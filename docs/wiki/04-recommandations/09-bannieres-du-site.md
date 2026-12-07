# Bannières du site

**Recommandations › Bannières du site** insère une bannière (image ou contenu HTML) **dans les pages du site**, à l'emplacement choisi : haut de la page d'accueil, haut d'une catégorie, sous le titre d'une fiche produit… Le widget, déjà présent sur toutes les pages, s'en charge : rien à ajouter sur le site, à part éventuellement un bloc vide dédié.

À ne pas confondre avec les [bannières de recherche](bannieres), affichées en haut des **résultats** selon les mots recherchés.

## Créer une bannière

1. **Statut** et **Durée** : en continu ou sur une période (dates de début et de fin incluses).
2. **Pages** : toutes les pages, ou la page d'accueil et/ou des adresses (*contient*, *commence par*, *finit par*, *est exactement*), avec des **pages exclues** et le [ciblage selon la provenance](ciblage-par-provenance), comme les [popins](popins).
3. **Emplacement** : choisi **par son nom** dans la liste des emplacements créés par l'administrateur (voir ci-dessous), qui fixe le bloc de la page **et** la position. Pour un cas particulier, **Autre (avancé)** : saisir le **sélecteur CSS** du bloc (`#maincontent`, `.category-view`) et la **position** (au début, à la fin, avant, après le bloc, ou à sa place), comme les carrousels. **Appareils** : tous, ordinateur, mobile. Si le bloc n'existe pas sur la page, rien n'est affiché (le widget l'attend 10 secondes).
4. **Contenu** : image ordinateur + image mobile (facultative) + texte alternatif + lien, ou **contenu HTML** (éditeur visuel ou code ; scripts, événements et liens `javascript:` retirés). **Ouverture du lien** : *même onglet* (`_self`) ou *nouvel onglet* (`_blank`) ; en HTML, la cible s'applique aux liens qui n'en ont pas déjà une.
5. **Style** (facultatif) :
   - **Classe(s) CSS** ajoutée(s) à la bannière, séparées par des espaces (classes du thème, ex. `container mb-4`). La bannière a toujours `df-site-banner` et `df-site-banner-<n°>`.
   - **CSS personnalisé** : inséré **tel quel** sur les pages où la bannière s'affiche (balises, `@import` et expressions retirés). Visez `.df-site-banner-<n°>` pour ne toucher que cette bannière : un CSS trop large peut modifier le reste de la page.

## Emplacements nommés (Paramètres)

**Paramètres › Emplacements** : l'administrateur nomme les blocs du site une fois pour toutes, pour que le webmaster n'ait qu'à choisir un nom.

- La page liste les emplacements ; **+ Nouvel emplacement** et **Modifier** ouvrent une fenêtre (popin) avec les champs.
- Pour chaque emplacement : **nom** affiché au webmaster (ex. « Haut de la page d'accueil »), **sélecteur CSS** du bloc (ex. `#contentarea`), **position par rapport au bloc** (au début, à la fin, juste avant, juste après, à la place du contenu) et une **aide** facultative (ex. « Accueil, sous le menu »), affichée sous la liste de choix.
- **Style commun** (facultatif, dans la fenêtre, « Style commun aux bannières de cet emplacement ») : **classe(s) CSS** de votre thème et **CSS personnalisé**, ajoutés à **chaque** bannière de l'emplacement, en plus des classes et du CSS de la bannière (celui de la bannière passe après et l'emporte en cas de conflit). Chaque bannière de l'emplacement porte aussi la classe `df-slot-N` (N = n° affiché dans la liste) : visez `.df-slot-N` pour ne styler que cet emplacement. Balises, `@import` et expressions sont retirés du CSS. Des **propriétés seules**, sans sélecteur ni accolades (ex. `margin: 0 auto; max-width: 1536px;`), sont appliquées directement à chaque bannière de l'emplacement (même chose dans le CSS d'une bannière ou d'un carrousel).
- L'ordre (glisser-déposer) est celui de la liste de choix dans la fiche bannière. Commun à toutes les langues du projet.
- **Modifier** le sélecteur ou la position d'un emplacement déplace toutes les bannières qui l'utilisent (visible d'ici quelques minutes). La colonne « Bannières » indique combien l'utilisent (lien vers la liste filtrée).
- **Supprimer** : refusé tant qu'une bannière l'utilise.
- Trouver le sélecteur : sur le site, clic droit sur la zone › *Inspecter*, puis relever l'`id` ou une classe propre au bloc. Le plus fiable : faire ajouter dans le thème un bloc vide dédié, ex. `<div id="deepfind-banniere-accueil"></div>`.
- Copie ou import de configuration vers un autre projet : rubrique « Emplacements des bannières du site » ; chaque bannière est rattachée à l'emplacement du projet qui a le même bloc et la même position, sinon elle garde son sélecteur en « Autre ».

## Liste

- **Onglets par statut** avec leur nombre : *En ligne* (active et dans sa période), *Programmée* (période à venir), *Terminée* (période passée), *Désactivée*.
- **Recherche** par nom, nom de l'emplacement, sélecteur, lien, classe, texte alternatif ou n° (`#12`).
- **Dupliquer** (liste ou fiche) : copie **désactivée**, nommée « … (copie) », placée juste après l'original. Les statistiques ne sont pas copiées.
- **Ordre** (glisser-déposer, sur la liste complète sans filtre) : plusieurs bannières au même emplacement s'affichent dans cet ordre.

## Statistiques

- **Vue** : bannière au moins **à moitié visible** à l'écran, comptée une fois par page. **Clic** : clic sur un lien de la bannière (y compris clic molette). **CTR** = clics / vues.
- Sur 7, 30 ou 90 jours dans la liste ; 30 jours et graphique par jour dans la fiche. Totaux par jour, sans donnée personnelle ; robots et IP bloquées non comptés.
- **Tester** : le favori « Tester DeepFind » (Paramètres › Intégration) affiche les bannières sans compter les vues ni les clics. La page Démo de l'extranet n'en affiche pas.
- Une modification est visible sur le site d'ici **6 minutes** au plus (configuration gardée en cache).
- Nécessite le widget `?v=50` ou plus récent.

## Détails techniques

- **Données** : tables `site_banners` (réglages ; `slot_id` = emplacement nommé, sélecteur et position recopiés), `site_banner_slots` (emplacements nommés) et `site_banner_stats` (vues et clics par jour). Code : `src/Rules/SiteBanners.php`, `src/Rules/SiteBannerSlots.php`, `src/Admin/SiteBannersController.php`, `src/Admin/SiteBannerSlotsController.php`, fiche `templates/admin/site_banner_edit.php` et `public/assets/site-banners.js`.
- **Diffusion** : les bannières en ligne (50 au plus par langue) arrivent avec `/api/v1/config` ; le choix de la page se fait dans le widget.
- **Mesures** : `POST /api/v1/site-banner` avec `e=v` (vue) ou `c` (clic).
- **Rendu** : `<div class="df-site-banner df-site-banner-<n°> …">`, CSS dans `<style data-deepfind="site-banner-<n°>">`.
- Images stockées dans `public/uploads/banners/` (comme les bannières de recherche). Export, import et copie de configuration : section « Bannières du site ».
