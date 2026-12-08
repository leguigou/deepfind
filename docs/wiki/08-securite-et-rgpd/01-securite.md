# Sécurité

## Le menu Sécurité

Tout ce qui protège DeepFind est regroupé dans le menu **Sécurité** de l'extranet. Ces réglages sont **communs à tous les projets**.

> ℹ️ DeepFind ne voit passer que **ses propres appels** : recherche du widget, carrousels, statistiques. Il ne voit pas les pages du site. Bloquer une IP dans DeepFind coupe la recherche DeepFind pour ce visiteur, mais il continue de voir le site. Pour bloquer **tout le site**, c'est l'hébergement ou le CDN du site qu'il faut régler.

À chaque appel de l'API publique, les contrôles se font dans cet ordre, tous en mémoire (aucune écriture en base pour un appel refusé, hors une alerte par minute au plus) :

1. **Clé et provenance** : clé publique active, domaine du site dans les domaines autorisés de la clé (*Paramètres › Clés*).
2. **Contrôle du widget** : jeton du widget présent et valable (selon le mode choisi).
3. **IP jamais limitées** (Robots & limites) : dispensées des contrôles suivants.
4. **Plages d'IP bloquées**, puis **IP bloquées**.
5. **Robots** reconnus par leur user-agent.
6. **Limites de vitesse** par IP, et blocage automatique en cas de dépassements répétés.

La **configuration du widget** (`/api/v1/config`, lue à chaque page du site) passe elle aussi par les contrôles 3 à 6, avec ses propres compteurs de vitesse : une IP ou une plage bloquée n'obtient plus de jeton, et un robot ne peut pas en demander sans limite (au-delà : réponse 429, le widget ne s'active pas et la recherche du site reste utilisable). Le contrôle du widget ne s'y applique pas, puisque c'est elle qui délivre le jeton.

### Ce que voit un visiteur bloqué

Choix dans *Sécurité › Robots & limites*, bloc **« Visiteur bloqué : que voit-il sur le site ? »** (commun à tous les projets). Il concerne les refus de sécurité : IP ou plage bloquée, robot reconnu, appel hors widget refusé.

- **Afficher un message** (par défaut) : la fenêtre DeepFind s'ouvre et affiche, à la place des résultats, le texte « Trop de sollicitations depuis votre connexion : la recherche est momentanément indisponible. Réessayez un peu plus tard. » Le texte se modifie sur la même page ou dans *Paramètres › Variables* (texte du widget « Visiteur bloqué », par projet et par langue). Aucun appel n'est plus envoyé à DeepFind pendant la visite.
- **Retirer le widget** : DeepFind se retire et la **recherche d'origine du site** fonctionne comme sans DeepFind. C'est utile si un vrai client est bloqué par erreur (adresse partagée par un opérateur mobile, plage trop large) : il garde une recherche. Le retrait dure le temps du blocage, 1 h au plus, dans l'onglet du visiteur ; DeepFind fait ensuite un nouvel essai.
- Les ralentissements temporaires (trop de recherches en peu de temps, réponse 429) affichent toujours le texte « patientez quelques secondes », quel que soit ce choix.
- Le visiteur est reconnu dès le chargement de la page (configuration refusée) ou en cours de visite (recherche refusée).

### Robots & limites

L'ancienne page *Catalogues › Robots & blocages*. Elle affiche les limites en cours, les alertes de la période, les IP les plus actives (avec un bouton « Bloquer 24 h ») et les requêtes répétées. Le bloc **« Modifier les limites et les robots refusés »** contient les réglages qui étaient dans *Paramètres* : requêtes par minute et par heure, même requête répétée, rafale, durée du blocage automatique, user-agents refusés, IP jamais limitées (plages acceptées, ex. `203.0.113.0/24`). Détail du fonctionnement : [Anti-robots](../exploitation/anti-robots).

### IP & plages bloquées

- **Bloquer une IP** : `203.0.113.10`, pour 1 h, 24 h, 7 jours, 30 jours ou définitivement, avec un motif.
- **Bloquer une plage** : adresse de début suivie de « / » et de la taille. `/24` = 256 adresses (`203.0.113.0` à `203.0.113.255`), `/16` = 65 536 adresses. IPv6 accepté (`2001:db8::/32`). Une saisie comme `203.0.113.57/24` est ramenée au début de la plage (`203.0.113.0/24`). Tailles acceptées : IPv4 `/8` à `/32`, IPv6 `/16` à `/128`.
- Utile contre les robots qui tournent sur plusieurs adresses d'un même hébergeur. Le tableau des plages indique, pour chacune, le nombre de **requêtes refusées aujourd'hui**.
- Les **IP jamais limitées** restent autorisées même si elles font partie d'une plage bloquée ; un avertissement le signale au moment du blocage. Un autre avertissement prévient si **votre propre adresse** est dans la plage.
- Les plages sont gardées dans un paramètre commun (`ip_block_ranges`), relu depuis le cache des paramètres : leur contrôle ne fait **aucune lecture en base**. Une plage expirée cesse d'agir à l'heure prévue.

### Contrôle du widget

Vérifie que les appels viennent bien du **widget chargé sur le site**, et non d'un robot qui interroge directement la recherche.

- En s'ouvrant, le widget lit sa configuration (`/api/v1/config`). Elle contient un **jeton signé** (`vt`), valable 24 h, calculé avec `APP_SECRET`. Le widget le renvoie dans **chaque appel** : recherche, carrousels, clics, statistiques, popins, notifications.
- **Trois modes** :
  - **Désactivé** : aucun contrôle.
  - **Observation** (par défaut) : les appels sont **comptés** (avec jeton valable, sans jeton, jeton faux ou expiré, sans provenance), **aucun n'est refusé**.
  - **Blocage** : les appels sans jeton valable sont refusés (réponse 403 `not_widget`) et une alerte « Appel hors widget refusé » est notée dans le journal (une par IP et par minute au plus).
- **Comment l'activer sans risque** : laisser le mode **Observation** quelques jours après la mise à jour du widget (`?v=44`), et passer en **Blocage** quand la ligne « Sans jeton » ne vient plus de vrais visiteurs (anciens widgets en cache, outils internes qui appellent l'API). Tester d'abord sur la **recette**.
- Si une configuration gardée en cache par le navigateur est trop ancienne, le widget relit la configuration et refait la recherche une fois : le visiteur ne voit pas d'erreur.
- **Limites** : ce contrôle écarte les robots simples. Un robot élaboré peut imiter le widget (lire la configuration puis réutiliser le jeton) ; il reste soumis aux limites de vitesse et aux blocages d'IP. Rien n'est lu sur l'appareil du visiteur et aucun cookie n'est déposé.
- Les compteurs (aujourd'hui, hier) sont en mémoire (APCu ou Redis) ; ils repartent de zéro si le cache est vidé.

### Accès à l'extranet

Limite l'ouverture de l'extranet (toutes les pages, connexion et aide comprises) à certaines **adresses IP ou plages** : siège, magasins, VPN. **Liste vide = aucune restriction** (réglage par défaut).

- Une IP ou une plage par ligne ; le texte après `#` est un commentaire (`203.0.113.0/24  # siège`).
- **Garde-fou** : l'enregistrement est refusé si votre adresse actuelle n'est pas dans la liste. La page affiche votre adresse et si elle est autorisée.
- Depuis une adresse non autorisée, l'extranet affiche « Accès à l'extranet refusé » avec l'adresse du visiteur.
- **Secours** si l'accès est perdu (changement d'adresse du VPN) : `php bin/console security:admin-access-reset` sur le serveur, ou `ADMIN_IP_BYPASS=1` dans `.env`.
- Derrière un proxy ou un CDN, renseignez `TRUSTED_PROXIES` : sinon tout le monde a l'adresse du proxy.
- Ce réglage ne touche ni le widget ni la recherche du site. Il complète, sans la remplacer, une restriction faite au niveau d'Apache (exemple dans `deploy/apache-vhost.conf`).

#### Durée de connexion

Même page, section **Durée de connexion** (commune à tous les projets) :

- **Rester connecté** : *Non*, 1, 3, 7, **10 jours** (par défaut) ou 30 jours. Durée comptée **à partir de la connexion** : travailler dans l'extranet ne la prolonge pas ; au-delà, il faut ressaisir le jeton. *Non* : aucun cookie « rester connecté », la connexion se ferme à l'inactivité ou à la fermeture du navigateur. Une nouvelle durée s'applique aux **prochaines connexions**.
- **Déconnexion après inactivité** : 1, **2 heures** (par défaut), 4 ou 8 heures sans clic dans l'extranet. S'applique tout de suite. Si la connexion est mémorisée, la session se rouvre seule jusqu'à la fin de la durée « Rester connecté ».
- La page indique jusqu'à quand **ce navigateur** reste connecté.
- **Déconnecter tous les navigateurs** : ferme toutes les connexions (autres postes, téléphones, cookies « rester connecté ») ; ce navigateur reste connecté. À utiliser après le départ d'une personne, la perte d'un poste, ou pour appliquer tout de suite une durée plus courte.
- Si le **jeton** lui-même a pu circuler : changez `ADMIN_TOKEN` dans le fichier `.env` du serveur (toutes les connexions sont coupées, il faut se reconnecter avec le nouveau jeton).

### Journal de sécurité

Alertes des contrôles (trop de requêtes, même requête répétée, user-agent de robot, IP d'une plage bloquée, appel hors widget refusé) et **connexions à l'extranet refusées** (jeton faux, connexion bloquée après 5 essais en 15 minutes, extranet ouvert depuis une IP non autorisée), filtrables par période (24 h, 7 jours, 30 jours) et par motif, et blocages d'IP de la période (manuels et automatiques, en cours ou terminés). Les IP sont masquées ; l'empreinte permet de suivre une même IP. Les alertes sont supprimées avec les journaux, après la durée de conservation.

La page montre aussi :

- le **total des requêtes refusées** et un graphique par jour (par heure sur 24 h) ; un clic sur une carte de motif filtre la liste ;
- **Qui sont-ils ?** : les robots regroupés d'après le nom annoncé par le navigateur (Meta, Google, Bing, OpenAI, outils SEO, scripts…), avec le **mot détecté** qui a fait refuser la requête (ex. `crawl`, `bot`) ;
- **Depuis quel site ?** : le site d'où partait la requête, quand le navigateur l'indique (enregistré à partir de cette version) ;
- dans la liste, un clic sur l'IP affiche toutes ses lignes, un clic sur le user-agent l'affiche en entier.

Des robots apparaissent même avant la mise en production : dès qu'une page charge le widget (site de recette compris) ou qu'un lien est partagé, les robots d'exploration passent. C'est attendu. Si un vrai visiteur est refusé à tort, retirez le mot en cause dans **Robots & limites**.

### Résumé sur le Tableau de bord

Le **Tableau de bord** affiche une ligne « Sécurité » : IP et plages bloquées, alertes robots des dernières 24 h, mode du contrôle du widget avec la part d'appels sans jeton valable du jour, connexions à l'extranet refusées en 24 h. Chaque carte ouvre la page correspondante. Messages affichés en haut du tableau de bord :

- **5 connexions refusées ou plus en 24 h** : avertissement (quelqu'un essaie peut-être d'entrer) ;
- contrôle du widget en **observation**, au moins 200 appels dans la journée et 98 % ou plus avec un jeton valable : suggestion de passer en **blocage** ;
- contrôle du widget en **blocage** avec 20 % ou plus d'appels refusés : avertissement (le site charge peut-être un widget trop ancien).

### Blocage par pays

Pas encore disponible. Deux pistes légères ont été étudiées : lire le pays fourni par le CDN (en-tête `CF-IPCountry` chez Cloudflare), ou un fichier local de géolocalisation mis à jour chaque mois. Aucune ne demande d'envoyer les IP à un service extérieur. À valider avec le service juridique (règlement européen sur le géoblocage) et le DPO avant mise en place.

## Règles appliquées partout

- **Marge et score interne** jamais exposés par l'API publique (liste blanche `SearchService::PUBLIC_FIELDS`, vérifiée par un test).
- **Import complet** sans risque pour la recherche en ligne (index temporaire, contrôle de baisse, bascule).
- **Anti-robots** sans écriture en base par requête (compteurs en mémoire).
- **Adresses IP** jamais stockées en clair (empreinte HMAC avec `APP_SECRET`, IP tronquée pour l'affichage). Exceptions volontaires, saisies à la main dans l'extranet : les plages bloquées et les adresses autorisées sur l'extranet (adresses d'entreprise ou d'hébergeurs).
- **Extranet** : jeton CSRF sur chaque envoi de formulaire, sortie échappée, politique de sécurité (CSP) sans JavaScript en ligne ; pages interdites en cadre (sauf l'aperçu direct, dans l'extranet seulement).
- **Widget** : éléments créés avec `textContent` ; adresses limitées à http(s) ; HTML des bannières et popins nettoyé à l'enregistrement (`HtmlSanitizer`) puis refiltré par le widget ; modèles de carte et liens validés.
- **Secrets** (`.env`, clés Meilisearch, jeton d'administration) jamais dans le dépôt, les journaux ou les réponses.
- **Aide (wiki)** : réservée aux personnes connectées ; le Markdown est converti sans accepter de HTML ; une adresse n'ouvre qu'un fichier trouvé dans `docs/wiki/`.

## Connexion à l'extranet

Un **jeton unique** (`ADMIN_TOKEN`), sans comptes utilisateurs. Conseillé : limiter l'extranet au réseau de l'entreprise ou au VPN, avec **Sécurité › Accès à l'extranet** ou dans Apache (exemple dans `deploy/apache-vhost.conf`).
