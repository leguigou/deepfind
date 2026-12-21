# Audience

> 💡 Indicateurs de vente (conversion, chiffre d'affaires, paniers abandonnés, recherches qui rapportent) : voir [Parcours d'achat](parcours-d-achat). Chronologie par visiteur : [Parcours](parcours).

**Analyse › Audience** suit l'évolution, jour après jour, de l'usage du site et du moteur de recherche, sans aucune information personnelle :
- **Visiteurs par jour** (moyenne des journées complètes ; la journée en cours, incomplète, est indiquée à part), **part des visiteurs qui cherchent** (les autres naviguent sans chercher), **recherches par visiteur** (1, 2 ou 3, 4 et plus), **part qui clique sur un résultat**, **pages vues par visiteur**.
- Répartition **mobile / tablette / ordinateur** (d'après la taille de l'écran indiquée par le widget, sinon le navigateur).
- Courbe quotidienne (journées complètes ; survol ou flèches du clavier pour le détail), tableau jour par jour, export CSV ; périodes **Aujourd'hui** (journée en cours, sans courbe), 7 jours, 30 jours, 90 jours, 12 mois, ou **Personnalisé** (dates de début et de fin, 2 ans au plus). Le dernier bouton choisi est gardé pour vos prochaines visites de la page.
- **Chiffres faussés : visiteurs confondus** (bandeau rouge) : la plupart des visites arrivent par un proxy, un CDN ou un équilibreur de charge non déclaré. Tous les visiteurs ont alors la même adresse : ceux qui ont le même navigateur sont comptés comme un seul (peu de visiteurs, beaucoup trop de recherches par visiteur), et l'anti-robots peut les bloquer ensemble. L'équipe technique doit renseigner `TRUSTED_PROXIES` dans le `.env` du serveur (voir [Anti-robots](../exploitation/anti-robots)). Les chiffres déjà enregistrés ne sont pas corrigés.

**Comment c'est mesuré**
- Le widget envoie un petit signal « page vue » (`POST /api/v1/visit`) sur les pages choisies. Les recherches et les clics sont comptés pendant la recherche, sans requête en plus. Pendant la frappe, « pal », « palm », « palme » comptent pour une seule recherche.
- Un visiteur est reconnu **pendant une journée seulement**, par une empreinte calculée sur le serveur (adresse IP et navigateur, mélangés à une clé secrète **changée chaque jour**). Rien n'est stocké sur l'appareil du visiteur (ni cookie, ni stockage local), l'adresse IP n'est jamais enregistrée.
- **Empreinte enrichie** (Paramètres › Mesure d'audience, désactivée par défaut) : ajoute à l'empreinte la **langue du navigateur** et la **résolution de l'écran** (petit côté en premier, une rotation ne change rien), lues par le widget et jointes à ses appels. Moins de visiteurs confondus derrière une même adresse (bureau, famille) ; toujours pour la journée seulement, rien n'est stocké sur l'appareil ni enregistré tel quel. Le jour de l'activation, un visiteur déjà compté peut l'être une deuxième fois. Widget `?v=69`.
- Chaque nuit (planificateur `schedule:run`), la journée écoulée est transformée en **totaux** ; les empreintes et la clé du jour sont alors **supprimées** : il devient impossible de suivre quelqu'un d'un jour à l'autre. Seuls les totaux quotidiens sont conservés.
- Rien n'est envoyé depuis la page **Démo du widget** ni pendant un aperçu (favori « Tester DeepFind »).

**Réglages** (menu *Paramètres › Mesure d'audience*), pour limiter la sollicitation du serveur si besoin :
- interrupteur général, puis un interrupteur par mesure : **pages vues** (la seule qui ajoute des requêtes : une par page mesurée), **recherches**, **clics** ;
- **pages qui envoient le signal** : toutes, la page d'accueil uniquement (`/` ou la racine d'une langue, ex. `/fr`), ou des **pages choisies** : adresses qui commencent par l'un des chemins indiqués (`/fr/plongee` couvre `/fr/plongee.html` et `/fr/plongee/palmes.html`), avec ou sans la page d'accueil.
- Moins de pages mesurées = moins de requêtes, mais les visiteurs qui ne passent pas par ces pages ne sont comptés que s'ils cherchent : la part de visiteurs qui cherchent est alors surestimée (la page le signale).
- Nécessite le widget `?v=22` ou plus récent et la tâche planifiée `schedule:run`.

## Journée de mesure

Une journée de mesure va d'une heure réglable (**4 h** par défaut, heure de Paris) à la même heure le lendemain, et porte la date de son début : une visite à 1 h du matin compte avec la soirée de la veille. La clé du jour change à cette heure, puis la journée écoulée est transformée en totaux et sa clé détruite.

- Réglage : *Paramètres › Mesure d'audience › Heure de changement de la clé du jour*. Commun à tous les projets.
- Un changement s'applique à la **bascule suivante** (jamais en cours de journée) : la journée concernée est plus courte ou plus longue, mais aucun visiteur n'est compté deux fois. La page indique le changement programmé.
- Technique : `Audience::measureDay()` (date de l'instant moins l'heure de changement, fuseau `APP_TIMEZONE`), réglages globaux `audience_day_hour`, `audience_day_hour_next`, `audience_day_hour_at`.

## Réponses au bandeau cookies (consentement)

*Paramètres › Mesure d'audience › Consentement (bandeau cookies du site)* : le widget lit le cookie du bandeau et envoie la **réponse globale** du visiteur, sans aucun détail service par service.

| Réglage | Cabesto (Axeptio) | Autres bandeaux |
|---|---|---|
| Nom du cookie | `axeptio_cookies` | ex. `cookieyes-consent`, `didomi_token`… |
| Lecture | **Liste de services (JSON)** : chaque service à vrai ou faux | **Le cookie existe**, **égale à** ou **contient** un texte |
| Service qui vaut l'accord pour DeepFind | `DeepFind` | — (accord = « accepté ») |
| Clés ignorées | `$$` (informations techniques d'Axeptio) | — |

| Réponse | Liste de services | Cookie simple |
|---|---|---|
| **Accepté** | tous les services à vrai | cookie présent / texte trouvé |
| **Partiel** | certains à vrai, d'autres à faux (tous les services comptent) | — |
| **Refusé** | tous à faux | texte non trouvé |
| **Sans réponse** | pas de cookie, ou choix pas validé (`$$completed` faux) | pas de cookie |

- Le cookie est lu à chaque page, au clic sur le bandeau (événement d'Axeptio, changement de cookie dans Chrome et Edge) et toutes les 3 s tant que le visiteur n'a pas répondu (10 min au plus). À la toute première page, Axeptio se charge **après** DeepFind : le visiteur est d'abord « sans réponse », puis sa réponse est envoyée dès qu'il clique.
- Compté : la **dernière réponse** de chaque visiteur dans la journée (bloc « Réponses au bandeau cookies », export CSV), et un badge sur son [parcours](parcours). Rien d'autre n'est gardé.
- L'accord pour DeepFind sert aussi aux [carrousels personnalisés](../recommandations/carrousels/personnalisation-et-consentement) (historique dans le navigateur, ou à la journée côté serveur).
- Nom du cookie vide : rien n'est mesuré. Widget `?v=71` et `php bin/console install` (nouvelles colonnes).
