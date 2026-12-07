# Alertes e-mail

**Sécurité › Alertes e-mail** : les adresses prévenues par e-mail quand un événement important se produit. La liste et les seuils sont **communs à tous les projets** ; l'e-mail indique le projet et la source concernés.

## Événements

| Événement | Quand | Seuil par défaut |
|---|---|---|
| **Import en échec ou bloqué** | Flux injoignable, fichier invalide, ou import bloqué par le garde-fou « Bloquer l'import si le catalogue baisse de plus de … % » (Paramètres › Imports du catalogue). Le catalogue en ligne n'a pas changé. Le motif est dans l'e-mail. | toujours |
| **Produits désactivés par un import** | Part des produits en ligne devenus indisponibles : absents d'un flux complet (gardés comme non vendables), supprimés ou passés hors stock dans un flux delta. | 10 % |
| **Baisse du nombre de produits** | Après un import complet, le nombre de produits vendables baisse par rapport à l'import précédent (mais reste sous le seuil qui bloque l'import). | 10 % |
| **Sécurité** | Sur la dernière heure : requêtes bloquées (robots, IP bloquées, appels hors widget) ou connexions refusées à l'extranet (jeton faux, trop de tentatives, IP non autorisée). Vérifié toutes les 5 minutes. | 500 requêtes / h, 10 connexions / h |

- Un seuil à **0** désactive l'alerte.
- **Délai de répit** (60 min par défaut) : la même alerte (même événement, même source) n'est pas renvoyée avant ce délai, pour ne pas recevoir un e-mail à chaque delta.
- Les articles de blog ne déclenchent que l'alerte « Import en échec ou bloqué ».

## Destinataires

- **+ Nouveau destinataire** / **Modifier** ouvrent une fenêtre :
  - en haut, l'interrupteur **Alertes activées** : désactivé, l'adresse est mise en pause sans être supprimée ;
  - adresse, nom (facultatif) ;
  - **Format de l'e-mail** : **HTML** (par défaut : en-tête DeepFind, couleur selon la gravité, tableau des chiffres, bouton vers la bonne page de l'extranet, avec une version texte de secours) ou **Texte brut** (pour une messagerie qui bloque le HTML ou un outil qui lit les alertes) ;
  - les événements à recevoir (« Prévenir pour »).
- Le bouton **Tester** d'un destinataire envoie l'e-mail de test dans le format choisi ; une adresse saisie dans « Tester l'envoi » le reçoit en HTML.
- **Tester l'envoi** (en haut de la page) : saisissez n'importe quelle adresse et cliquez sur **Envoyer un e-mail de test**, sans l'ajouter à la liste. En cas d'échec, la raison s'affiche (serveur injoignable, identifiant refusé…).
- **Tester** sur une ligne envoie un e-mail de test à ce destinataire : à faire après chaque ajout (vérifiez aussi les courriers indésirables).
- Préférez une adresse d'équipe (ex. e-commerce@…) à des adresses personnelles : moins de mises à jour quand quelqu'un change de poste. Les adresses saisies sont des données personnelles : ne gardez que les personnes concernées.
- **Dernières alertes** : date, événement, objet, nombre de destinataires et résultat (envoyée, échec avec le motif, non renvoyée pendant le répit). Journal gardé 90 jours.

## Réglage de l'envoi (administrateur du serveur)

Les e-mails partent par un serveur SMTP, réglé dans le fichier `.env` du serveur (le mot de passe n'est jamais stocké en base ni affiché dans l'extranet) :

```
SMTP_HOST=smtp.office365.com
SMTP_PORT=587
SMTP_SECURE=tls        # tls (STARTTLS, port 587) | ssl (port 465) | none
SMTP_USER=alertes@exemple.fr
SMTP_PASS=…
SMTP_FROM=alertes@exemple.fr
SMTP_FROM_NAME=DeepFind
```

- Demandez un **compte d'envoi dédié** au service informatique (pas une boîte personnelle).
- Tant que `SMTP_HOST` et `SMTP_FROM` sont vides, la page l'indique et aucune alerte ne part.
- Les alertes sécurité ont besoin de la tâche planifiée `php bin/console schedule:run` chaque minute (déjà utilisée pour les imports planifiés).
- Testez d'abord sur le projet de recette, avec une adresse de test.
