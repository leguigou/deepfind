# DeepFind

Moteur de recherche instantanée pour un site e-commerce Magento 2, dans l'esprit de Doofinder :

- **Recherche** : tolérance aux fautes de frappe, synonymes et alias, recherche par SKU (parent ou enfant) et EAN.
- **Mise en avant** : résultats personnalisés (produits affichés en premier, seuls ou exclus), règles de boost, bannières, redirections.
- **Fenêtre de recherche configurable** : quatre mises en page (sous la barre, plein écran, flottant, intégré), couleurs et logo, CSS et modèle de carte produit, filtres et tris réglables, version mobile.
- **Extranet de gestion** : flux, mapping visuel, imports, pertinence, statistiques, journal des recherches, robots et blocages, projets de test.
- **Protection anti-robots** : seuils d'appels par IP et blocage automatique.

![Tableau de bord (thème sombre)](docs/screenshots/01-tableau-de-bord.png)

| Widget « sous la barre » | Widget sur mobile | Widget « plein écran » |
|---|---|---|
| ![](docs/screenshots/02-widget-sous-la-barre.png) | ![](docs/screenshots/03-widget-mobile.png) | ![](docs/screenshots/04-widget-plein-ecran.png) |

> ⚠️ Les flux fournis dans `samples/` sont **fictifs** : produits, prix, stocks et marges sont inventés. Les noms de marques ne servent qu'à illustrer.
> Testez toute installation ou mise à jour sur un serveur de **recette** avant la production.

---

## Sommaire

1. [Comment ça marche](#1-comment-ça-marche)
2. [Logiciels à installer](#2-logiciels-à-installer)
3. [Installation pas à pas](#3-installation-pas-à-pas)
4. [Intégrer le widget sur le site](#4-intégrer-le-widget-sur-le-site)
5. [Formats des flux et mapping](#5-formats-des-flux-et-mapping)
6. [Utiliser l'extranet](#6-utiliser-lextranet)
7. [Personnaliser le widget (Intégration)](#7-personnaliser-le-widget-intégration)
8. [Pertinence et mise en avant](#8-pertinence-et-mise-en-avant)
9. [Anti-robots](#9-anti-robots)
10. [Journaux de recherche et RGPD](#10-journaux-de-recherche-et-rgpd)
11. [Commandes](#11-commandes)
12. [Tests](#12-tests)
13. [Dépannage](#13-dépannage)
14. [Limites connues](#14-limites-connues)

---

## 1. Comment ça marche

```
 Magento 2 ──flux XML produits (complet + delta)──┐
 Blog (Magefan) ──flux XML articles───────────────┤
                                                  ▼
                       bin/console import:run (planificateur / bouton extranet)
                                                  │  lecture en flux, regroupement parents/enfants,
                                                  │  calcul prix « dès », stock, promo, score métier
                                                  ▼
                                          Meilisearch (127.0.0.1:7700, jamais exposé)
                                                  ▲
 Navigateur ─ widget JS (clé publique) ─► /api/v1/search (PHP) ─┘   + MySQL : configuration, règles, journaux
                                           • contrôle clé + domaine
                                           • anti-robots (APCu/Redis)
                                           • règles (résultats personnalisés, boosts, redirections)
                                           • ne renvoie QUE les champs d'affichage (jamais la marge)
```

- **Meilisearch** fait la recherche elle-même (index en mémoire, réponses en quelques millisecondes).
- **PHP / Apache / MySQL** servent l'API, l'extranet, les imports et les journaux.
- **Aucune dépendance Composer** : le code n'utilise que PHP et ses extensions standard.
- Un **import complet** construit un index temporaire, vérifie qu'il n'a pas perdu trop de produits, puis bascule instantanément. Les visiteurs ne voient aucune coupure, et un flux vide ou cassé ne vide jamais la recherche.

## 2. Logiciels à installer

Sur la machine virtuelle. Commandes pour Debian/Ubuntu ; adaptez-les à votre distribution.

| Logiciel | Pourquoi | Obligatoire |
|---|---|---|
| PHP **8.2 minimum** (8.5 visé) en **PHP-FPM** | Application | ✅ |
| Extensions PHP : `pdo_mysql`, `curl`, `xml` (xmlreader, dom, simplexml), `mbstring`, `zlib` | Application | ✅ |
| Extension PHP **`apcu`** | Compteurs anti-robots et cache, en mémoire | Fortement conseillé (sinon Redis ou repli MySQL) |
| OPcache activé | Performances PHP | Fortement conseillé |
| MySQL 8 ou MariaDB 10.6+ | Configuration, règles, journaux | ✅ |
| Apache 2.4 : `proxy_fcgi`, `headers`, `deflate`, `http2`, `ssl` | Serveur web | ✅ |
| **Meilisearch** 1.x (**1.10 minimum**) | Moteur de recherche | ✅ **à installer** |
| Supervisor | Traiter les imports lancés depuis l'extranet | Conseillé (sinon une ligne cron) |
| Redis + `php-redis` | Uniquement si plusieurs serveurs web | Facultatif |

**Mémoire vive pour environ 70 000 produits :** comptez 8 Go sur la machine, dont 4 Go pour Meilisearch. Prévoyez 40 Go de disque SSD.

> PHP 8.5 : sur Debian/Ubuntu, les paquets viennent en général du dépôt d'Ondřej Surý (`packages.sury.org` / PPA `ondrej/php`).
> Vérifiez la disponibilité de `php8.5-apcu` au moment de l'installation. S'il n'existe pas encore, mettez `RATE_STORE=redis` (avec `php8.5-redis`) ou `RATE_STORE=mysql` dans `.env`.
> Le code est testé sous **PHP 8.3** (voir [Tests](#12-tests)). Il n'utilise aucune fonction dépréciée en 8.5 à notre connaissance. Lancez `php bin/console check`, puis la suite de tests, sur votre serveur.

## 3. Installation pas à pas

Toutes les commandes sont à lancer en root (ou avec `sudo`), **sur le serveur de recette d'abord**.

### 3.1 PHP et extensions

```bash
apt install php8.5-fpm php8.5-cli php8.5-mysql php8.5-curl php8.5-xml php8.5-mbstring php8.5-apcu supervisor
```

Dans `/etc/php/8.5/fpm/conf.d/` (fichier `99-deepfind.ini`), ajoutez :

```ini
opcache.enable=1
opcache.memory_consumption=128
opcache.validate_timestamps=1
apc.enabled=1
apc.shm_size=64M
memory_limit=512M
```

### 3.2 Meilisearch

1. Téléchargez le binaire Linux de la **dernière version stable 1.x** depuis <https://github.com/meilisearch/meilisearch/releases>. Notez le numéro de version pour pouvoir le reproduire.
2. Installez-le :

```bash
install -m 755 meilisearch-linux-amd64 /usr/local/bin/meilisearch
```

```bash
useradd --system --home /var/lib/meilisearch --shell /usr/sbin/nologin meilisearch
```

```bash
mkdir -p /var/lib/meilisearch && chown meilisearch: /var/lib/meilisearch
```

3. Créez `/etc/meilisearch.env` avec `MEILI_MASTER_KEY=…`. Utilisez une valeur longue et aléatoire (`openssl rand -hex 32`), puis :

```bash
chmod 600 /etc/meilisearch.env && chown meilisearch: /etc/meilisearch.env
```

4. Copiez `deploy/meilisearch.service` dans `/etc/systemd/system/`, puis :

```bash
systemctl daemon-reload && systemctl enable --now meilisearch
```

5. Vérifiez : `curl http://127.0.0.1:7700/health` doit répondre `{"status":"available"}`.

> Meilisearch n'écoute que sur `127.0.0.1` : il n'est **jamais** accessible depuis Internet. Ne le changez pas.

### 3.3 Base de données

```sql
CREATE DATABASE deepfind CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'deepfind'@'localhost' IDENTIFIED BY 'MOT_DE_PASSE_FORT';
GRANT ALL ON deepfind.* TO 'deepfind'@'localhost';
```

### 3.4 Application

```bash
git clone <URL_DU_DEPOT> /var/www/deepfind
```

```bash
cd /var/www/deepfind && cp .env.example .env && chmod 640 .env
```

```bash
php bin/console admin:token
```

Copiez les valeurs `ADMIN_TOKEN` et `APP_SECRET` affichées dans `.env`, puis complétez `DB_*`, `MEILI_MASTER_KEY` (la même qu'à l'étape 3.2) et `APP_URL` (adresse publique de DeepFind, par exemple `https://search.example.com`).

```bash
chown -R www-data: var && chgrp www-data .env
```

```bash
php bin/console check
```

```bash
php bin/console install
```

`install` crée ou met à jour les tables. Vous pouvez la relancer sans risque après chaque mise à jour du code : elle ajoute ce qui manque sans rien effacer.

### 3.5 Apache

Copiez `deploy/apache-vhost.conf` dans `/etc/apache2/sites-available/deepfind.conf`, puis adaptez le nom de domaine et les certificats. Ensuite :

```bash
a2enmod proxy_fcgi setenvif headers deflate http2 ssl && a2enconf php8.5-fpm
```

```bash
a2ensite deepfind && apachectl configtest && systemctl reload apache2
```

Conseillé : limitez `/admin` aux adresses IP de vos bureaux ou de votre VPN (bloc commenté dans le fichier).

### 3.6 Worker et tâches planifiées

```bash
cp deploy/supervisor-worker.conf /etc/supervisor/conf.d/deepfind-worker.conf && supervisorctl reread && supervisorctl update
```

Ajoutez ensuite les lignes de `deploy/crontab` dans la crontab de `www-data` (`crontab -u www-data -e`). Une seule ligne suffit pour les imports : le **planificateur** `schedule:run`, lancé chaque minute. Les horaires de chaque flux se règlent ensuite dans l'extranet (voir 3.7). Sans Supervisor, utilisez la variante `schedule:run --work`, indiquée dans le fichier.

### 3.7 Premier import

1. Connectez-vous à `https://search.example.com/admin` (votre `APP_URL` suivi de `/admin`) avec le jeton `ADMIN_TOKEN`.
2. **Catalogues › Flux & mapping** : remplacez l'URL d'exemple de `produits_fr` par l'URL de votre flux Magento, puis faites de même pour `blog_fr`. Si le flux est protégé par mot de passe (.htaccess), renseignez l'utilisateur et le mot de passe dans **Accès au flux**, puis cliquez sur **Tester la connexion**.
3. **Mapping** (mapping visuel) : DeepFind analyse le flux. Pour chaque champ (obligatoires en premier), choisissez à droite le champ du flux correspondant, puis enregistrez. Voir la section 5.
4. **Tester** : vérifiez que le mapping produit le bon document, sans rien indexer.
5. **Planification des imports** (dans la fiche du flux) : choisissez par exemple « Chaque nuit à 3 h 15 » pour l'import complet et « Toutes les 15 min de 6 h à 23 h » pour le delta.
6. **Import complet** pour un premier chargement immédiat, puis suivez l'avancement dans **Catalogues › Imports**.
7. **Paramètres › Clés** : créez une clé pour le domaine de votre site (ex. `example.com`), puis testez avec **Recommandations › Démo du widget**.
8. **Paramètres › Intégration** : copiez le code à ajouter sur le site (section 4) et réglez l'affichage (section 7).

## 4. Intégrer le widget sur le site

Le code exact (avec votre clé et le bon numéro de version) est donné dans **Paramètres › Intégration › Layers › Code à ajouter sur le site**. Sur Magento, ajoutez-le avant `</body>`, par exemple dans *Contenu › Design › Configuration › HTML Head › Scripts et feuilles de style* ou dans un bloc du thème :

```html
<script src="https://search.example.com/widget/deepfind.js?v=50" defer
  data-key="pk_VOTRE_CLE_PUBLIQUE"
  data-lang="fr"
  data-input="#search"
  data-results-url="https://www.example.com/fr/catalogsearch/result/?q="></script>
```

**Fonctionnement**
- **Activation** : au chargement, le widget demande à l'API (`/api/v1/config`) si le projet de la clé est actif, et récupère l'affichage choisi dans l'extranet (layer actif, filtres, tris). Il ne prend la main que si le projet est actif. **Projet désactivé** ou **API injoignable** : rien n'est modifié, la recherche d'origine du site fonctionne normalement. La réponse est gardée 1 min par le navigateur et 5 min dans la session du visiteur : un changement dans l'extranet arrive sur le site en 5 minutes au plus.
- **Affichage** : selon le layer actif (section 7) : sous la barre de recherche (par défaut), plein écran, flottant ou intégré dans un bloc de la page.
- **Touche Entrée** (Paramètres › Moteur de recherche), au choix : **ouvrir la page de résultats du site** (par défaut), **rester dans la fenêtre DeepFind**, ou **lancer un autre layer** (ex. un layer « Intégré » à la place du contenu de la page) **sur la page en cours** ou **sur la page de résultats du site** (son adresse s'ouvre avec `#df-search=…` et DeepFind y lance le layer). Le bouton loupe du site ouvre toujours la page de résultats. `data-enter="off"` / `"on"` force la fenêtre DeepFind / la page de résultats sur une page (widget `?v=45` ou plus récent pour « autre layer »).
- **Autocomplétion d'origine du site** (panneau Magento « Suggestions de recherche », Amasty, Mirasvit, Smile ElasticSuite…) : bloquée par défaut, pour que deux fenêtres ne s'ouvrent pas en même temps. Le réglage « Bloquer l'autocomplétion d'origine » (Paramètres › Moteur de recherche) la réactive. Sur le script, `data-native="keep"` (laisser) ou `data-native="block"` (bloquer) est prioritaire sur ce réglage. Si un autre panneau apparaît encore, ajoutez son sélecteur : `data-hide=".mon-panneau"`.
- **Fonctions** : attente de 180 ms après la frappe, annulation des requêtes dépassées, cache local, chargement au défilement, filtres (marques, catégories, attributs, prix avec curseur, en stock, en promotion), blocs de filtres repliables, tris, articles de blog, redirections, bannières, touche Échap, version mobile avec bouton « Filtres ».
- **Clics** : chaque ouverture d'un produit, d'un article ou d'une bannière depuis la fenêtre (clic, Ctrl/Cmd + clic, clic molette) est mesurée (`sendBeacon`), sans cookie, avec un identifiant aléatoire créé à chaque chargement de page. Les clics des 30 derniers jours entrent dans le score métier.
- **Mesure d'audience** : sur les pages choisies dans **Analyse › Audience**, le widget envoie un signal « page vue » anonyme (`/api/v1/visit`), sans cookie ni donnée personnelle (section 6, « Audience »).
- **Multilingue** : `data-lang="en"` et une clé autorisée pour `en`. Chaque langue a son propre index et sa propre source de flux.

**Attributs du script**

| Attribut | Rôle |
|---|---|
| `data-key` | Clé publique (obligatoire) |
| `data-lang` | Langue des résultats (`fr` par défaut) |
| `data-input` | Sélecteur CSS du ou des champs de recherche du site (si le layer actif n'en indique pas) |
| `data-results-url` | Page de résultats du site (la recherche est ajoutée à la fin) : bouton « Tout voir » et touche Entrée. Prioritaire sur l'adresse réglée dans Paramètres › Moteur de recherche ; vide et rien dans Paramètres = « Tout voir » masqué |
| `data-gap` | Layer « Sous la barre » : écart en pixels entre la barre de recherche et la fenêtre (12 par défaut) |
| `data-position="anchor"` + `data-anchor` | Layer « Sous la barre » : ouvrir plutôt la fenêtre sous un élément du site (ex. `header.page-header`) |
| `data-enter` | `off` / `on` : comportement de la touche Entrée (sinon : réglage de l'extranet) |
| `data-native` | `keep` / `block` : autocomplétion d'origine du site (sinon : réglage de l'extranet) |
| `data-hide` | Sélecteurs CSS supplémentaires de panneaux d'origine à masquer |
| `data-currency`, `data-locale` | Format des prix (`EUR`, `fr-FR` par défaut) |
| `data-min-chars`, `data-page-size` | Caractères avant recherche, produits chargés à la fois (sinon : réglages du layer) |

> Après une mise à jour du widget, changez le numéro `?v=` (ex. `?v=49` en `?v=50`) pour forcer le rechargement par les navigateurs. Le numéro à jour est toujours celui du code donné dans **Intégration**.

## 5. Formats des flux et mapping

Deux options pour les flux :

- **Le format DeepFind (recommandé)** : le mapping par défaut fonctionne sans modification. Exemples complets : `samples/products_fr.xml`, `samples/products_fr_delta.xml`, `samples/blog_fr.xml`.
- **Votre propre format** : vous adaptez le mapping de la source (mapping visuel ou JSON). Exemple : `samples/mapping_flat_example.json` pour `samples/products_fr_flat.xml`.

**Règles communes :**
- Encodage UTF-8.
- Textes entre `<![CDATA[ ]]>`.
- Prix avec un point ou une virgule (les deux sont acceptés).
- Dates au format ISO 8601.
- Fichier `.xml` ou `.xml.gz`.
- Flux lu au fil de l'eau : taille illimitée.

### Produits : champs internes

| Champ | Type | Obligatoire | Usage |
|---|---|---|---|
| `id` | texte | conseillé | identifiant (entity_id) |
| `sku` | texte | ✅ | recherche exacte prioritaire |
| `type` | simple/configurable… | | info |
| `parent_id` | texte | flux à plat | rattachement d'un enfant à son parent |
| `enabled` | 0/1 | | 0 = produit non vendable (voir « Produits désactivés ») |
| `name` | texte | ✅ | recherche (poids fort), affichage |
| `brand` | texte | conseillé | filtre « Marques » |
| `url`, `image`, `image_hover` | URL http(s) | url ✅ | affichage (utilisez l'image *cache* redimensionnée de Magento) |
| `short_description`, `description` | texte/HTML | | recherche (poids faible), le HTML est retiré |
| `ean` | texte | | recherche exacte |
| `child_skus` | liste | | SKU des enfants listés dans le parent (`SU-1,SU-2`, séparés par virgule, point-virgule ou `\|`) : chercher l'un d'eux affiche le parent (voir ci-dessous) |
| `price` | décimal | ✅ (ou final_price) | prix barré si promo |
| `final_price` | décimal | conseillé | prix affiché (exportez le **prix final** Magento, règles de prix catalogue incluses) |
| `in_stock`, `salable_qty` | oui/non, entier | conseillé | exportez la **quantité vendable MSI**. Pour `in_stock`, sont reconnus comme « en stock » : 1, un nombre > 0, oui/yes/true, « En stock », `in_stock`, `available`, `preorder`, `backorder` (Google Shopping) et `https://schema.org/InStock`. Tout le reste = rupture |
| `margin_rate` | 0 à 1 | | **classement uniquement, jamais envoyé au site** |
| `sales_30d` | entier | | popularité |
| `created_at` | date | | badge « Nouveau » et classement |
| `rating`, `reviews_count` | | | affichage |
| `search_keywords` | texte | | mots-clés en plus |
| `manual_boost` | -10 à +10 | | boost éditorial permanent |

**Blocs particuliers :**
- `categories` : une ou plusieurs catégories, avec leur chemin « A > B > C ».
- `attributes` : attributs génériques (code, libellé, `filterable="1"`). Les attributs filtrables peuvent devenir des filtres du widget (section 7).
- `variants` : les enfants, avec les champs `id, sku, ean, url, image, price, final_price, in_stock, salable_qty`, plus leurs propres attributs (taille…).

### Parents et enfants Magento

- **`"variant_mode": "nested"`** (recommandé) : les enfants sont dans `<variants>` sous le parent.
- **`"variant_mode": "flat"`** : chaque produit est sur sa propre ligne et les enfants ont un `parent_id`. Le regroupement se fait pendant l'import, dans une table de travail MySQL. L'ordre des lignes n'a pas d'importance. Mettez `"parent_match": "sku"` si `parent_id` contient le SKU du parent.

- **Liste des enfants dans le parent** (flux de type Google Shopping, ex. `<skus_enfants>SU-1,SU-2</skus_enfants>`, sans ligne propre pour chaque enfant) : mappez ce champ sur **SKU des enfants** (proposé automatiquement). Chercher un de ces SKU affiche le parent ; son prix est présenté « dès » (le flux ne donne ni prix ni stock par enfant). Restez en mode imbriqué.

**Résultat dans tous les cas :**
- Un seul document par parent.
- Prix « dès » = celui de l'enfant en stock le moins cher.
- Le parent est « en stock » si au moins un enfant l'est.
- Les SKU et EAN des enfants sont recherchables : chercher le SKU d'un enfant affiche le parent avec la variante.
- Les attributs des enfants (taille…) deviennent des filtres du parent.

### Flux delta (stock, prix, suppressions)

Même structure que le flux complet, avec seulement le `sku` et les champs modifiés, plus un bloc `<deleted><sku>…</sku></deleted>`.

- Un SKU d'enfant met à jour l'enfant et recalcule le parent.
- Un SKU inconnu est signalé dans le rapport d'import et sera créé au prochain import complet.
- Les catégories et attributs ne changent qu'à l'import complet.

### Blog (Magefan)

Champs : `id`, `title`, `url`, `published_at` (obligatoires), plus `image`, `excerpt`, `content`, `author`, `updated_at`, `categories/category`, `tags/tag`, `related_products/sku`, `enabled`. Seul l'import complet est disponible (le volume est faible).

### Mapping visuel (recommandé)

![Mapping visuel](docs/screenshots/13-mapping-visuel.png)

**Catalogues › Flux & mapping › Mapping** : DeepFind télécharge le flux (ou réutilise le téléchargement de moins d'une heure), détaille ses 300 premiers éléments (exemples de valeurs, groupes répétés) puis parcourt **tout le fichier** pour lister **toutes les balises**, même celles qui n'apparaissent que plus loin, ou qui sont absentes quand elles sont vides. Le taux de présence est calculé sur tout le flux ; une balise toujours vide est signalée « (toujours vide) » et n'est jamais pré-sélectionnée. Parcours limité à 60 secondes (environ 1,5 s pour 40 Mo), résultat gardé en cache tant que le fichier ne change pas.

**Ce qui est détecté :**
- L'élément qui représente un produit (`<product>`, `<item>`…), modifiable.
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

Le résultat est enregistré dans le mapping JSON de la source, qui reste modifiable en **mode avancé**.

### Syntaxe du mapping (JSON, mode avancé)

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
- **Exclusion** : `"exclude": {"match_all": true, "conditions": [{"field": "attr.exclu_produit", "values": ["UNIQUEMENT_MAGASIN"]}]}` : les produits qui remplissent les conditions (mêmes conditions que les règles de boost, testées sur le produit construit) ne sont pas importés ; retirés de l'index, ils ne comptent ni dans les « désactivés auto » ni dans le seuil de sécurité. Réglable dans le mapping visuel (*Exclure des produits de l'import*).

> 🔒 Le flux produits contient la marge : protégez son URL côté Magento (mot de passe .htaccess / .htpasswd, jeton, filtrage IP, HTTPS).

**Accès au flux** (fiche de la source, Catalogues › Flux & mapping) :
- **Utilisateur et mot de passe** d'un flux protégé par le serveur web (.htaccess / .htpasswd, authentification Basic ou Digest). Le mot de passe est **chiffré** dans la base (clé dérivée de `APP_SECRET`), n'est jamais réaffiché (laisser le champ vide le conserve, une case permet de le supprimer) et n'est envoyé qu'au serveur du flux, jamais à un autre site en cas de redirection. Si `APP_SECRET` change, ressaisissez-le.
- **En-têtes HTTP supplémentaires** (jeton…), un par ligne.
- **Tester la connexion** : vérifie le flux complet et le flux delta avec les valeurs saisies, sans enregistrer ni télécharger tout le fichier (premiers Ko seulement). Résultat : code HTTP (200 = fichier trouvé ; 401 = protégé, ou identifiants refusés ; 403 = accès refusé ; 404 = adresse introuvable ; serveur injoignable), protection détectée ou non, taille, date de modification, redirection, et nature du contenu (XML, fichier .gz, ou page HTML par erreur). Fonctionne aussi pour un flux sans protection et pour un chemin local.
- Le téléchargement JSON de la configuration (Projets) ne contient ni mot de passe, ni en-têtes d'accès, ni nom d'utilisateur, et les secrets écrits dans l'adresse des flux sont masqués (`***`) ; la copie entre projets les reprend avec les adresses des flux.

## 6. Utiliser l'extranet

L'extranet s'utilise depuis `/admin`, avec le jeton `ADMIN_TOKEN`. La connexion est mémorisée **10 jours** par défaut, à compter de la connexion, et se ferme après **2 heures d'inactivité** (rouverte seule tant que la connexion est mémorisée) : ces deux durées se règlent dans **Sécurité › Accès à l'extranet**. Le bouton « Se déconnecter » révoque le cookie de ce navigateur ; « Déconnecter tous les navigateurs » (même page) ferme toutes les connexions sauf la vôtre. Il n'y a pas de comptes utilisateurs. Le menu de gauche se replie, et le bouton en bas du menu bascule entre les thèmes sombre et clair ; ces deux choix sont mémorisés.

![Statistiques, thème clair et menu replié](docs/screenshots/20-statistiques-clair.png)

### Menu

| Rubrique | Page | À quoi ça sert |
|---|---|---|
| | Tableau de bord | État du moteur, recherches et taux sans résultat sur 24 h, nombre de produits (et de produits désactivés auto), résumé sécurité (blocages, alertes, contrôle du widget, connexions refusées), derniers imports, alertes de configuration |
| **Analyse** | Temps réel & charge | Supervision en direct : visiteurs actifs, recherches par minute, temps de réponse (moyenne, 95e percentile), pages vues, erreurs, charge du processeur et mémoire ; courbes et carte heure par heure sur 5 jours (section 6, « Temps réel & charge ») |
| | Audience | Statistiques quotidiennes **anonymes** : visiteurs, part qui cherche, recherches par visiteur, clics, mobile / tablette / ordinateur, évolution jour par jour, **parcours d'achat** (conversion des visiteurs qui cherchent, chiffre d'affaires, paniers sans commande, départs après « aucun résultat », recherches qui rapportent, produits cliqués jamais mis au panier), export CSV (voir « Audience » ci-dessous) |
| | Parcours | Chronologie datée de la journée des visiteurs qui ont cherché ou cliqué sur un carrousel (pages, recherches, clics, panier, commande), sans cookie, conservée 24 h ; désactivée par défaut (voir « Parcours » ci-dessous) |
| | Statistiques | Top requêtes, **recherches sans résultat exact** (aucun résultat ou seulement des approchants) avec ajout direct d'un **synonyme**, d'une redirection ou d'un résultat personnalisé, **produits les plus cliqués** (clics, requêtes d'origine, position moyenne), requêtes avec résultats mais sans clic, export CSV |
| | Journal des recherches | Détail filtrable et exportable |
| **Catalogues** | Flux & mapping | Sources (URL complet/delta, authentification), **mapping visuel**, mapping JSON avancé, **test du mapping sans indexer**, **planification des imports**, imports manuels |
| | Imports | Historique (durée, **écart avec l'import précédent**), rapports (motifs de rejet, exemples de SKU rejetés), suivi en direct |
| | Produits désactivés | Produits retirés des recherches avec le bouton « Désactiver » de l'aperçu interne, avec filtre, « Activer » et « Tout réactiver » |
| | Articles de blog | Articles importés depuis le flux du blog : image, titre, catégories, date, lien ; recherche comme sur le site, filtre par catégorie |
| | Aperçu interne | Résultats avec **marge, score métier, ventes, règles appliquées**, boost rapide, épinglage, désactivation |
| **Optimisations** | Pertinence de la recherche | Correspondance des mots, importance des champs, bonus « mot au début du nom » (section 8) |
| | Score métier | Poids des critères, importance face à la pertinence, ruptures en fin de liste, recalcul des scores (section 8) |
| | Règles de boost | Coefficients appliqués aux produits qui remplissent des conditions (section 8) |
| | Résultats personnalisés | Produits affichés en premier, seuls ou exclus pour certaines recherches (section 8) |
| | Filtres par page | Résultats selon la **page du site** (adresse), sans mot-clé : uniquement certains produits, filtre pré-coché retirable, ou exclusion (section 8) |
| | Synonymes & alias | Une ligne = des mots qui donnent les mêmes résultats, séparés par des virgules (ex. `ecoflow, ecoflau, ecauflo`) ; option « sens unique » (le 1er mot mène aux suivants) ; recherche et modification dans le tableau ; import CSV (`samples/synonymes.csv`). Les produits qui contiennent le mot tapé sortent en premier, ceux trouvés grâce au synonyme ensuite ; l'Aperçu interne indique les synonymes appliqués et s'ils sont actifs dans le moteur ; chaque mot est aussi envoyé sans accent |
| | Redirections | Envoyer certaines recherches vers une page (section 8) |
| **Recommandations** | Bannières de recherche | Image ou code HTML en haut des résultats (section 8) |
| | Bannières du site | Image ou code HTML insérés dans un bloc des pages du site choisies, sur une période, avec classe(s) et CSS, lien même onglet ou nouvel onglet, duplication, recherche, vues, clics et CTR (widget `?v=50`) |
| | Popins | Fenêtre affichée sur les pages du site choisies (accueil, adresses), selon la provenance du visiteur, avec période, délai, fréquence et statistiques (section 8) |
| | Carrousels | Bandeaux de produits qui défilent, insérés dans un bloc des pages choisies : produits manuels, automatiques, similaires, personnalisés, tendances, achetés ensemble, aussi regardés, page panier (livraison offerte), ciblage selon la provenance, apprentissage par les clics (section 8) |
| | Libellés produits | Étiquettes (« Promo », « Exclu web »…) sur l'image des produits selon des conditions (comme les boosts) : style CSS avec aperçu en direct, 9 emplacements, priorité par glisser-déposer, nombre maximum par emplacement |
| | Envoi de notifications | Messages envoyés aux abonnés aux notifications (téléphone, ordinateur) : rédaction (image importée ou par adresse), destinataires, programmation, affichages et clics, voir un message envoyé, dupliquer (voir « Notifications » ci-dessous) |
| | Campagnes | Produits à pousser sur une période : clics, affichages, paniers, commandes, chiffre d'affaires par produit et par emplacement, comparés à la période précédente |
| | Démo du widget | Le widget sur une page de démonstration, avec le **layer de votre choix** |
| **Sécurité** | Robots & limites | Limites par IP et robots refusés (réglages), ce que voit un visiteur bloqué (message modifiable ou widget retiré), IP les plus actives, requêtes répétées, alertes (section 9) |
| | IP & plages bloquées | Blocage d'une IP ou d'une **plage** (`203.0.113.0/24`), durée, motif, requêtes refusées du jour, déblocage (section 9) |
| | Contrôle du widget | Vérifie que les appels viennent du widget (jeton signé) : désactivé, observation (comptage, par défaut) ou blocage (section 9) |
| | Accès à l'extranet | IP ou plages autorisées à ouvrir l'extranet (vide = toutes), avec garde-fou (section 9) |
| | Journal de sécurité | Alertes par motif (robots, connexions à l'extranet refusées) et blocages d'IP de la période |
| **Paramètres** | Projets | Production, Test… (voir plus bas) |
| | Clés | Clés publiques et domaines autorisés |
| | Intégration | Layers, filtres, options de tri, code du site, favori de test (section 7) |
| | Notifications | Invitation à recevoir les notifications : forme (bandeau, popin, cloche, bloc), appareils, exclusion des iPhone, contenu, style, installation du sw.js |
| | Variables | Variables système (lecture seule), textes du widget modifiables par langue, variables personnalisées `{{code}}` (section 6, « Variables ») |
| | Cache | État et purge des caches |
| | Données enregistrées | Volume enregistré et place en base par type (recherches, clics, parcours, statistiques…), conservation automatique, purge par ancienneté ou totale, compactage |
| | Paramètres | Recherche, widget sur le site (dont le seuil de livraison offerte), journaux, sécurité des imports |
| **Aide** | | Documentation complète (wiki), s'ouvre dans un nouvel onglet : rubriques à gauche ; à droite, toutes les pages de la rubrique à la suite, la page lue étant surlignée à gauche pendant le défilement ; recherche. Adresse `/admin/wiki` (raccourci `/wiki`), connexion à l'extranet requise. Contenu : fichiers Markdown de `docs/wiki/` (voir « Contribuer à l'aide » sur sa page d'accueil) |

### Aperçu interne

![Aperçu interne](docs/screenshots/05-apercu-interne.png)

Réservé à l'équipe : la marge, le score métier et les règles appliquées n'y sont visibles que dans l'extranet, **jamais envoyés au site public**.
- Tri par rentabilité, filtre « marge minimum », filtres du catalogue cliquables.
- Sur chaque produit : **boost rapide** (crée une règle de boost « Produit SKU »), **épingler** à une position pour la recherche en cours, **désactiver** (retire le produit de toutes les recherches), **détails** (fiche du produit et champs où les mots ont été trouvés).
- L'interrupteur **« Désactivés »** affiche aussi les produits désactivés qui correspondraient à la recherche, avec leur type :
  - **« désactivé manu »** : désactivé avec le bouton « Désactiver ». Seul « Activer » le fait revenir, même s'il est dans le flux.
  - **« désactivé auto »** : absent du dernier flux complet (voir ci-dessous). Il revient de lui-même quand il réapparaît dans le flux.

### Produits absents du flux : désactivation automatique

À chaque **import complet**, DeepFind compare le flux avec l'index en ligne, par SKU :
- un produit **absent du flux** (ou rejeté, par exemple `enabled = 0` ou prix nul) devient **non vendable** : il est gardé **90 jours** dans l'index, sans jamais être proposé aux visiteurs, puis retiré ;
- s'il **revient dans le flux complet**, il est **réactivé automatiquement** ;
- une **désactivation manuelle** reste indépendante du flux.

Le contrôle de sécurité de l'import (« Bloquer l'import si le catalogue baisse de plus de … % » (Paramètres › Imports du catalogue), 20 % par défaut) porte sur les produits vendables. Le tableau de bord compte les produits désactivés auto à part.

> Après une mise à jour qui apporte cette fonction, lancez un **import complet** : le filtre « vendable » ne s'active qu'une fois l'index reconstruit.

### Imports

![Historique des imports](docs/screenshots/14-imports.png)

**Depuis l'extranet :** **Catalogues › Flux & mapping** › bouton **« Import complet »** (ou **« Delta »**) sur la ligne du flux.
- L'import est mis en file d'attente puis traité **en arrière-plan** par le worker (Supervisor), ou par la tâche cron `schedule:run --work` sans Supervisor. Vous arrivez directement sur sa **page de suivi**, qui se met à jour toute seule toutes les 2 secondes. Vous pouvez la quitter : l'import continue.
- **Étapes affichées** : téléchargement (Mo reçus / Mo total), comptage des éléments du flux, lecture, regroupement parents/enfants (flux à plat), indexation dans Meilisearch, bascule. Avec le pourcentage global, le temps écoulé et le **temps restant estimé**.
- **Historique** : début, fin, **durée**, éléments lus, indexés, rejetés, et **écart** avec l'import complet précédent : en vert les produits nouveaux ou revenus dans le flux, en rouge les produits désactivés auto (détail au survol).
- **Résultats immédiats** : dès la bascule, la recherche renvoie les nouveaux résultats. Tous les caches sont invalidés automatiquement.

**En ligne de commande** (affiche la progression par tranche de 10 %) :

```bash
php bin/console import:run --source=produits_fr
```

**Flux volumineux :** le fichier est téléchargé sur disque, puis lu au fil de l'eau. La mémoire reste constante quelle que soit sa taille.
- Mesure en test (environ 15 000 produits avec variantes) : **20 Mo de mémoire** pour un flux de **40 Mo**, comptage préalable en moins d'une seconde.
- La durée totale dépend surtout de l'indexation par Meilisearch, à mesurer sur votre serveur. L'import complet relit aussi l'index en ligne pour calculer l'écart.

### Planification des imports

Dans la fiche de chaque flux (**Flux & mapping › nom du flux**), section « Planification des imports » :
- choisissez un préréglage (« Chaque nuit à 3 h 15 », « Toutes les 15 min de 6 h à 23 h »…) ou saisissez une expression cron standard (`minute heure jour mois jour-semaine`, ex. `30 2 * * 1-6`) ;
- les **3 prochaines exécutions** s'affichent après l'enregistrement, et la liste des flux montre la prochaine ;
- les horaires sont ceux du serveur (`APP_TIMEZONE`, Europe/Paris par défaut) ;
- un import n'est lancé que si la source est **active** et si l'import précédent de cette source est terminé (sinon le créneau est sauté) ;
- l'import delta planifié n'a lieu que si une URL de flux delta est renseignée ;
- le tableau de bord signale un planificateur arrêté (aucun passage depuis 5 minutes alors que des imports sont planifiés).

### Projets : Production et Test

![Projets](docs/screenshots/17-projets.png)

Le **sélecteur en haut du menu** choisit le projet actif. Un badge en haut à droite de chaque page rappelle sur quel projet vous travaillez : vert pour le premier projet, orange pour les autres.

**Dans la liste des projets** : le crayon renomme un projet ; l'interrupteur **« Widget sur le site »** active ou désactive le widget des sites qui utilisent les clés du projet (après confirmation). Désactivé, le widget ne prend plus la main et la recherche d'origine du site reprend.

**Ce que chaque projet a en propre** :
- les flux, le mapping, la planification et les imports ;
- les **index de recherche** : `deepfind_products_fr` pour le premier projet, `deepfind_test_products_fr` pour un projet de code `test` ;
- les synonymes, règles, redirections, boosts, résultats personnalisés et bannières ;
- la pertinence, les paramètres, les layers, filtres et tris ;
- les clés publiques et la démo du widget ;
- les statistiques, journaux, clics et le cache.

**Commun à tous les projets** : la protection anti-robots (seuils, IP bloquées), la durée de conservation des journaux et le jeton d'accès.

**Mettre en place un projet de test** :
1. Dans **Projets › Nouveau projet**, saisissez par exemple « Test », code `test`, avec comme point de départ « Copie de la configuration de Production ».
2. Ouvrez **Flux & mapping** dans ce projet, puis lancez un **import complet**. Ses flux sont créés inactifs, donc sans import planifié tant que vous ne les activez pas.
3. Réglez la pertinence, les synonymes, etc. dans Test. Vérifiez le résultat avec l'**aperçu interne** ou la **démo du widget**, qui utilise la clé du projet Test.

**Copier une configuration validée vers Production** : **Projets › Copier sa configuration…**
1. Choisissez le projet source et le projet cible, puis les éléments à copier : pertinence, paramètres de recherche, synonymes, produits désactivés, résultats personnalisés, filtres par page, bannières, popins, carrousels, campagnes, libellés produits, redirections, règles de boost, mapping et planification des flux. Les URL des flux ne sont copiées que si vous l'activez.
2. **« Voir ce qui va changer »** affiche le résumé des différences.
3. **« Confirmer »** applique la copie. Une **sauvegarde de la cible** est faite juste avant, et les réglages sont envoyés aux index de la cible tout de suite.
4. Lancez ensuite un recalcul des scores ou un import si des poids, boosts ou mappings ont changé.

**Ce qui n'est jamais copié** : statistiques, journaux, clics, historique des imports, clés publiques, produits indexés. Les layers, filtres et tris ne font pas encore partie de la copie.

**Sauvegardes** (**Projets**, partie droite) : une sauvegarde est créée automatiquement avant chaque copie, et vous pouvez en créer une à la main. **« Restaurer »** remet la configuration telle qu'elle était (après avoir sauvegardé l'état actuel). **« Fichier de configuration (JSON) › Télécharger »** permet de l'archiver. Le fichier téléchargé ne contient **aucun identifiant d'accès aux flux** : ni mot de passe, ni en-têtes de jeton, ni nom d'utilisateur, et les secrets écrits dans l'adresse d'un flux (`https://utilisateur:motdepasse@…`, `?token=…`, `?key=…`) sont remplacés par `***`. Les sauvegardes restent sur le serveur, complètes.

**Importer une configuration (JSON)** (**Projets**, bouton « Importer… » à côté de « Télécharger ») : choisissez un fichier téléchargé depuis DeepFind (ce projet, un autre projet ou une autre installation). **Rien n'est importé à l'ouverture** : une fenêtre présente le contenu du fichier en arborescence, **Tout le fichier › rubrique** (Règles de boost, Filtres par page, Pertinence…) **› élément** (une règle, une bannière, un réglage) **› valeur** (son coefficient, ses termes…).
- **Comparaison avec le projet** : chaque élément est marqué *nouveau* (absent du projet), *différent* (autre valeur dans le projet) ou *identique*. Un clic sur une valeur affiche la valeur du fichier et, si elle diffère, celle du projet.
- **Copier** (icône de copie, sur chaque ligne) : la partie choisie (une valeur, un élément entier, une rubrique ou tout le fichier) est copiée dans le presse-papiers.
- **Importer** (icône de téléchargement, sur chaque ligne) : importe tout de suite la ligne, quel que soit son niveau. Ou cochez plusieurs lignes, puis **Importer la sélection** ; **Tout importer** reprend le fichier entier. Cocher un élément ou une rubrique coche tout ce qu'il contient.
- **Même nom** : un élément est reconnu par sa langue et son nom (le mot pour un synonyme, le code pour un flux), sans tenir compte des majuscules. S'il existe dans le projet, il est **remplacé** ; sinon il est **ajouté**. Une valeur seule ne s'importe que dans un élément qui existe déjà (sinon : importez l'élément entier).
- **« Garder les éléments du projet absents du fichier »** (coché par défaut) : une rubrique importée en entier **s'ajoute** à celle du projet. Décoché, elle devient une **copie exacte** du fichier : les éléments du projet absents du fichier sont supprimés (confirmation demandée). Les flux ne sont jamais supprimés.
- **Sauvegarde automatique** avant chaque import (« Avant import de fichier … » dans Sauvegardes) : **Restaurer** annule l'import.
- **Jamais importés depuis un fichier** : adresses et identifiants d'accès des flux (le flux du projet garde les siens). Un flux absent du projet est créé **inactif, sans adresse** : renseignez-la dans Catalogues › Flux & mapping. Le contenu HTML (bannières, popins) est nettoyé comme à l'enregistrement, et les liens qui ne sont pas en `http(s)` sont retirés.
- Après un import de **Pertinence** ou de **Flux**, recalculez les scores (Pertinence › « Enregistrer et recalculer les scores ») ou relancez un import complet. Faites l'essai d'abord dans le projet **Test**.

**Charge sur le serveur** : un projet de test qui indexe tout le catalogue double à peu près la mémoire utilisée par Meilisearch, et ses imports consomment du processeur sur la même machine. Planifiez-les hors des heures de pointe, ou gardez dans Test un flux réduit.

> Les projets servent à tester des **réglages**. Une **nouvelle version de DeepFind** (le code) se teste toujours sur une installation de recette séparée.

En ligne de commande, l'option `--project=CODE` cible un projet, par exemple :

```bash
php bin/console import:run --project=test --source=produits_fr
```

### Clés

![Clés](docs/screenshots/18-cles.png)

- **« + Ajouter une clé »** ouvre une fenêtre : nom, domaines autorisés (séparés par des virgules, sous-domaines inclus), langues.
- Une ligne par clé : nom, clé publique **masquée** (début et fin visibles), domaines, langues, active. L'**œil** affiche la clé complète, le bouton **copier** la met dans le presse-papiers.
- La clé publique est visible dans le code des pages du site : c'est normal. Elle est protégée par la liste des domaines autorisés et par les seuils anti-robots.

### Variables

**Paramètres › Variables**, pour la langue choisie en bas du menu :

- **Variables système** (lecture seule) : remplies par le widget pour chaque produit, dans les modèles de carte : `{{name}}`, `{{brand}}`, `{{price}}`, `{{from}}`… Une variable peut être remplacée par un texte fixe ; gardez alors la classe `df-if-<variable>` pour qu'il ne s'affiche que si la variable a une valeur (ex. `<span class="df-if-from">À partir de :</span>`). Le lien de la carte accepte `{{url}}`, `{{url_path}}`, `{{sku}}`, `{{id}}`.
- **Textes du widget** : tous les libellés affichés sur le site, rangés par thème (cartes produit, fenêtre de recherche, filtres et tri, carrousels et popins) : « dès » (`{{from}}`), « Nouveau », « Rupture », « Tout voir », « Aucun résultat pour », « Filtres »… Champ vide = texte d'origine ; `%s` est remplacé par la recherche ou le nom du filtre. Texte brut, une valeur par langue.
- **Variables personnalisées** : un code (minuscules, chiffres, `_`, ex. `livraison`) et une valeur par langue (ex. « Livraison offerte dès 50 € »), utilisables sous la forme `{{livraison}}` dans les modèles de carte (avec `df-if-livraison` au besoin), le contenu HTML des popins et bannières, le titre et le texte « Voir tout » des carrousels. Les codes sont communs à toutes les langues ; une variable sans valeur dans une langue n'affiche rien. Un code de variable système est refusé ; un code inconnu reste affiché tel quel (`{{inconnue}}`), ce qui aide à repérer une faute de frappe.

Les valeurs sont envoyées au widget avec sa configuration (visibles sur le site d'ici quelques minutes) et insérées comme du texte, jamais comme du HTML. Elles ne sont pas encore copiées par la copie de configuration entre projets.

### Paramètres

![Paramètres](docs/screenshots/19-parametres.png)

Un bloc par thème, une ligne par réglage (valeur par défaut rappelée) :
- **Anti-robots** (commun à tous les projets) : seuils par IP, blocage automatique, user-agents refusés, IP jamais limitées (section 9).
- **Recherche** : articles de blog affichés, produits max. par page, cache des réponses, valeurs max. par filtre.
- **Moteur de recherche** (page à part, Paramètres › Moteur de recherche) : **clic dans le champ vide** (recherches populaires automatiques ou choisies, et/ou N premiers produits classés comme une recherche — score métier, règles de boost — ou selon un tri choisi, limités par des conditions comme les carrousels, avant toute saisie ; en grille ou en slider, suite chargée au défilement en option, filtres par page repris selon l'adresse en option ; colonne de gauche au choix : dernières recherches du visiteur, recherches populaires, catégories, valeurs d'un attribut, derniers articles du blog ; API `GET /api/v1/suggest`, widget `?v=49`), **touche Entrée** (voir ci-dessous), réglages des résultats, blocage de l'autocomplétion d'origine du site, changement de photo au survol d'un produit (deuxième image, activé par défaut).
- **Touche Entrée**, trois choix :
  1. **Ouvrir la page de résultats du site** (par défaut) : la recherche du site s'affiche (ou la page `data-results-url`).
  2. **Rester dans la fenêtre DeepFind** : les résultats s'affichent tout de suite dans le layer en cours.
  3. **Lancer un autre layer**, choisi parmi les layers d'Intégration (actif ou non), par exemple « Sous la barre » pendant la saisie puis « Intégré » avec Entrée :
     - **sur la page en cours** : sans changer de page ; à la fermeture (✕, Échap, champ vidé), le layer habituel reprend ;
     - **sur la page de résultats du site** : son adresse s'ouvre avec `#df-search=<recherche>` et DeepFind y lance le layer (l'adresse peut être rechargée ou partagée). Si cette page est la page en cours, le layer s'ouvre sans rechargement.
  - **Adresse de la page de résultats du site** (sous les choix, utile pour « page de résultats » et « autre layer sur la page de résultats ») : la recherche est ajoutée à la fin, terminez donc par le paramètre du site, ex. `https://www.monsite.fr/catalogsearch/result/?q=` ou `/catalogsearch/result/?q=` (adresse complète en http(s) ou chemin commençant par `/`). Ordre suivi par le widget : `data-results-url` du code du site s'il est renseigné, puis cette adresse, puis le formulaire de recherche du site (si l'autocomplétion d'origine est bloquée) ; aucune adresse : les résultats s'ouvrent sur la page en cours. Sert aussi au bouton « Tout voir ». Non copiée entre projets (le site de test a souvent une autre adresse).
  - **Bouton « Tout voir »** (en haut des résultats) : **ouvrir la page de résultats du site** (par défaut, affiché si une adresse est connue), **faire comme la touche Entrée** (ex. lance le layer choisi ; masqué avec « Rester dans la fenêtre DeepFind » et une fois ce layer ouvert) ou **ne pas l'afficher**.
    Vérification sur la recette : tapez une recherche, Entrée, l'adresse affichée doit être la page de résultats (suivie de `#df-search=…` pour un autre layer).
  - Un layer « Intégré » prend la place du bloc réglé dans le layer (sélecteur CSS) : ce bloc doit exister sur la page où il s'ouvre, sinon l'affichage « Sous la barre » est utilisé.
  - Une redirection automatique reste prioritaire ; le bouton loupe du site ouvre toujours la page de résultats ; layer supprimé : la fenêtre DeepFind reste affichée (avertissement dans Paramètres). L'état de la recherche dans l'adresse (`#df=`) ne concerne que le layer habituel.
  - Nécessite le widget `?v=45` ou plus récent (les versions antérieures suivent « page de résultats » ou « fenêtre DeepFind »).
- En haut, des **raccourcis** vers Moteur de recherche, Score métier, Robots & limites et Alertes e-mail. Trois blocs de même hauteur : **Panier**, **Journal des recherches**, **Imports du catalogue** ; sous chaque réglage, une phrase d'explication et la valeur par défaut.
- **Imports du catalogue** : seuil de sécurité des imports complets (propre au projet), avec un lien vers *Sécurité › Alertes e-mail*.
- **Journal des recherches** : journalisation des recherches (propre au projet) et **conservation des journaux** (commune à **tous les projets**, marquée « Tous les projets » : la modifier dans un projet la change partout). Elle s'applique aux recherches, clics, journal de sécurité et statistiques détaillées (termes, produits, parcours) : une durée courte (ex. 10 jours) rend incomplètes les analyses sur 30 jours.

### Temps réel & charge

**Analyse › Temps réel & charge** suit en direct l'activité du site et la charge du serveur DeepFind.

- **Période** : 1 heure, 6 heures, 24 heures ou 5 jours, ou **depuis un instant précis** (5 jours au plus). La fin est toujours « maintenant » : en mode **En direct** (actif par défaut), la page se met à jour toutes les 15 secondes et la fenêtre glisse avec le temps. Pas des courbes : 1 minute (1 h) à 1 heure (5 jours).
- **Indicateurs** : visiteurs actifs (personnes différentes vues dans les 5 dernières minutes), recherches par minute (moyenne des 5 dernières minutes), temps de réponse moyen des recherches et 95e percentile, recherches (finales, d'après le journal ; à défaut, requêtes à chaque frappe) et part servie par le cache, pages vues et clics, requêtes de l'API, charge du processeur (charge rapportée au nombre de cœurs) et mémoire, erreurs serveur et requêtes refusées (robots, limites), recherches sans résultat. Comparaison avec la période précédente de même durée (sauf 5 jours).
- **Graphiques** : activité (recherches, pages vues, clics), visiteurs actifs, temps de réponse (avec le seuil de 500 ms), charge du serveur, répartition des temps de réponse, **carte heure par heure des 5 derniers jours**. Survolez une courbe pour le détail ; « Voir les données sous forme de tableau » liste toutes les valeurs.

Fonctionnement : chaque appel de l'API publique (le widget) incrémente des compteurs de la minute **en mémoire** (APCu ou Redis, aucune écriture en base par requête). Une fois par minute, ils sont versés dans `metrics_minute` ; la page ajoute la minute en cours, lue en mémoire. La charge de la machine est relevée chaque minute (`schedule:run`). Rien de personnel n'est conservé : les visiteurs actifs utilisent l'empreinte du jour de la mesure d'audience (sans adresse IP), effacée au bout de 15 minutes ; les compteurs sont gardés **6 jours**. Les recherches tapées dans l'extranet (aperçu interne, démo) ne sont pas comptées. Avec plusieurs serveurs web et APCu, chaque serveur verse ses propres compteurs (les totaux restent justes) ; la charge affichée est celle d'un des serveurs.

### Audience

**Analyse › Audience** suit l'évolution, jour après jour, de l'usage du site et du moteur de recherche, sans aucune information personnelle :
- **Visiteurs par jour**, **part des visiteurs qui cherchent** (les autres naviguent sans chercher), **recherches par visiteur** (1, 2 ou 3, 4 et plus), **part qui clique sur un résultat**, **pages vues par visiteur**.
- Répartition **mobile / tablette / ordinateur** (d'après la taille de l'écran indiquée par le widget, sinon le navigateur).
- Courbe quotidienne (journées complètes ; survol ou flèches du clavier pour le détail), tableau jour par jour, export CSV ; périodes 7 jours, 30 jours, 90 jours, 12 mois, ou **Personnalisé** (dates de début et de fin, 2 ans au plus).

**Comment c'est mesuré**
- Le widget envoie un petit signal « page vue » (`POST /api/v1/visit`) sur les pages choisies. Les recherches et les clics sont comptés pendant la recherche, sans requête en plus. Pendant la frappe, « pal », « palm », « palme » comptent pour une seule recherche.
- Un visiteur est reconnu **pendant une journée seulement**, par une empreinte calculée sur le serveur (adresse IP et navigateur, mélangés à une clé secrète **changée chaque jour**). Rien n'est stocké sur l'appareil du visiteur (ni cookie, ni stockage local), l'adresse IP n'est jamais enregistrée.
- Chaque nuit (planificateur `schedule:run`), la journée écoulée est transformée en **totaux** ; les empreintes et la clé du jour sont alors **supprimées** : il devient impossible de suivre quelqu'un d'un jour à l'autre. Seuls les totaux quotidiens sont conservés.
- Rien n'est envoyé depuis la page **Démo du widget** ni pendant un aperçu (favori « Tester DeepFind »).

**Réglages** (menu *Paramètres › Mesure d'audience*), pour limiter la sollicitation du serveur si besoin :
- interrupteur général, puis un interrupteur par mesure : **pages vues** (la seule qui ajoute des requêtes : une par page mesurée), **recherches**, **clics** ;
- **pages qui envoient le signal** : toutes, la page d'accueil uniquement (`/` ou la racine d'une langue, ex. `/fr`), ou des **pages choisies** : adresses qui commencent par l'un des chemins indiqués (`/fr/plongee` couvre `/fr/plongee.html` et `/fr/plongee/palmes.html`), avec ou sans la page d'accueil.
- Moins de pages mesurées = moins de requêtes, mais les visiteurs qui ne passent pas par ces pages ne sont comptés que s'ils cherchent : la part de visiteurs qui cherchent est alors surestimée (la page le signale).
- Nécessite le widget `?v=22` ou plus récent et la tâche planifiée `schedule:run`.

**Journée de mesure** : elle va d'une heure réglable (**4 h** par défaut, heure de Paris) à la même heure le lendemain, et porte la date de son début. Une visite à 1 h du matin compte avec la soirée de la veille. La clé du jour change à cette heure-là puis est détruite. Un changement d'heure (Réglages, en bas de la page) s'applique à la **bascule suivante** : la journée concernée est alors plus courte ou plus longue, jamais comptée deux fois.

**Parcours d'achat** (même empreinte du jour, totaux uniquement) : barre de recherche ouverte, fenêtre fermée sans clic, recherches sans résultat, clics dans les carrousels, ajouts au panier et commandes (montants). Indicateurs : conversion des visiteurs qui cherchent face aux autres, chiffre d'affaires et panier moyen après recherche, paniers sans commande, visiteurs partis après « aucun résultat », entonnoir, **recherches qui rapportent** (panier et commande attribués à la dernière recherche du visiteur dans la journée), **produits cliqués jamais mis au panier**. Le site envoie paniers et commandes de deux façons :
- automatiquement, si le site envoie déjà les événements GA4 `add_to_cart` et `purchase` au `dataLayer` (Google Tag Manager, gtag) : le widget les lit (réglage « Lire les événements GA4 du dataLayer ») ; l'événement Magento `ajax:addToCart` (thème Luma) est aussi écouté ;
- sinon, avec le widget : `DeepFind.track('cart', { sku, qty, price, name })` et, sur la page de confirmation, `DeepFind.track('order', { id, total, items: [{ sku, qty, price }] })`. Le numéro de commande sert seulement à ne pas compter deux fois la même commande ; il n'est pas enregistré. Prix absent : prix du catalogue.

Les termes des recherches sont **masqués** avant d'être comptés (e-mails, téléphones, numéros de carte, IBAN). Termes et produits sont purgés avec les journaux (`logs:purge`).

### Campagnes, nouvelles sources de carrousels, ciblage

- **Recommandations › Campagnes** : produits à pousser sur une période, avec objectif ; tableau de bord par produit (affichages en carrousel, clics, position moyenne dans la recherche, paniers, commandes, chiffre d'affaires, rupture) comparé à la période précédente, et **chiffre d'affaires par emplacement**. Produits choisis un par un et/ou **par règles** (mêmes conditions que les boosts : marque, catégorie, promotion, prix… ; la liste suit le catalogue). **Mise en avant pendant la campagne** (jours de début et de fin) : coefficient dans la recherche, et premières places des carrousels automatiques, similaires et tendances pour les produits les plus susceptibles d'être vendus, seulement là où ils remplissent les conditions du carrousel (dernier clic du visiteur sur le produit le même jour : recherche, carrousel, ou aucun).
- **Carrousels** : nouvelles sources *Tendances*, *Souvent achetés ensemble*, *Les visiteurs ont aussi regardé*, *Page panier* (compléments du panier, message « Plus que X € pour profiter de la livraison offerte » : seuil dans *Paramètres › Livraison offerte* ou donné par le site). Panier lu dans Magento (`mage-cache-storage`) ou donné par `DeepFind.cart({ items, total, freeShipping })`. Paires de produits gardées 90 jours (`reco_pairs`, totaux sans visiteur).
- **Ciblage selon la provenance** (popins et carrousels) : canaux (direct, moteurs, publicité, réseaux sociaux, e-mail, affiliation, autres sites, campagne UTM) et conditions `utm_*`. Provenance lue sur la page d'arrivée, gardée en mémoire pour la journée sous l'empreinte du jour.

Détails : aide, rubrique Recommandations.

### Notifications

Messages envoyés sur le téléphone ou l'ordinateur des visiteurs qui l'acceptent, **sans application ni outil payant** (standard Web Push, chiffrement et signature faits par DeepFind). Désactivé par défaut.

- **Paramètres › Notifications** : forme de l'invitation (bandeau en bas / en haut, popin au centre / dans un coin, cloche flottante, bloc dans la page), appareils (**téléphones uniquement** par défaut, téléphones et tablettes, tous, ordinateurs), **exclusion des iPhone et iPad** (par défaut : ils n'acceptent les notifications que si le site est ajouté à l'écran d'accueil), délai, N-ième page vue, pages exclues, textes, couleurs, CSS, aperçu ordinateur / mobile.
- **Installation** : déposer une fois sur le site un fichier `sw.js` d'une ligne, `importScripts('https://<DeepFind>/widget/push-sw.js');` (le widget ne peut pas le créer : règle des navigateurs).
- **Recommandations › Envoi de notifications** : titre, texte, lien, image, appareils, provenance à l'abonnement ; brouillon, envoi maintenant ou programmé (`schedule:run`, ou `php bin/console push:send`) ; envoyés, affichés, clics.
- **Abonnés** : liste filtrable (appareil, statut, navigateur, provenance), adresse et clé masquées, reçus / affichés / clics par appareil, envoi de test, pause / réactivation, suppression, **groupe de test** (appareils nommés qui reçoivent les essais d'un message avant son envoi, même en pause, sans toucher à ses statistiques).
- Le visiteur clique d'abord sur l'invitation, puis le navigateur demande son accord (fenêtre non modifiable, jamais reproposée s'il refuse).

### Parcours

**Analyse › Parcours** (désactivé par défaut, réglage dans Paramètres › Mesure d'audience) : la chronologie datée de la journée des visiteurs qui ont **cherché** dans la barre de recherche ou **cliqué sur un carrousel** : pages vues (adresse et titre), barre ouverte, recherches (dernière saisie et nombre de résultats), filtres, clics, popins, carrousels, ajouts au panier, commande. Liste filtrable (avec commande, panier sans commande, recherche sans résultat, clic dans un carrousel, recherche sans clic, journée, texte), puis chronologie d'un visiteur.

- Même empreinte du jour que l'audience : aucun cookie, rien sur l'appareil, aucune IP ; impossible de relier deux journées. Le nom « Visiteur A66F91 » n'est qu'un repère.
- Avant sa première recherche (ou clic dans un carrousel), un visiteur n'est pas enregistré : ses pages vues restent quelques heures en mémoire puis disparaissent ; le parcours reprend ces pages s'il cherche ensuite.
- Recherches et titres de pages masqués (e-mails, téléphones, cartes, IBAN) ; sur les pages compte, commande, paiement, seul le chemin est envoyé.
- Conservation : **24 heures** après le dernier événement (`Journeys::RETENTION_HOURS` dans `src/Logging/Journeys.php`), suppression par `schedule:run`.
- Parcours activés : le widget envoie une page vue sur **toutes** les pages (une petite requête par page), même si l'audience ne mesure que certaines pages.

> ⚠️ Une vue individuelle, même pseudonyme et limitée à une journée, n'entre pas forcément dans l'exemption de consentement de la mesure d'audience : à faire valider par le DPO avant d'activer les parcours (et l'attribution du chiffre d'affaires). Ce document n'est pas un avis juridique.

### Cache

- Les réponses de recherche sont gardées **30 secondes** par défaut (Paramètres › « Cache des réponses », 0 = désactivé), pour absorber les recherches identiques et les rafales.
- Les règles, paramètres, clés et l'existence des index sont aussi mis en cache.
- **Invalidation automatique** : un numéro de version des données change après **chaque import, modification de règle, de synonyme ou de paramètre**. Toutes les entrées en cache deviennent alors obsolètes **instantanément**. Le numéro est stocké dans le fichier `var/cache/data_version`, que le serveur web et la ligne de commande doivent pouvoir écrire (utilisateur `www-data`).
- **Page « Cache »** : stockage utilisé (APCu, Redis ou MySQL), nombre d'entrées et place occupée par catégorie, mémoire disponible, taux de succès, et boutons de purge (les compteurs anti-robots et les blocages sont conservés).

## 7. Personnaliser le widget (Intégration)

**Paramètres › Intégration** règle tout ce que voient les visiteurs, sans toucher au code du site. Les changements arrivent sur le site en 5 minutes au plus.

### Layers

![Layers](docs/screenshots/06-integration-layers.png)

Un **layer** est une façon d'afficher la fenêtre de recherche. Un seul est actif à la fois ; **sans layer actif**, le widget s'affiche sous la barre de recherche avec les réglages du code du site.

| Mise en page | Description |
|---|---|
| **Sous la barre** | S'ouvre juste sous la barre de recherche du site, le reste de la page est assombri |
| **Plein écran** | Occupe toute la page, avec sa propre barre de recherche |
| **Flottant** | Panneau centré au-dessus de la page assombrie |
| **Intégré** | Les résultats prennent la place du contenu d'un bloc du site (ex. `main#maincontent`) |

![Créer un nouveau layer](docs/screenshots/07-nouveau-layer.png)

- **« Créer un nouveau layer »** : choix de la mise en page et du nom. Le premier layer créé est activé.
- **« Activer / Désactiver le layer »**, **« Configuration »**, corbeille (layer inactif seulement).
- **« Tester DeepFind sur le site »** : voir plus bas.
- **« Code à ajouter sur le site »** : le code de la section 4, avec votre clé et le bon numéro de version.

### Paramètres d'un layer

![Paramètres d'un layer](docs/screenshots/08-parametres-layer.png)

**Options du layer**
- **Mise en page** : le format actuel, et « Modifier » pour en changer (mêmes illustrations qu'à la création).
- **Caractères pour afficher les résultats** (1 à 10).
- **Conservation de la requête de recherche** : la recherche, les filtres et le tri sont gardés dans l'adresse de la page (`#df=…`), et la fenêtre se rouvre à l'identique si la page est rechargée. Laissez-le désactivé si une fonctionnalité du site utilise les ancres d'URL.
- **Sélecteur CSS du champ de recherche** (vide : celui du code du site).
- **Bloc d'affichage** (Intégré), **écart sous la barre** (Sous la barre).
- **Largeur maximale de la fenêtre** (sauf Plein écran) : en **% de l'écran** (par défaut, de 10 à 100) ou en **pixels** (320 à 3 000). Vide : largeur par défaut. Sur mobile, la fenêtre prend toute la largeur.

**Identité de marque** : logo (adresse https, affiché à gauche de la barre de recherche en Plein écran et Flottant, en haut des résultats sinon) et couleurs **primaire**, **contraste primaire** (texte sur la couleur primaire) et **texte**.

**Personnalisation avancée**
- **CSS** : ajouté à la page du site, en version **Ordinateur** et **Mobile** (900 px de large ou moins). Mobile vide : la version ordinateur s'applique partout.
- **Modèle de carte produit** (Ordinateur et Mobile) : le code HTML **réellement utilisé** est affiché ; modifiez-le puis enregistrez. « Réinitialiser » remet le modèle d'origine.
- **Nombre de produits** : produits **par ligne** (ordinateur : automatique ou 1 à 8 ; mobile : 1 à 3) et produits **chargés à la fois** (4 à 48), avec un aperçu de la grille.

![Modèle de carte produit](docs/screenshots/09-modele-carte.png)

**Modèle de carte produit** :
- HTML simple (div, span, p, strong, img…). Les scripts, événements (`onclick`…) et liens `javascript:` sont retirés à l'enregistrement, puis de nouveau par le widget. Pas de lien : la carte entière mène déjà au produit.
- Le lien de la carte, `<a class="df-card" href="…">`, est posé automatiquement autour du modèle (toute la carte est cliquable). L'éditeur l'affiche en haut du code et la valeur de `href` est **modifiable** : `{{url}}` par défaut ; `{{url}}?utm_source=deepfind&utm_medium=recherche` ajoute des paramètres à l'adresse du produit (proprement, même si elle contient déjà `?` ou `#…`) ; `{{url_path}}` = chemin seul (ex. `/c4-predator.html`) sur le domaine de la page ; variables `{{sku}}`, `{{id}}`. Il doit commencer par `{{url}}`, `{{url_path}}`, `https://` ou `/` (sinon il est refusé et le lien par défaut s'applique).
- Variables (valeurs échappées) : `{{name}}`, `{{brand}}`, `{{image}}`, `{{url}}` (adresse de la page produit, ou de la déclinaison trouvée), `{{price}}`, `{{old_price}}`, `{{discount}}`, `{{from}}`, `{{sku}}`, `{{variant}}`, `{{stock}}`, `{{out_of_stock}}`, `{{new}}`, `{{rating}}`, `{{price_class}}`, `{{media_class}}`.
- Un élément de classe **`df-if-`*variable*** (ex. `df-if-discount`) n'est affiché que si la variable n'est pas vide. Une image de classe `df-img` change au survol si le produit a une seconde image (désactivable : Paramètres › Moteur de recherche).
- Un modèle identique à l'origine n'est pas enregistré : le layer suit alors le modèle d'origine.

### Filtres

![Filtres](docs/screenshots/10-filtres.png)

- **« + Ajouter un filtre »** : champ (principaux : en stock, en promotion, marques, catégories, prix ; puis les attributs marqués « filtrables » dans le mapping), nom affiché, valeurs affichées, ordre des valeurs, déplié par défaut, statut. La corbeille retire un filtre.
- **Ordre** des filtres par glisser-déposer.
- **Valeurs affichées** : nombre de valeurs visibles dans un filtre de type liste, les suivantes derrière « + N ».
- **Ordre des valeurs** : **par nombre** de produits (du plus grand au plus petit) ou **A à Z**. Les valeurs proposées sont toujours celles qui ont le plus de produits (plus celles déjà choisies par le visiteur).
- **Valeurs masquées** : valeurs jamais proposées dans un filtre (ex. catégories `Destockage, Soldes`) ; leurs produits restent dans les résultats.
- **Déplié** : bloc ouvert à l'affichage des résultats ; le visiteur peut toujours le replier ou le déplier.
- **Prix** : deux champs (min / max) et un curseur à deux poignées, avec « Réinitialiser » et « Valider ».
- Tant que la liste n'a jamais été enregistrée, tous les filtres disponibles sont proposés. Ensuite, seuls les filtres ajoutés le sont : un nouvel attribut importé apparaît dans « Ajouter un filtre ».

### Options de tri

![Options de tri](docs/screenshots/11-options-de-tri.png)

- « Pertinence » est toujours proposé en premier (nom modifiable).
- Pour chaque tri : le **champ** (principaux : prix, nom, date d'ajout, remise, marque, ventes 30 jours, note des avis ; puis les autres), l'**ordre** selon son type (A à Z / Z à A, du plus bas au plus élevé, du plus récent au plus ancien) et le **nom affiché** (vide : nom par défaut grisé).
- Ordre des tris par glisser-déposer. La marge et le score interne ne sont jamais proposés.
- Un nouveau champ de tri peut demander une mise à jour du moteur, lancée à l'enregistrement (quelques minutes sur un gros catalogue).

### Tester sur le vrai site (favori « Tester DeepFind »)

![Tester DeepFind sur le site](docs/screenshots/12-tester-sur-le-site.png)

Un favori à ajouter dans Chrome : sur une page du site, un clic affiche le widget avec le layer choisi, **même inactif**. Seul votre navigateur voit le test.

1. Dans la fenêtre « Tester DeepFind sur le site », choisissez le **layer** et la **clé** (le site doit faire partie de ses domaines autorisés).
2. Affichez la barre de favoris de Chrome (`Ctrl` + `Maj` + `B`) et **glissez-y le bouton « Tester DeepFind »** (ou copiez le lien et créez le favori à la main).
3. Ouvrez le site et **cliquez sur le favori**. Une pastille « DeepFind » apparaît en haut à droite, avec « Quitter l'aperçu ».
4. Si DeepFind est déjà installé sur le site, la page se recharge en aperçu et le reste de page en page dans l'onglet ; sinon, recliquez sur le favori après chaque changement de page.

Le favori contient un jeton signé, lié au projet et au layer, valable **7 jours**. Si rien ne s'affiche, le site bloque peut-être les scripts extérieurs (politique de sécurité du site).

### Démo du widget

**Recommandations › Démo du widget** affiche le widget sur une page de démonstration. La liste **« Layer testé »** propose le layer actif (en premier, choisi par défaut), les autres layers et « Aucun layer ». Le bloc principal de la page s'appelle `main#maincontent`, comme sur Magento, pour tester un layer « Intégré ».

## 8. Pertinence et mise en avant

### Pertinence de la recherche et score métier

Deux menus : *Optimisations › Pertinence de la recherche* (mots, champs) et *Optimisations › Score métier* (critères commerciaux) ; chacun n'enregistre que ses réglages.

![Pertinence & classement](docs/screenshots/16-pertinence.png)

1. **Correspondance des mots**, en trois modes :
   - *Exacts, sinon approchants signalés* (par défaut) : tous les mots doivent être trouvés. Sinon, des produits approchants sont proposés avec la mention « Aucun résultat exact », et la recherche compte comme « sans résultat exact » dans les statistiques.
   - *Exacts uniquement* : tous les mots, sinon aucun résultat.
   - *Le plus de résultats possible* : le moteur retire des mots, au risque de résultats sans rapport.

   Un seuil **« Pertinence minimum »** (0 à 1) peut écarter les produits trop peu pertinents. Réglez-le en regardant la colonne « Pertinence » de l'aperçu interne.
2. **Importance des champs dans la recherche texte** : numérotez les champs (nom, marque, SKU, mots-clés, catégories, attributs, descriptions). Un mot trouvé dans un champ bien classé fait remonter le produit. Un champ peut être rendu non cherchable. *Appliqué immédiatement au moteur.*
   - **Bonus « mot recherché au début du nom »** (0,5 par défaut) : DeepFind réordonne les premiers résultats. Un mot de la recherche en 1re position du nom vaut 1, en 2e 1/2, en 3e 1/3… La pagination reste cohérente.
   - Meilisearch classe par *ordre* des champs, pas par poids. Pour que cet ordre compte plus, activez **« Priorité au champ où le mot est trouvé »**.
3. **Score métier** : un poids par critère (0 pour l'ignorer) : en stock, rentabilité, popularité (ventes 30 jours du flux), **clics dans la recherche sur 30 jours**, nouveauté, boosts.
   - **Recalcul** : à chaque import, **chaque nuit à 4 h 30** (interrupteur), ou tout de suite avec **« Enregistrer et recalculer les scores »**. Ce recalcul relit les produits indexés, sans retélécharger les flux, et se suit dans **Imports**.
4. **Importance du score métier face à la pertinence** : *faible* (il ne départage que des produits aussi pertinents, recommandé), *moyenne* ou *forte*. Interrupteur **Ruptures en fin de liste**.

### Règles de boost

![Règles de boost](docs/screenshots/15-regles-de-boost.png)

- Une règle a un nom, un statut, un **coefficient** (1 = neutre, 2 = double, 0,5 = moitié, 0 = en fin de liste), des **termes de recherche** facultatifs (exacte : la recherche est exactement ce terme ; large : elle contient tous ses mots) et des **conditions** (toutes, ou au moins une).
- **Pages du site** (facultatif, colonne `pages`) : adresses (`contains`, `starts`, `ends`, `equals` sur le chemin de la page envoyé par le widget) ; la règle ne s'applique que si le visiteur cherche depuis l'une d'elles. Le cache des résultats distingue les pages concernées par une telle règle.
- **Conditions** :
  - champ à valeurs (marque, catégorie, type, SKU, attributs) : **est** (valeurs cochées), **contient**, **ne contient pas**, **commence par**, **finit par**, sans tenir compte des majuscules ni des accents ;
  - pour **contient**, **commence par** et **finit par**, plusieurs textes peuvent être saisis (Entrée entre chaque) : il suffit que l'un d'eux corresponde (OU). Avec **ne contient pas**, le produit ne doit contenir aucun d'eux ;
  - **nom du produit** : contient, ne contient pas, commence par, finit par (sans majuscules ni accents). Exemple : Marque *est* ECOFLOW **et** Nom du produit *contient* « batterie » booste les batteries sans les accessoires ;
  - champ oui/non (disponibilité, en promotion, nouveauté) : valeurs à cocher ;
  - champ chiffré (prix, remise, marge, ventes) : supérieur ou égal, inférieur ou égal.
- La liste des valeurs à cocher montre les 100 premières ; tapez dans « Rechercher… » pour chercher parmi **toutes** les valeurs du catalogue.
- La pertinence des produits concernés est multipliée par le coefficient (plusieurs règles se multiplient), lors du réordonnancement des premiers résultats, en tri « pertinence » uniquement.
- **Boost rapide d'un produit** : dans l'aperçu interne, la liste « Boost » crée une règle « Produit SKU » (toutes les recherches).

### Résultats personnalisés

Pour des termes de recherche (correspondance exacte ou large), en continu ou sur une période :
- produits **affichés en premier** (ou **uniquement** ces produits), choisis un par un (dans l'ordre voulu) ou par règle (marque, catégorie, attribut, stock, prix…) ;
- produits **exclus** ;
- suivi des **impressions**, des **clics** et du **CTR**.

« Épingler » dans l'aperçu interne crée ou complète un résultat « Recherche « … » ». L'ordre imposé ne vaut qu'en tri « pertinence ». Import CSV des anciennes règles (`samples/boosts.csv`).

### Filtres par page

**Optimisations › Filtres par page** adapte les résultats à la **page du site** où se trouve le visiteur, sans mot-clé ni période. Exemple : sur les pages dont l'adresse contient `/nautisme/`, ne proposer que la catégorie Nautisme.

> 💡 Filtrer ou réordonner ? Un **filtre par page** garde ou retire des produits. Pour seulement faire passer des produits **devant** sur certaines pages, en gardant les autres résultats à la suite, utilisez une [règle de boost](#règles-de-boost) avec **Pages du site**.

Un filtre comprend :
1. **Pages concernées** : une ou plusieurs adresses (chemin sans le nom de domaine, majuscules ignorées) qui **contiennent**, **commencent par**, **finissent par** ou **sont exactement** un texte ; il suffit qu'une adresse corresponde. Une adresse complète collée (`https://www.example.com/fr/nautisme.html`) est réduite à son chemin. L'adresse est obligatoire (*commence par* `/` : toutes les pages).
2. **Action**, au choix :
   - **Filtre pré-coché** : seuls ces produits sortent au départ, avec un bandeau « Résultats limités à **Nautisme ✕** » ; un clic sur ✕ élargit à tout le catalogue (« Revenir à Nautisme » le remet). Le texte du bandeau se règle dans le filtre ;
   - **Afficher uniquement** ces produits (filtre imposé, non retirable) ;
   - **Exclure** ces produits.
3. **Produits concernés** : conditions comme pour les résultats personnalisés (marque, catégorie, type, SKU, attributs : *est* / *n'est pas* / *contient* / *ne contient pas* ; disponibilité, promotion, nouveauté ; prix ou marge supérieur / inférieur à), toutes ou au moins une.
   - **contient** (plusieurs textes possibles, il suffit d'un) : toutes les valeurs du catalogue qui contiennent le texte, sans majuscules ni accents. Ex. Catégorie *contient* « alimentation » couvre « Alimentation », « Alimentation chien »… **ne contient pas** : aucune de ces valeurs. DeepFind recherche ces valeurs dans le catalogue (jusqu'à 100 par texte, les plus fréquentes en premier) et les recalcule après chaque import. Si aucune valeur ne contient le texte, *contient* n'affiche aucun produit.

**Fonctionnement**
- Un interrupteur active ou désactive chaque filtre. **Seul le premier filtre actif de la liste dont une adresse correspond s'applique** : l'ordre se change par glisser-déposer (enregistré au lâcher).
- Le filtre devient un filtre du moteur : nombre de résultats, pagination et filtres du widget (marques, catégories…) restent justes. Il s'ajoute aux autres réglages (résultats personnalisés, boosts, filtres choisis par le visiteur). Les articles de blog ne sont pas concernés.
- Avec **Afficher uniquement**, une règle de boost sur les mêmes pages n'a plus d'effet visible sur les produits retirés.
- Rien ne change tant que le visiteur n'a rien tapé.
- **Vérifier un filtre** : **Aperçu interne**, champ « Page du site » (ex. `/fr/nautisme/kayak.html`) : le filtre appliqué est indiqué au-dessus des résultats.
- Nécessite le widget `?v=23` ou plus récent : il envoie le chemin de la page (sans paramètres) avec chaque recherche.

### Redirections

Nom, statut, URL de destination, termes (exacts ou larges), en continu ou sur une période.
- Un lien vers la page est proposé en haut des résultats ; en **redirection automatique**, la recherche validée (Entrée, loupe) ouvre directement la page.
- **Ouvrir dans un nouvel onglet** : sinon, la page remplace la page actuelle. Si le navigateur bloque le nouvel onglet, la page s'ouvre dans l'onglet actuel.
- Import CSV `requete;url` (`samples/redirections.csv`).

### Bannières

Image ordinateur + image mobile + lien (téléversement ou adresse), ou contenu HTML (éditeur visuel ou code ; scripts, événements et liens `javascript:` retirés), en haut des résultats pour des termes de recherche ou **par défaut**, en continu ou sur une période. Suivi des **affichages**, **clics** et **CTR**. Les images sont stockées dans `public/uploads/banners/` (à sauvegarder, et accessible en écriture par PHP).

### Contenu HTML : éditeur visuel

Pour une bannière ou une popin, le mode **Contenu HTML** remplace l'image par un contenu rédigé comme dans un traitement de texte (onglet **Éditeur visuel**) :
- paragraphe, **titre**, sous-titre ; gras, italique, souligné ; **couleur du texte** ; alignement à gauche, au centre, à droite ; listes à puces ou numérotées ;
- **lien** (sur le texte sélectionné, ou nouveau lien ; option « nouvel onglet » ; adresse vide = retirer le lien) ;
- **bouton** : lien mis en avant, centré, de la couleur choisie pour le texte ;
- **image** : adresse ou téléversement (mêmes formats et poids maximal que les images des bannières) ;
- « Effacer » retire la mise en forme ; annuler / rétablir.

L'onglet **Code HTML** montre et modifie le même contenu (pour les cas que l'éditeur ne couvre pas). Un texte collé depuis Word ou une page web garde sa structure (titres, listes, gras, liens) mais pas sa mise en forme d'origine. L'aperçu de l'éditeur a la largeur maximale de la popin ; le rendu final dépend aussi des styles du site. Le contenu est nettoyé à l'enregistrement, puis par le widget : seules les balises et attributs autorisés sont gardés. Nécessite le widget `?v=26` pour la mise en page des popins au contenu HTML.

### Aperçu direct (popins, carrousels)

Dans la fiche d'une popin ou d'un carrousel, **« Aperçu ordinateur / mobile »** ouvre une fenêtre où le **vrai widget** dessine le contenu sur une page fictive, avec les réglages en cours (même non enregistrés) : bascule **Ordinateur** (1280 × 800) / **Mobile** (390 × 844), affichage réduit pour tenir à l'écran, bouton « Rejouer » après une modification. La popin s'ouvre sans délai ; le carrousel utilise les produits de la page indiquée dans « Liste des produits sélectionnés » ; modèle de carte et couleurs du layer actif. Rien n'est compté ni mémorisé. Seule cette page d'aperçu peut s'afficher dans un cadre, et uniquement à l'intérieur de l'extranet.

### Popins

**Recommandations › Popins** ouvre une fenêtre (« popin ») sur les **pages du site**, même sans recherche : opération commerciale, nouveauté, information de livraison… Le widget, déjà présent sur toutes les pages, l'affiche : rien à ajouter sur le site.

Une popin comprend :
- **Statut** et **Durée** : en continu ou sur une période (dates de début et de fin incluses).
- **Pages concernées** : **toutes les pages**, ou seulement **la page d'accueil** (« / » ou la racine d'une langue, ex. `/fr`) et/ou des **adresses**, avec les mêmes comparaisons que les filtres par page (*contient*, *commence par*, *finit par*, *est exactement*). Ex. contient `/nautisme/` pour une catégorie et ses produits.
  **Pages exclues** (facultatif) : jamais de popin sur ces pages, même si elles correspondent. Conseillé : contient `/checkout` (panier, paiement), contient `/customer/` (compte client).
- **Affichage** : appareils (tous, ordinateur ou mobile, d'après la largeur de l'écran : mobile jusqu'à 900 px), position (au centre avec fond assombri, en bas à droite ou à gauche), **délai avant l'affichage** en secondes à partir de l'ouverture de la page (0 à 600), largeur maximale, **hauteur minimale** (0 = selon le contenu ; le contenu est alors centré verticalement ; jamais plus haute que l'écran). La croix de fermeture est placée au-dessus de la popin, à l'extérieur, à droite. Si la fenêtre de recherche est ouverte au bout du délai, la popin attend qu'elle se referme.
- **Fréquence** : **une seule fois par visite** (même si le visiteur ne la ferme pas), **à chaque page concernée** tant qu'il ne l'a pas fermée, ou **toujours** : à chaque page concernée, même s'il l'a fermée (rien n'est mémorisé ; à réserver aux messages importants, car elle revient à chaque page). Une fois **fermée ou cliquée**, elle ne lui est plus proposée pendant **N jours** (0 = jusqu'à la fin de sa visite). Après un changement de contenu, cochez « reproposer aux visiteurs qui l'ont déjà fermée ».
- **Contenu** : comme les bannières, **image** ordinateur + image mobile (facultative) + texte alternatif + lien, ou **contenu HTML** rédigé dans l'**éditeur visuel** ou en code (voir « Contenu HTML : éditeur visuel » ci-dessous). Images stockées dans `public/uploads/banners/`.

**Fonctionnement**
- **Une seule popin par page** : la première de la liste (ordre par glisser-déposer) qui correspond à la page, à l'appareil et que le visiteur n'a pas déjà fermée (ou déjà vue pendant sa visite).
- **Statistiques** (7, 30 ou 90 jours, dans la liste et la fiche) : **affichages**, **clics** sur un lien de la popin, **CTR** (clics / affichages) et **fermetures** (croix, touche Échap, clic sur le fond). Ce sont des totaux par jour, sans donnée personnelle, comptés même si le journal des recherches est désactivé. Les robots et IP bloquées ne sont pas comptés.
- **Délai de prise en compte** : la liste des popins arrive avec la configuration du widget, gardée quelques minutes par les navigateurs. Une création, une modification ou une désactivation est visible sur le site d'ici **6 minutes** au plus.
- **Mémorisation** : dans le navigateur du visiteur (`localStorage` pour les N jours, `sessionStorage` pour la visite), sans cookie ni identifiant, et rien n'est envoyé au serveur. Un autre navigateur, une navigation privée ou un effacement des données du site la font réapparaître.
- **Tester** : le favori « Tester DeepFind » (Paramètres › Intégration) affiche les popins à chaque page, sans les compter ni mémoriser leur fermeture. La page Démo de l'extranet n'affiche pas de popin.
- Projet désactivé : aucune popin. Nécessite le widget `?v=25` ou plus récent (`?v=27` pour la hauteur minimale et la croix à l'extérieur).

### Libellés produits

**Recommandations › Libellés produits** affiche des étiquettes sur l'image des cartes produits de la recherche et des carrousels (widget v42). Chaque libellé : texte (`{remise}` = remise du produit), conditions (mêmes champs que les règles de boost, attributs compris), emplacement sur une grille 3 × 3, déclarations CSS (nettoyées : ni accolade, ni `@`, ni balise, `url()` en https seulement) avec aperçu en direct. Période facultative (début et fin). Priorité par glisser-déposer et nombre maximum **par emplacement** (1 à 9, 2 par défaut ; liste regroupée par emplacement). Les libellés empilés à un même emplacement prennent la même largeur (celle du plus long, feuille de style `?v=37`). Copiés avec la configuration du projet (section `labels`). Le widget reçoit le texte, l'emplacement et le style par `/config` ; chaque produit ne porte que les numéros de ses libellés (champ `labels`), les conditions restent sur le serveur. Table `product_labels` (`php bin/console install`).

### Carrousels de produits

**Recommandations › Carrousels** insère un bandeau de produits qui défile dans une page du site (accueil, catégorie, fiche produit…). Le widget, déjà présent sur toutes les pages, s'en charge.

Un carrousel comprend :
1. **Statut**, **durée** (en continu ou période) et **pages concernées** : comme les popins (toutes, accueil et/ou adresses, pages exclues).
2. **Emplacement** : le **sélecteur CSS** du bloc de la page — identifiant (`#accueil-selection`) ou classe (`.category-products`) — et la position : dans le bloc (au début, à la fin), juste avant, juste après, ou à la place de son contenu ; appareils (tous, ordinateur, mobile). Le plus fiable : faire ajouter dans le thème un bloc vide dédié, ex. `<div id="deepfind-carrousel"></div>`. Si le bloc n'existe pas sur une page, rien n'y est affiché (le widget l'attend 10 secondes).
3. **Titre** (avec, au besoin, des **classes CSS** du thème, ex. `text-2xl font-bold` : elles remplacent alors le style du titre DeepFind) et lien **« Voir tout »** (facultatifs).
4. **Produits** :
   - **Produits épinglés en tête** : recherchés par nom, SKU ou marque, rangés par glisser-déposer ;
   - **Source** : *Sélection manuelle* (uniquement les produits épinglés), *Automatique* (conditions comme les filtres par page : marque, catégorie, type, prix, promotion, nouveauté… + tri), *Produits similaires* (sur une fiche produit : même catégorie la plus précise et/ou même marque que le produit de la page), *Personnalisé* (« Vus récemment » ou « Vous aimerez aussi », d'après l'historique du visiteur) ; *Tendances* (produits dont l'intérêt monte sur 7 jours), *Souvent achetés ensemble* et *Les visiteurs ont aussi regardé* (avec le produit de la page ou ceux du panier), *Page panier* (compléments du panier, avec le message « Plus que X € pour la livraison offerte ») ;
   - **Tri** : score métier (ventes, clics, stock, marge, nouveauté), meilleures ventes 30 j, plus cliqués dans la recherche 30 j, nouveautés, plus grosses remises, mieux notés, prix ;
   - **Apprentissage** (facultatif) : les produits sont reclassés selon leur **taux de clic dans ce carrousel** (30 jours, taux lissé : un produit encore peu montré garde le taux moyen et sa chance, un produit souvent montré et peu cliqué descend) ;
   - **Adapter les produits selon la page** (facultatif) : un seul carrousel pour toutes les catégories. Chaque ligne associe une **adresse** (contient, commence par, finit par, est exactement) à des **conditions en plus** : ex. adresse contient `/peche` → Catégorie contient « Pêche ». Sur une page qui correspond, seuls les produits qui remplissent aussi ces conditions sont proposés (même tri, même affichage, sources « similaires » et « personnalisé » comprises) ; la **première** ligne qui correspond s'applique ; ailleurs, rien ne change. Les produits épinglés restent en tête. Si aucun produit ne correspond, le carrousel n'est pas affiché sur cette page. Pour **ne pas afficher** le carrousel dans certaines catégories : *Pages exclues* (section 1) ;
   - nombre de produits (2 à 48), en stock uniquement.
   Les conditions limitent aussi les sources « similaires » et « personnalisé ». Sans produit dans la page ou sans historique, ces sources affichent la sélection automatique.
5. **Affichage** : produits visibles à la fois (ordinateur 1 à 8, mobile 1 à 4, le bord du suivant dépasse), défilement automatique (en pause au survol, au toucher, hors écran ; jamais si le visiteur limite les animations), **modèle de carte produit** propre au carrousel (onglets ordinateur / mobile, mêmes variables `{{…}}` et règles que le modèle de la recherche ; bouton « Revenir au modèle par défaut » = celui de la fenêtre de recherche) et **lien de la carte** propre au carrousel (ex. `{{url}}?utm_campaign=carrousel-accueil` ; vide = celui de la recherche), **CSS personnalisé** (`.df-carousel-N` pour ce carrousel, `.df-carousel` pour tous ; variables `--df-accent`, `--df-text`, `--df-gap`).

Les cartes produit sont celles de la fenêtre de recherche (modèle de carte et couleurs du layer actif). Les visiteurs font défiler au doigt, à la souris (glisser) ou avec les flèches (chevrons fins, même tracé que les sliders du thème ; couleur réglable avec la variable `--df-car-arrow`, taille avec `.df-car-chevron`). La **liste des produits sélectionnés (contrôle)** de la fiche montre quels produits sortent et dans quel ordre (position, SKU) pour une page, un SKU de produit et un historique de test, sans enregistrer ; ce n'est pas le rendu du site, visible avec « Voir le rendu réel (ordinateur / mobile) ».

**Statistiques** (liste et fiche, 7 / 30 / 90 jours) : **vues** (carrousel visible au moins à moitié à l'écran), **clics** sur un produit, **CTR** ; en bas de la fiche (sous la liste de contrôle, bloc dépliant), les produits les plus vus avec leurs clics et CTR. Totaux par jour, sans donnée personnelle ; l'aperçu (favori « Tester DeepFind ») et la page Démo ne comptent pas. Les statistiques par produit sont purgées avec les journaux (`logs:purge`, au moins 30 jours).

**Produit de la page (similaires)** : reconnu par l'adresse de la page (champ `url_path`, indexé depuis l'URL du flux). Le site peut l'indiquer directement : `<meta name="deepfind:sku" content="SKU-DU-PRODUIT">` (ou un attribut `data-df-sku`). **Après la mise à jour, lancez un import complet** pour indexer l'adresse des produits et le tri par clics.

**Personnalisé et RGPD** : l'historique (20 derniers produits consultés ou cliqués, 30 jours par défaut, réglable de 1 à 90) est gardé **dans le navigateur du visiteur** (`localStorage`), sans identifiant ; il est envoyé avec la demande de la page uniquement pour choisir les produits et n'est jamais enregistré par DeepFind. Réglage du projet, en bas de la liste des carrousels :
- **Après consentement** (par défaut) : rien n'est gardé tant que le site n'a pas appelé `DeepFind.consent(true)` (bandeau cookies, finalité « personnalisation ») ; `DeepFind.consent(false)` efface l'historique. Avant le chargement du widget : `window.deepfindConsent = true` ;
- **Toujours** : seulement si votre analyse RGPD le permet ;
- **Jamais** : les carrousels personnalisés affichent leur sélection automatique.
À faire valider par votre DPO.

Délai de prise en compte : quelques minutes (configuration du widget gardée en cache par les navigateurs, produits mis en cache 5 minutes). Nécessite le widget `?v=28`.

**Ordre de classement :** le nombre de mots trouvés passe en premier ; les résultats personnalisés passent avant le reste. Vérifiez l'effet de vos réglages dans l'**aperçu interne**.

## 9. Anti-robots et sécurité

Menu **Sécurité** de l'extranet, commun à tous les projets. DeepFind ne protège que ses propres appels (recherche, carrousels, statistiques), pas les pages du site.

À chaque appel de l'API publique :

1. **Clé et provenance** : clé active, domaine du site autorisé pour la clé → sinon 401 / 403.
2. **Contrôle du widget** (*Sécurité › Contrôle du widget*) : la configuration (`/api/v1/config`) renvoie un jeton signé `vt` (HMAC avec `APP_SECRET`, valable 24 h) que le widget renvoie dans chaque appel. Mode **observation** par défaut (appels comptés en mémoire, aucun refus) ; mode **blocage** : appel sans jeton valable → 403 `not_widget`.
3. **IP jamais limitées** : dispensées des contrôles suivants (plages acceptées).
4. **Plage d'IP bloquée** (*Sécurité › IP & plages bloquées*, ex. `203.0.113.0/24`, paramètre commun `ip_block_ranges`, contrôlé sans lecture en base) ou **IP bloquée** (manuellement ou automatiquement) → réponse 403.
5. **User-agent de robot ou vide** (curl, python, scrapy, navigateur « headless »…) → réponse 403. La liste se modifie dans *Sécurité › Robots & limites*.
6. **Seuils par IP** : 90 requêtes par minute, 1 500 par heure, et 15 fois la même requête par minute (valeurs par défaut) → réponse 429. Le widget affiche alors « patientez ».
7. **Blocage automatique** : 3 minutes en dépassement sur une heure, ou une rafale supérieure à 5 fois la limite par minute → blocage pendant 60 minutes.

**Fonctionnement :**
- Les compteurs sont en mémoire (APCu ou Redis) : un robot ne provoque **aucune écriture en base** au-delà d'une alerte par minute (*Sécurité › Journal de sécurité*).
- La saisie normale d'un visiteur (une requête toutes les ~180 ms de frappe) reste très en dessous des seuils.
- Si un proxy, un CDN ou un équilibreur de charge est placé devant Apache, renseignez `TRUSTED_PROXIES`. Sinon, tous les visiteurs auront la même IP.
- Les IP de vos bureaux ou d'un outil de supervision peuvent être exemptées : *Sécurité › Robots & limites* › « IP jamais limitées ».
- Un déblocage fait directement en base de données n'est pris en compte qu'au bout de 60 secondes (cache). Le bouton « Débloquer » de l'extranet agit immédiatement.
- **Accès à l'extranet** (*Sécurité › Accès à l'extranet*) : liste d'IP ou de plages autorisées (vide = aucune restriction). Enregistrement refusé si votre adresse actuelle n'y est pas. Secours : `php bin/console security:admin-access-reset` ou `ADMIN_IP_BYPASS=1` dans `.env`.
- La **configuration du widget** passe aussi par les blocages, les robots et une limite de vitesse à part : une IP bloquée n'obtient plus de jeton.
- **Visiteur bloqué** (*Sécurité › Robots & limites*) : message modifiable à la place des résultats (par défaut, texte « blocked » du widget) ou widget retiré au profit de la recherche du site (1 h au plus, puis nouvel essai).
- **Connexions à l'extranet refusées** (jeton faux, trop d'essais, IP non autorisée) notées dans le *Journal de sécurité* ; résumé sécurité sur le **Tableau de bord**.
- Le blocage par pays n'est pas encore disponible (voir l'aide, *Sécurité*).

## 10. Journaux de recherche et RGPD

- **Contenu enregistré** : chaque recherche « finale » (pas chaque lettre tapée : « pa », « pal », « palm » sont marquées comme intermédiaires), avec les filtres, le nombre de résultats, le temps de réponse, le user-agent et les clics.
- **Adresse IP** : jamais stockée en clair. On conserve une **empreinte** (HMAC avec `APP_SECRET`) pour compter et bloquer, et une **IP tronquée** (`203.0.113.x`) pour l'affichage. Aucun cookie.
- **Conservation** : 90 jours par défaut (Paramètres), purge automatique chaque nuit (`logs:purge`). Volume, place en base et purge manuelle : Paramètres › **Données enregistrées**.
- **Carrousels** : statistiques en totaux quotidiens (par carrousel et par produit), sans donnée personnelle. L'historique des carrousels personnalisés reste dans le navigateur du visiteur, seulement avec son consentement (réglable), et n'est jamais enregistré par DeepFind (voir section 8).
- **Supervision** (Temps réel & charge) : compteurs par minute sans donnée personnelle (6 jours) ; visiteurs actifs repérés par l'empreinte du jour de la mesure d'audience, sans IP, effacée après 15 minutes.
- **Popins** : statistiques en totaux quotidiens, sans donnée personnelle. Le choix « ne plus afficher pendant N jours » est gardé dans le navigateur du visiteur (`localStorage` / `sessionStorage`), sans identifiant, et n'est jamais envoyé au serveur.
- **Mesure d'audience** (Analyse › Audience) : aucun cookie ni stockage sur l'appareil, aucune IP enregistrée ; empreinte valable une journée (clé secrète du jour détruite à la fin de la journée), puis seuls des totaux quotidiens sont gardés. Désactivable entièrement ou par type de mesure.
- **À faire valider** par votre référent RGPD / DPO : durée de conservation, mention dans la politique de confidentialité du site, et l'absence de consentement pour la mesure d'audience (méthode conçue pour entrer dans l'exemption de la CNIL pour la mesure d'audience, à confirmer) et pour la mémorisation de la fermeture des popins (choix exprimé par le visiteur, à confirmer également). Ce README ne constitue pas un avis juridique.

## 11. Commandes

```bash
php bin/console help
```

| Commande | Rôle |
|---|---|
| *(option commune)* `--project=CODE` | Projet concerné (par défaut le premier) ; `import:run --all` sans `--project` traite les flux actifs de tous les projets |
| `check` | Vérifie PHP, extensions, base, Meilisearch, droits |
| `install` | Crée ou met à jour les tables (sans risque si relancée) et les sources par défaut |
| `admin:token` | Génère `ADMIN_TOKEN` et `APP_SECRET` |
| `key:create --name=… --origins=example.com --langs=fr` | Crée une clé publique |
| `schedule:run [--work]` | **À lancer chaque minute par cron** : déclenche les imports planifiés dans l'extranet (`--work` : les exécute aussi, sans Supervisor) et transforme la mesure d'audience des jours passés en totaux quotidiens |
| `import:run --all` ou `--source=CODE`, `--type=full\|delta` | Import immédiat en ligne de commande |
| `queue:work [--once]` | Traite les imports demandés depuis l'extranet |
| `scores:refresh [--lang=fr]` | Recalcule les scores métier (poids, boosts, clics) sans relire les flux |
| `rules:sync` | Renvoie les synonymes au moteur |
| `rules:import --lang=fr --synonyms=… --rules=… --redirects=… [--replace]` | Import CSV en ligne de commande |
| `logs:purge` | Purge des journaux |
| `security:admin-access-reset` | Secours : supprime la restriction d'IP de l'extranet (Sécurité › Accès à l'extranet) |

## 12. Tests

Les tests utilisent une **base MySQL de test dédiée**, dont toutes les tables sont supprimées à chaque lancement : n'utilisez **jamais** la base de production. Ils utilisent aussi un **faux Meilisearch** (`tests/fake-meili.php`), qui imite l'API avec une recherche simplifiée.

```sql
CREATE DATABASE deepfind_test CHARACTER SET utf8mb4;
CREATE USER 'df_test'@'localhost' IDENTIFIED BY 'df_test_pw';
GRANT ALL ON deepfind_test.* TO 'df_test'@'localhost';
```

```bash
bash tests/run.sh
```

Ce script lance environ 190 tests unitaires et d'intégration : mapping, regroupement parents/enfants, XML tronqué ou malveillant, API, filtres, règles, SKU, origine, robots, projets, layers, filtres et tris du widget, désactivation automatique, aperçu. Il échoue si un avertissement PHP apparaît dans le journal du serveur web.

**Test dans le navigateur (facultatif, nécessite Node.js et Playwright)**

Lancez d'abord `tests/run.sh`. Ensuite, dans deux terminaux, démarrez le faux Meilisearch et le serveur web de développement :

```bash
FAKE_MEILI_DIR=tests/_tmp/meili php -S 127.0.0.1:7799 tests/fake-meili.php
```

```bash
DEEPFIND_ENV_FILE=$PWD/tests/_tmp/.env php -d apc.enable_cli=1 -S 127.0.0.1:8080 -t public public/index.php
```

Dans un troisième terminal, démarrez le worker des imports (le test lance un import manuel et suit son avancement) :

```bash
DEEPFIND_ENV_FILE=$PWD/tests/_tmp/.env php bin/console queue:work --max-time=900 --sleep=1
```

Puis lancez le test du navigateur :

```bash
node tests/e2e.cjs http://localhost:8080 tests/_tmp/screens
```

Il vérifie (environ 90 contrôles) la connexion, toutes les pages, les thèmes, le menu replié, les actions principales, le widget (défilement, filtres, mobile) et prend des captures d'écran.

> Dernière exécution complète : PHP 8.3, MariaDB 10.11, APCu, faux Meilisearch. Le faux Meilisearch ne reproduit pas exactement la pertinence du vrai. Après installation, validez la qualité des résultats sur le serveur de recette avec le vrai Meilisearch et votre catalogue (**Aperçu interne**).

## 13. Dépannage

| Symptôme | Piste |
|---|---|
| Le widget n'affiche rien | Console du navigateur : `invalid_key` (clé), `origin_not_allowed` (ajoutez le domaine dans la clé), `bad_user_agent` / `ip_blocked` (Sécurité › Robots & limites, IP & plages bloquées), `not_widget` (Sécurité › Contrôle du widget en mode blocage : widget trop ancien, mettre à jour `?v=`), `project_disabled` (Projets). Message « Trop de sollicitations depuis votre connexion » : visiteur bloqué par la sécurité (Sécurité › IP & plages bloquées, Journal de sécurité) |
| `engine_unavailable` (503) | `systemctl status meilisearch`, `curl 127.0.0.1:7700/health`, `MEILI_MASTER_KEY` identique des deux côtés |
| Un réglage d'affichage n'apparaît pas sur le site | Délai de 5 minutes au plus ; vérifiez aussi le numéro `?v=` du script (section 4) |
| Import « Bloqué » | Le flux contient beaucoup moins de produits vendables qu'avant (seuil en Paramètres). Vérifiez le flux, ou augmentez temporairement le seuil |
| Import « En attente » qui ne démarre pas | Le worker Supervisor ne tourne pas (`supervisorctl status`), ou la ligne cron `schedule:run --work` est absente |
| Import en échec « HTTP 401 » | Flux protégé par mot de passe : renseignez ou corrigez l'utilisateur et le mot de passe (fiche de la source, **Tester la connexion**) |
| Produits rejetés | Imports › détail : motifs (SKU manquant, prix nul, enfant sans parent…), puis **Tester** le mapping |
| Un produit a disparu des résultats | Aperçu interne avec « Désactivés » : « désactivé manu » (bouton Activer) ou « désactivé auto » (absent du dernier flux complet) |
| Tous les visiteurs bloqués ensemble | Un proxy ou CDN est devant Apache : renseignez `TRUSTED_PROXIES` |
| Un paramètre modifié n'agit pas | Les paramètres sont mis en cache 60 s ; le classement métier demande un recalcul des scores ou un import |

## 14. Limites connues

- **Accès à l'extranet** : un jeton unique, sans comptes utilisateurs ni journal des actions d'administration.
- **Flux delta** : met à jour prix, stock, champs simples et suppressions. Les nouveaux produits, catégories et attributs arrivent à l'import complet ; la réactivation d'un produit désactivé auto aussi.
- **Recherche** : pas de recherche sémantique ou IA, pas de suggestions de requêtes.
- **Statistiques** : recherches, clics et audience (visiteurs, appareils) ; pas encore de suivi des ventes (ajouts au panier, commandes) ni d'envoi d'événements à Google Analytics.
- **Copie entre projets** : n'inclut pas encore les layers, filtres, tris ni les filtres par page. Les popins et les carrousels sont copiés, sans leurs statistiques.
- **Tests** : faits sous PHP 8.3 avec un **faux** Meilisearch. Il faut valider sous PHP 8.5 et le vrai Meilisearch sur le serveur de recette.
- **Module Magento** : aucun module n'est fourni pour générer le flux. Utilisez une extension de flux du marché ou un développement interne qui produit le format décrit ci-dessus.
