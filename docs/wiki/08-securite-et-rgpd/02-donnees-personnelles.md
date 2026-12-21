# Données personnelles (RGPD)

| Fonction | Données | Où | Durée |
|---|---|---|---|
| Journal des recherches | recherche, empreinte IP, IP tronquée, navigateur | base DeepFind | réglable (Paramètres) |
| Alertes e-mail | adresse e-mail et nom des destinataires (salariés) ; journal des envois (sans adresse) | base DeepFind | jusqu'à suppression ; journal 90 jours |
| Mesure d'audience | empreinte du jour (sans IP ; avec l'empreinte enrichie : langue et résolution d'écran mélangées à l'empreinte, jamais enregistrées telles quelles), puis totaux | base DeepFind | 1 jour, puis totaux anonymes |
| Parcours d'achat | paniers et commandes (montants) par empreinte du jour, puis totaux ; termes masqués | base DeepFind | 1 jour, puis totaux (termes et produits : durée des journaux) |
| Provenance (ciblage) | canal et UTM de la page d'arrivée, sous l'empreinte du jour | mémoire du serveur (jamais en base) | 30 h au plus |
| Recommandations, CA par emplacement | paires de produits achetés / regardés ensemble, emplacement du dernier clic (mémoire), totaux par jour | base DeepFind (totaux), mémoire (par visiteur) | 90 jours (paires), journaux (emplacements), 30 h (mémoire) |
| Panier (recommandations) | SKU et total du panier, envoyés avec la demande des carrousels | non enregistré | — |
| Notifications (désactivées par défaut) | adresse d'envoi et clés publiques fournies par le navigateur de l'abonné, appareil, provenance ; « plus tard » mémorisé dans le navigateur | base DeepFind ; navigateur du visiteur | jusqu'au désabonnement ou à l'expiration (supprimé au premier envoi refusé) |
| Parcours (désactivé par défaut) | chronologie d'une journée par empreinte du jour : pages, recherches masquées, clics, panier, commande | base DeepFind | 24 h après le dernier événement |
| Supervision (temps réel) | compteurs, empreinte du jour des visiteurs actifs | base DeepFind | 15 min (visiteurs), 6 jours (compteurs) |
| Popins | fermeture mémorisée | navigateur du visiteur | N jours (réglage) |
| Carrousels personnalisés | 20 derniers produits vus | navigateur du visiteur (consentement) ; réglage « à la journée » : mémoire du serveur sous l'empreinte du jour, pour tous les visiteurs | 30 jours par défaut, réglable de 1 à 90 (navigateur) ; jusqu'au changement de clé du jour (serveur) |
| Réponse au bandeau cookies | statut global (accepté, partiel, refusé, sans réponse), sans détail par service, lu dans le cookie du bandeau | base DeepFind (empreinte du jour, parcours), puis totaux | 1 jour, puis totaux |
| Statistiques popins / bannières du site / carrousels | totaux par jour | base DeepFind | 6 jours à 90 jours selon la page |

> ⚠️ À faire valider par le DPO : durées de conservation, mention dans la politique de confidentialité, exemption de consentement pour la mesure d'audience et la mémorisation des popins, parcours individuels et attribution du chiffre d'affaires (avant activation), finalité « personnalisation » pour les carrousels, et personnalisation « à la journée » appliquée aussi aux visiteurs qui ont refusé les cookies. Ce document n'est pas un avis juridique.
