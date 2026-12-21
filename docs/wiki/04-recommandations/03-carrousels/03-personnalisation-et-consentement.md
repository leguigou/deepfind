# Personnalisation et consentement

Les carrousels **personnalisés** (« vus récemment », « vous aimerez aussi ») utilisent l'historique du visiteur.

## Où est l'historique ?

- Dans le **navigateur du visiteur** (`localStorage`, clé `df-hist:<clé>:<langue>`) : 20 produits au plus, **30 jours par défaut** (réglable de 1 à 90 jours, voir ci-dessous), sans identifiant.
- Alimenté par les produits cliqués dans la recherche et les carrousels, et par les fiches produit qui affichent un carrousel (produit reconnu par l'adresse ou le SKU).
- Envoyé avec la demande des carrousels de la page uniquement pour choisir les produits (réponse non mise en cache) ; **jamais enregistré** par DeepFind.

## Réglage du consentement

En bas de *Recommandations › Carrousels* :

| Réglage | Effet |
|---|---|
| Après consentement (par défaut) | Rien n'est gardé tant que le site n'a pas transmis l'accord du visiteur |
| À la journée, prolongé avec consentement | **Sans accord** : produits vus aujourd'hui gardés **en mémoire sur le serveur** sous l'empreinte du jour (rien sur l'appareil, 20 produits, oubliés au changement de clé du jour). **Avec accord** : historique dans le navigateur, pendant la durée réglée. Quand le visiteur accepte en cours de journée, les produits déjà vus sont recopiés dans son navigateur ; s'il retire son accord, son historique navigateur est effacé et il repasse à la journée |
| Toujours | Historique gardé sans demander (seulement si votre analyse RGPD le permet) |
| Jamais | Les carrousels personnalisés affichent leur sélection automatique |

**Durée de l'historique dans le navigateur** (même encadré) : de 1 à 90 jours, 30 par défaut. Un produit vu il y a plus longtemps n'est plus utilisé ni gardé. Raccourcir la durée s'applique aussi aux historiques déjà gardés ; l'allonger ne fait pas revenir les produits déjà oubliés. Pris en compte sur le site sous quelques minutes.

## Brancher le bandeau cookies

**Sans code (recommandé)** : dans *Paramètres › Mesure d'audience › Consentement*, indiquez le cookie du bandeau (Cabesto / Axeptio : `axeptio_cookies`, lecture « Liste de services », service `DeepFind`). Le widget le relit à chaque page, au clic sur le bandeau (événement d'Axeptio, ou changement de cookie dans Chrome et Edge) et toutes les 3 s tant que le visiteur n'a pas répondu. L'accord pour DeepFind = le service `DeepFind` coché. Voir [Audience](../../analyse/audience).

**Par code**, si le bandeau ne pose pas de cookie lisible :

```js
// le visiteur accepte la finalité « personnalisation »
window.DeepFind && DeepFind.consent(true);
// il refuse ou retire son accord : l'historique est effacé
window.DeepFind && DeepFind.consent(false);
// avant le chargement du widget (bandeau chargé en premier)
window.deepfindConsent = true;
```

> ⚠️ À faire valider par le DPO (finalité « personnalisation » dans le bandeau cookies). Ce document n'est pas un avis juridique.
