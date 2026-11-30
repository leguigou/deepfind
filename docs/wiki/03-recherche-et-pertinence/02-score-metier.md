# Score métier

*Optimisations › Score métier* : à pertinence proche, quels produits montrer d'abord. Les mots trouvés et l'ordre des champs se règlent dans [Pertinence de la recherche](pertinence-et-classement).

En haut de la page, le même encadré **« Comment un produit est classé »** met en évidence les étapes réglées ici. **Enregistrer** n'enregistre que les réglages de cette page.

1. **Ce que vous voulez mettre en avant** : un poids par critère (0 pour l'ignorer) : en stock, rentabilité, popularité (ventes 30 jours du flux), **clics dans la recherche sur 30 jours**, nouveauté, boosts.
   - **Recalcul** : à chaque import, **chaque nuit à 4 h 30** (interrupteur), ou tout de suite avec **« Enregistrer et recalculer les scores »**. Ce recalcul relit les produits indexés, sans retélécharger les flux, et se suit dans **Imports**.
2. **Importance du score métier face à la pertinence** : *faible* (il ne départage que des produits aussi pertinents, recommandé), *moyenne* ou *forte*. Interrupteur **Ruptures en fin de liste**.

| Réglage | Quand il s'applique |
|---|---|
| Poids des critères, références (ventes et clics « max. », durée « Nouveau ») | au **prochain recalcul des scores** : chaque nuit si l'interrupteur est activé, au prochain import, ou bouton **« Enregistrer et recalculer les scores »** ; un bandeau signale des poids modifiés pas encore recalculés |
| Importance face à la pertinence, ruptures en fin de liste | **immédiatement** (règles de classement du moteur) |

Pour pousser des produits précis plutôt que des critères, utilisez les [règles de boost](regles-de-boost) ou la mise en avant d'une [campagne](../recommandations/campagnes).
