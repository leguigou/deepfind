<?php

declare(strict_types=1);

namespace DeepFind\Rules;

use DeepFind\Db;
use DeepFind\Security\HtmlSanitizer;

/**
 * Gabarits de popin (Recommandations › Popins › Gabarits) : contenus HTML prêts à l'emploi, insérés dans l'éditeur d'une popin.
 * - gabarits fournis (BUILTIN, clé « b:<nom> ») : dans le code, non modifiables (on peut les dupliquer) ;
 * - gabarits enregistrés (table popin_templates, clé numérique) : par projet, communs à toutes les langues.
 * Le HTML est nettoyé comme celui des popins (HtmlSanitizer) ; textes et images d'exemple à remplacer.
 */
final class PopinTemplates
{
    public const GROUPS = ['two' => 'Deux colonnes', 'one' => 'Contenu unique', 'saved' => 'Mes gabarits'];

    /** @var array<string, array{name: string, group: string, description: string, max_width: int, min_height: int, html: string}> */
    public const BUILTIN = [
        'promo2' => [
            'name' => 'Code promo · image à gauche', 'group' => 'two', 'max_width' => 760, 'min_height' => 0,
            'description' => 'Visuel et accroche à gauche ; titre, texte, bouton « Afficher le code promo » et bouton vers une page à droite.',
            'html' => '<div class="df-pp2">'
                . '<div class="df-pp2-media" style="background-color: #0b2545;"><div class="df-pp2-over">'
                . '<span class="df-pp2-tag" style="background: #e4003a;">Dernier jour</span>'
                . '<p class="df-pp2-big">-15 % sur une sélection</p>'
                . '<p class="df-pp2-sub">L\'offre se termine ce soir à minuit</p></div></div>'
                . '<div class="df-pp2-body">'
                . '<p class="df-pp2-kicker">Sélection du moment</p>'
                . '<h3 class="df-pp2-title">Titre de votre offre</h3>'
                . '<p class="df-pp2-text">Une phrase qui donne envie : le bénéfice principal, pour qui, jusqu\'à quand.</p>'
                . '<div class="df-pp2-code"><span class="df-pp2-code-label">Votre code promo</span>'
                . '<button class="df-code-btn" data-df-code="CODE15" type="button">Afficher le code promo</button></div>'
                . '<p class="df-pp2-cta-wrap"><a class="df-btn df-pp2-cta" href="https://www.example.com/" style="background: #e4003a;">J\'en profite</a></p>'
                . '<p class="df-pp2-legal">Offre valable jusqu\'au JJ/MM inclus sur la sélection, dans la limite des stocks. Non cumulable.</p>'
                . '</div></div>',
        ],
        'promo2r' => [
            'name' => 'Code promo · image à droite', 'group' => 'two', 'max_width' => 760, 'min_height' => 0,
            'description' => 'Le même modèle, colonnes inversées : textes et code promo à gauche, visuel à droite (au-dessus sur mobile).',
            'html' => '<div class="df-pp2 df-pp2-rev">'
                . '<div class="df-pp2-media" style="background-color: #1b4332;"><div class="df-pp2-over">'
                . '<span class="df-pp2-tag" style="background: #f59e0b;">Offre de bienvenue</span>'
                . '<p class="df-pp2-big">-10 % sur votre première commande</p>'
                . '<p class="df-pp2-sub">Dès 50 € d\'achat</p></div></div>'
                . '<div class="df-pp2-body">'
                . '<p class="df-pp2-kicker">Bienvenue</p>'
                . '<h3 class="df-pp2-title">Profitez de votre code</h3>'
                . '<p class="df-pp2-text">Un avantage réservé aux nouveaux clients, à utiliser lors du paiement.</p>'
                . '<div class="df-pp2-code"><span class="df-pp2-code-label">Votre code promo</span>'
                . '<button class="df-code-btn" data-df-code="BIENVENUE10" type="button">Afficher le code promo</button></div>'
                . '<p class="df-pp2-cta-wrap"><a class="df-btn df-pp2-cta" href="https://www.example.com/" style="background: #1b4332;">Je commande</a></p>'
                . '<p class="df-pp2-legal">Code valable une fois par client jusqu\'au JJ/MM inclus. Non cumulable.</p>'
                . '</div></div>',
        ],
        'product2' => [
            'name' => 'Mise en avant produit · recherche', 'group' => 'two', 'max_width' => 760, 'min_height' => 0,
            'description' => 'Photo du produit à gauche (cliquez sur le fond pour la choisir) ; à droite, un bouton qui ferme la popin et lance la recherche.',
            'html' => '<div class="df-pp2">'
                . '<div class="df-pp2-media df-pp2-fit" style="background-color: #e8eef6;"><div class="df-pp2-over">'
                . '<span class="df-pp2-tag" style="background: #1069f9;">Nouveauté</span>'
                . '<p class="df-pp2-big">Nom du produit</p></div></div>'
                . '<div class="df-pp2-body">'
                . '<p class="df-pp2-kicker">Coup de cœur</p>'
                . '<h3 class="df-pp2-title">La nouvelle collection est arrivée</h3>'
                . '<p class="df-pp2-text">Deux ou trois atouts du produit : matière, usage, ce qui le rend unique.</p>'
                . '<p class="df-pp2-cta-wrap"><a class="df-btn df-pp2-cta" href="#" data-df-search="nouveautés" style="background: #1069f9;">Voir les nouveautés</a></p>'
                . '<p class="df-pp2-legal">Le bouton ouvre la recherche du site avec les mots choisis et ferme la popin.</p>'
                . '</div></div>',
        ],
        'promo1' => [
            'name' => 'Code promo · contenu unique', 'group' => 'one', 'max_width' => 480, 'min_height' => 0,
            'description' => 'Une seule colonne centrée : accroche, titre, bouton « Afficher le code promo » et bouton vers une page.',
            'html' => '<div class="df-pp1">'
                . '<span class="df-pp1-tag" style="background: #e4003a;">Ventes flash</span>'
                . '<h3 class="df-pp1-title">-20 % pendant 48 h</h3>'
                . '<p class="df-pp1-text">Sur toute une sélection d\'articles, avec le code ci-dessous.</p>'
                . '<div class="df-pp1-code"><span class="df-pp1-code-label">Votre code promo</span>'
                . '<button class="df-code-btn" data-df-code="FLASH20" type="button">Afficher le code promo</button></div>'
                . '<p class="df-pp1-cta-wrap"><a class="df-btn df-pp1-cta" href="https://www.example.com/" style="background: #e4003a;">J\'en profite</a></p>'
                . '<p class="df-pp1-legal">Offre valable jusqu\'au JJ/MM inclus, dans la limite des stocks.</p>'
                . '</div>',
        ],
        'product1' => [
            'name' => 'Mise en avant produit · contenu unique', 'group' => 'one', 'max_width' => 480, 'min_height' => 0,
            'description' => 'Une seule colonne : accroche, titre, texte et un bouton qui ferme la popin et lance la recherche.',
            'html' => '<div class="df-pp1">'
                . '<span class="df-pp1-tag" style="background: #1069f9;">Nouveauté</span>'
                . '<h3 class="df-pp1-title">Découvrez notre sélection</h3>'
                . '<p class="df-pp1-text">Deux ou trois atouts de la sélection : ce qui la rend unique, pour qui, à quel prix.</p>'
                . '<p class="df-pp1-cta-wrap"><a class="df-btn df-pp1-cta" href="#" data-df-search="nouveautés" style="background: #1069f9;">Voir la sélection</a></p>'
                . '</div>',
        ],
        'search1' => [
            'name' => 'Recherches par mots-clés', 'group' => 'one', 'max_width' => 520, 'min_height' => 0,
            'description' => 'Une seule colonne : des boutons de recherche rapide (mots-clés), chacun ferme la popin et ouvre la recherche.',
            'html' => '<div class="df-pp1">'
                . '<p class="df-pp1-kicker">Idées du moment</p>'
                . '<h3 class="df-pp1-title">Que recherchez-vous ?</h3>'
                . '<p class="df-pp1-text">Accédez directement aux rayons les plus demandés.</p>'
                . '<p class="df-pp1-chips">'
                . '<a class="df-btn df-pp1-chip" href="#" data-df-search="promotions">Promotions</a> '
                . '<a class="df-btn df-pp1-chip" href="#" data-df-search="nouveautés">Nouveautés</a> '
                . '<a class="df-btn df-pp1-chip" href="#" data-df-search="meilleures ventes">Meilleures ventes</a> '
                . '<a class="df-btn df-pp1-chip" href="#" data-df-search="idées cadeaux">Idées cadeaux</a>'
                . '</p></div>',
        ],
        'flash2r' => [
            'name' => 'Vente flash · image à droite', 'group' => 'two', 'max_width' => 760, 'min_height' => 0,
            'description' => 'Compte à rebours mis en avant : textes, code promo et bouton de recherche à gauche, visuel à droite.',
            'html' => '<div class="df-pp2 df-pp2-rev">'
                . '<div class="df-pp2-media" style="background-color: #7f1d1d;"><div class="df-pp2-over">'
                . '<span class="df-pp2-tag" style="background: #facc15; color: #1f2937;">Vente flash</span>'
                . '<p class="df-pp2-big">Jusqu\'à -30 %</p>'
                . '<p class="df-pp2-sub">Pendant 24 h seulement</p></div></div>'
                . '<div class="df-pp2-body">'
                . '<p class="df-pp2-kicker">Aujourd\'hui uniquement</p>'
                . '<h3 class="df-pp2-title">Les prix chutent, faites vite</h3>'
                . '<p class="df-pp2-text">Une sélection d\'articles à prix réduit, jusqu\'à minuit ou épuisement des stocks.</p>'
                . '<div class="df-pp2-code"><span class="df-pp2-code-label">Code supplémentaire</span>'
                . '<button class="df-code-btn" data-df-code="FLASH24" type="button">Afficher le code promo</button></div>'
                . '<p class="df-pp2-cta-wrap"><a class="df-btn df-pp2-cta" href="#" data-df-search="vente flash" style="background: #b91c1c;">Voir la vente flash</a></p>'
                . '<p class="df-pp2-legal">Offre valable le JJ/MM jusqu\'à minuit, sur les articles signalés, dans la limite des stocks.</p>'
                . '</div></div>',
        ],
        'sale2' => [
            'name' => 'Soldes · rayons en un clic', 'group' => 'two', 'max_width' => 760, 'min_height' => 0,
            'description' => 'Visuel « Soldes » à gauche ; à droite, un bouton de recherche principal et des boutons par rayon.',
            'html' => '<div class="df-pp2">'
                . '<div class="df-pp2-media" style="background-color: #111827;"><div class="df-pp2-over">'
                . '<span class="df-pp2-tag" style="background: #e4003a;">Soldes</span>'
                . '<p class="df-pp2-big">Jusqu\'à -50 %</p>'
                . '<p class="df-pp2-sub">Nouvelle démarque</p></div></div>'
                . '<div class="df-pp2-body">'
                . '<p class="df-pp2-kicker">Les soldes continuent</p>'
                . '<h3 class="df-pp2-title">Trouvez vos bonnes affaires</h3>'
                . '<p class="df-pp2-text">Parcourez les rayons soldés ou toute la sélection d\'un seul clic.</p>'
                . '<p class="df-pp1-chips">'
                . '<a class="df-btn df-pp1-chip" href="#" data-df-search="soldes maison">Maison</a> '
                . '<a class="df-btn df-pp1-chip" href="#" data-df-search="soldes jardin">Jardin</a> '
                . '<a class="df-btn df-pp1-chip" href="#" data-df-search="soldes décoration">Décoration</a>'
                . '</p>'
                . '<p class="df-pp2-cta-wrap"><a class="df-btn df-pp2-cta" href="#" data-df-search="soldes" style="background: #e4003a;">Tous les articles soldés</a></p>'
                . '<p class="df-pp2-legal">Soldes du JJ/MM au JJ/MM, sur les articles signalés, dans la limite des stocks.</p>'
                . '</div></div>',
        ],
        'guide2' => [
            'name' => 'Conseils · guide d\'achat', 'group' => 'two', 'max_width' => 760, 'min_height' => 0,
            'description' => 'Photo à gauche ; à droite, trois conseils en liste à coches, un bouton vers la page du guide et un lien de recherche.',
            'html' => '<div class="df-pp2">'
                . '<div class="df-pp2-media df-pp2-fit" style="background-color: #ecfdf5;"><div class="df-pp2-over">'
                . '<span class="df-pp2-tag" style="background: #047857;">Nos conseils</span></div></div>'
                . '<div class="df-pp2-body">'
                . '<p class="df-pp2-kicker">Guide d\'achat</p>'
                . '<h3 class="df-pp2-title">Bien choisir votre produit</h3>'
                . '<ul class="df-pp-checks"><li>Premier critère à vérifier</li><li>Deuxième critère, selon l\'usage</li><li>Le bon entretien pour le garder longtemps</li></ul>'
                . '<p class="df-pp2-cta-wrap"><a class="df-btn df-pp2-cta" href="https://www.example.com/" style="background: #047857;">Lire le guide</a></p>'
                . '<p class="df-pp2-legal">Ou <a class="df-pp-link" href="#" data-df-search="produit">voir directement les produits</a></p>'
                . '</div></div>',
        ],
        'shipping1' => [
            'name' => 'Livraison offerte · contenu unique', 'group' => 'one', 'max_width' => 480, 'min_height' => 0,
            'description' => 'Une seule colonne : seuil de livraison offerte, trois avantages en liste à coches et un bouton vers une page.',
            'html' => '<div class="df-pp1">'
                . '<span class="df-pp1-tag" style="background: #1069f9;">Livraison offerte</span>'
                . '<h3 class="df-pp1-title">Livraison gratuite dès 49 €</h3>'
                . '<p class="df-pp1-text">Profitez-en sur toute votre commande, sans code à saisir.</p>'
                . '<ul class="df-pp-checks"><li>Livraison à domicile ou en point relais</li><li>Suivi de colis par e-mail</li><li>Retours possibles en magasin</li></ul>'
                . '<p class="df-pp1-cta-wrap"><a class="df-btn df-pp1-cta" href="https://www.example.com/" style="background: #1069f9;">Je commande</a></p>'
                . '<p class="df-pp1-legal">Offre valable en France métropolitaine jusqu\'au JJ/MM inclus. Conditions sur le site.</p>'
                . '</div>',
        ],
        'store1' => [
            'name' => 'Retrait en magasin · contenu unique', 'group' => 'one', 'max_width' => 480, 'min_height' => 0,
            'description' => 'Une seule colonne : le service de retrait gratuit en magasin, ses avantages et un bouton vers la page des magasins.',
            'html' => '<div class="df-pp1">'
                . '<p class="df-pp1-kicker">Service gratuit</p>'
                . '<h3 class="df-pp1-title">Commandez en ligne, retirez en magasin</h3>'
                . '<p class="df-pp1-text">Votre commande vous attend dans le magasin de votre choix.</p>'
                . '<ul class="df-pp-checks"><li>Retrait gratuit</li><li>Prête en quelques heures (délai à préciser)</li><li>Conseils de l\'équipe sur place</li></ul>'
                . '<p class="df-pp1-cta-wrap"><a class="df-btn df-pp1-cta" href="https://www.example.com/" style="background: #0f766e;">Trouver mon magasin</a></p>'
                . '<p class="df-pp1-legal">Selon disponibilité des articles dans le magasin choisi.</p>'
                . '</div>',
        ],
        'welcome1' => [
            'name' => 'Bienvenue · code et rayons', 'group' => 'one', 'max_width' => 520, 'min_height' => 0,
            'description' => 'Une seule colonne : message de bienvenue, bouton « Afficher le code promo » et boutons de recherche par rayon.',
            'html' => '<div class="df-pp1">'
                . '<span class="df-pp1-tag" style="background: #7c3aed;">Bienvenue</span>'
                . '<h3 class="df-pp1-title">Ravi de vous voir ici</h3>'
                . '<p class="df-pp1-text">Un petit cadeau pour votre première visite, et nos rayons les plus appréciés.</p>'
                . '<div class="df-pp1-code"><span class="df-pp1-code-label">Votre code de bienvenue</span>'
                . '<button class="df-code-btn" data-df-code="HELLO10" type="button">Afficher le code promo</button></div>'
                . '<p class="df-pp1-chips">'
                . '<a class="df-btn df-pp1-chip" href="#" data-df-search="nouveautés">Nouveautés</a> '
                . '<a class="df-btn df-pp1-chip" href="#" data-df-search="meilleures ventes">Meilleures ventes</a> '
                . '<a class="df-btn df-pp1-chip" href="#" data-df-search="promotions">Promotions</a>'
                . '</p>'
                . '<p class="df-pp1-legal">Code valable une fois par client jusqu\'au JJ/MM inclus. Non cumulable.</p>'
                . '</div>',
        ],
        'exit2' => [
            'name' => 'Sortie du site · code promo', 'group' => 'two', 'max_width' => 760, 'min_height' => 0,
            'description' => 'À utiliser avec le déclenchement « à la sortie du site » : visuel « Attendez ! » à gauche, code promo et bouton pour continuer les achats à droite.',
            'html' => '<div class="df-pp2">'
                . '<div class="df-pp2-media" style="background-color: #312e81;"><div class="df-pp2-over">'
                . '<span class="df-pp2-tag" style="background: #f59e0b; color: #1f2937;">Attendez !</span>'
                . '<p class="df-pp2-big">-10 % avant de partir</p>'
                . '<p class="df-pp2-sub">Votre code vous attend</p></div></div>'
                . '<div class="df-pp2-body">'
                . '<p class="df-pp2-kicker">Vous partez déjà ?</p>'
                . '<h3 class="df-pp2-title">Un petit cadeau pour revenir</h3>'
                . '<p class="df-pp2-text">Utilisez ce code sur votre commande, aujourd\'hui ou lors de votre prochaine visite.</p>'
                . '<div class="df-pp2-code"><span class="df-pp2-code-label">Votre code promo</span>'
                . '<button class="df-code-btn" data-df-code="RESTEZ10" type="button">Afficher le code promo</button></div>'
                . '<p class="df-pp2-cta-wrap"><a class="df-btn df-pp2-cta" href="#" data-df-search="meilleures ventes" style="background: #4338ca;">Je continue mes achats</a></p>'
                . '<p class="df-pp2-legal">Code valable une fois par client jusqu\'au JJ/MM inclus, dès XX € d\'achat. Non cumulable.</p>'
                . '</div></div>',
        ],
        'cart2' => [
            'name' => 'Page panier · code et livraison', 'group' => 'two', 'max_width' => 760, 'min_height' => 0,
            'description' => 'À cibler sur la page panier : avantages en liste à coches et code promo à gauche, visuel à droite ; le bouton ferme simplement la popin pour finaliser la commande.',
            'html' => '<div class="df-pp2 df-pp2-rev">'
                . '<div class="df-pp2-media" style="background-color: #064e3b;"><div class="df-pp2-over">'
                . '<span class="df-pp2-tag" style="background: #22c55e; color: #052e16;">Votre panier</span>'
                . '<p class="df-pp2-big">-5 % sur votre commande</p>'
                . '<p class="df-pp2-sub">Avec le code ci-contre</p></div></div>'
                . '<div class="df-pp2-body">'
                . '<p class="df-pp2-kicker">Dernière étape</p>'
                . '<h3 class="df-pp2-title">Finalisez votre commande</h3>'
                . '<ul class="df-pp-checks"><li>Livraison offerte dès XX €</li><li>Retrait gratuit en magasin</li><li>Paiement sécurisé</li></ul>'
                . '<div class="df-pp2-code"><span class="df-pp2-code-label">À saisir dans votre panier</span>'
                . '<button class="df-code-btn" data-df-code="PANIER5" type="button">Afficher le code promo</button></div>'
                . '<p class="df-pp2-legal">Code valable jusqu\'au JJ/MM inclus, une fois par client. Non cumulable.</p>'
                . '</div></div>',
        ],
        'exit1' => [
            'name' => 'Sortie du site · contenu unique', 'group' => 'one', 'max_width' => 460, 'min_height' => 0,
            'description' => 'À utiliser avec le déclenchement « à la sortie du site » : une colonne courte avec un code promo pour retenir le visiteur.',
            'html' => '<div class="df-pp1">'
                . '<span class="df-pp1-tag" style="background: #4338ca;">Avant de partir</span>'
                . '<h3 class="df-pp1-title">-10 % sur votre commande</h3>'
                . '<p class="df-pp1-text">Revenez quand vous voulez : votre code reste valable quelques jours.</p>'
                . '<div class="df-pp1-code"><span class="df-pp1-code-label">Votre code promo</span>'
                . '<button class="df-code-btn" data-df-code="RESTEZ10" type="button">Afficher le code promo</button></div>'
                . '<p class="df-pp1-cta-wrap"><a class="df-btn df-pp1-cta" href="#" data-df-search="promotions" style="background: #4338ca;">Voir les promotions</a></p>'
                . '<p class="df-pp1-legal">Code valable une fois par client jusqu\'au JJ/MM inclus. Non cumulable.</p>'
                . '</div>',
        ],
        'cart1' => [
            'name' => 'Page panier · produits à ajouter', 'group' => 'one', 'max_width' => 520, 'min_height' => 0,
            'description' => 'À cibler sur la page panier : seuil de livraison offerte et boutons de recherche vers de petits articles à ajouter.',
            'html' => '<div class="df-pp1">'
                . '<p class="df-pp1-kicker">Livraison offerte</p>'
                . '<h3 class="df-pp1-title">Plus que quelques euros pour la livraison gratuite</h3>'
                . '<p class="df-pp1-text">Livraison offerte dès XX € d\'achat : complétez votre panier avec un petit indispensable.</p>'
                . '<p class="df-pp1-chips">'
                . '<a class="df-btn df-pp1-chip" href="#" data-df-search="petits prix">Petits prix</a> '
                . '<a class="df-btn df-pp1-chip" href="#" data-df-search="accessoires">Accessoires</a> '
                . '<a class="df-btn df-pp1-chip" href="#" data-df-search="entretien">Entretien</a>'
                . '</p>'
                . '<p class="df-pp1-legal">Offre valable en France métropolitaine. Conditions sur le site.</p>'
                . '</div>',
        ],
        'pcard1' => [
            'name' => 'Produit · fiche avec prix', 'group' => 'one', 'max_width' => 440, 'min_height' => 0,
            'description' => 'Fiche d\'un produit du catalogue : photo, marque, nom, prix (et prix barré), stock et note, remplis avec les données du dernier import. Saisissez la référence en bas.',
            'html' => '<div class="df-pp1"><div class="df-pf">'
                . '<p class="df-pp1-kicker">Notre sélection</p>'
                . '<div class="df-pf-media"><img class="df-pf-img" src="/widget/df-product.svg" alt="Photo du produit"><span class="df-pf-discount">-20%</span></div>'
                . '<p class="df-pf-brand">Marque</p>'
                . '<h3 class="df-pf-name">Nom du produit</h3>'
                . '<p class="df-pf-prices"><span class="df-pf-price">39,90 €</span> <span class="df-pf-old">49,90 €</span></p>'
                . '<p class="df-pf-meta"><span class="df-pf-stock">En stock</span> <span class="df-pf-rating">★ 4,5 / 5 (12)</span></p>'
                . '<p class="df-pp1-cta-wrap"><a class="df-btn df-pp1-cta df-pf-link" href="#" style="background: #1069f9;">Voir le produit</a></p>'
                . '<p class="df-pf-ref df-pf-sku">VOTRE-REF</p>'
                . '</div></div>',
        ],
        'ppromo1' => [
            'name' => 'Produit en promotion · code promo', 'group' => 'one', 'max_width' => 480, 'min_height' => 0,
            'description' => 'Un produit du catalogue avec son prix à jour et sa remise, plus un bouton « Afficher le code promo ». Saisissez la référence en bas.',
            'html' => '<div class="df-pp1"><div class="df-pf">'
                . '<span class="df-pp1-tag" style="background: #e4003a;">Offre spéciale</span>'
                . '<div class="df-pf-media"><img class="df-pf-img" src="/widget/df-product.svg" alt="Photo du produit"><span class="df-pf-discount">-20%</span></div>'
                . '<h3 class="df-pf-name">Nom du produit</h3>'
                . '<p class="df-pf-prices"><span class="df-pf-price">39,90 €</span> <span class="df-pf-old">49,90 €</span></p>'
                . '<div class="df-pp1-code"><span class="df-pp1-code-label">Encore moins cher avec le code</span>'
                . '<button class="df-code-btn" data-df-code="PRODUIT10" type="button">Afficher le code promo</button></div>'
                . '<p class="df-pp1-cta-wrap"><a class="df-btn df-pp1-cta df-pf-link" href="#" style="background: #e4003a;">J\'en profite</a></p>'
                . '<p class="df-pp1-legal">Code valable jusqu\'au JJ/MM inclus sur ce produit. Non cumulable.</p>'
                . '<p class="df-pf-ref df-pf-sku">VOTRE-REF</p>'
                . '</div></div>',
        ],
        'pcompact1' => [
            'name' => 'Produit · format compact', 'group' => 'one', 'max_width' => 420, 'min_height' => 0,
            'description' => 'Petit encart (idéal en bas d\'écran) : photo à gauche ; nom, prix à jour et bouton à droite. Saisissez la référence en bas.',
            'html' => '<div class="df-pp1"><div class="df-pf df-pf-row">'
                . '<div class="df-pf-media"><img class="df-pf-img" src="/widget/df-product.svg" alt="Photo du produit"></div>'
                . '<div><p class="df-pf-brand">Marque</p>'
                . '<h3 class="df-pf-name">Nom du produit</h3>'
                . '<p class="df-pf-prices"><span class="df-pf-price">39,90 €</span> <span class="df-pf-old">49,90 €</span></p>'
                . '<p class="df-pp1-cta-wrap"><a class="df-btn df-pp1-cta df-pf-link" href="#" style="background: #111827;">Voir le produit</a></p>'
                . '<p class="df-pf-ref df-pf-sku">VOTRE-REF</p></div>'
                . '</div></div>',
        ],
        'pnew1' => [
            'name' => 'Nouveauté produit · avis clients', 'group' => 'one', 'max_width' => 460, 'min_height' => 0,
            'description' => 'Un produit mis en avant avec sa note et ses avis, son prix et son stock à jour, un bouton vers sa page et un lien de recherche. Saisissez la référence en bas.',
            'html' => '<div class="df-pp1"><div class="df-pf">'
                . '<p class="df-pp1-kicker">Vous allez l\'adorer</p>'
                . '<div class="df-pf-media"><img class="df-pf-img" src="/widget/df-product.svg" alt="Photo du produit"><span class="df-pf-new">Nouveau</span></div>'
                . '<p class="df-pf-brand">Marque</p>'
                . '<h3 class="df-pf-name">Nom du produit</h3>'
                . '<p class="df-pf-meta"><span class="df-pf-rating">★ 4,5 / 5 (12)</span> <span class="df-pf-stock">En stock</span></p>'
                . '<p class="df-pf-prices"><span class="df-pf-price">39,90 €</span> <span class="df-pf-old">49,90 €</span></p>'
                . '<p class="df-pp1-cta-wrap"><a class="df-btn df-pp1-cta df-pf-link" href="#" style="background: #7c3aed;">Découvrir</a></p>'
                . '<p class="df-pp1-legal">Ou <a class="df-pp-link" href="#" data-df-search="nouveautés">voir toutes les nouveautés</a></p>'
                . '<p class="df-pf-ref df-pf-sku">VOTRE-REF</p>'
                . '</div></div>',
        ],
    ];

    /** Gabarits enregistrés du projet, par nom. @return list<array> */
    public static function saved(): array
    {
        return array_map([self::class, 'decode'], Db::all('SELECT * FROM popin_templates WHERE project_id = ? ORDER BY name, id', [\DeepFind\Project::id()]));
    }

    public static function find(int $id): ?array
    {
        $r = Db::one('SELECT * FROM popin_templates WHERE id = ? AND project_id = ?', [$id, \DeepFind\Project::id()]);
        return $r === null ? null : self::decode($r);
    }

    private static function decode(array $r): array
    {
        return [
            'key' => (string) $r['id'], 'id' => (int) $r['id'], 'name' => (string) $r['name'], 'group' => 'saved', 'description' => '',
            'html' => (string) $r['html'], 'max_width' => (int) $r['max_width'], 'min_height' => (int) $r['min_height'],
            'updated_at' => (string) $r['updated_at'], 'builtin' => false,
        ];
    }

    /** Un gabarit fourni (« b:promo2 » ou « promo2 ») ou enregistré (« 12 »). */
    public static function get(string $key): ?array
    {
        $b = str_starts_with($key, 'b:') ? substr($key, 2) : $key;
        if (isset(self::BUILTIN[$b])) {
            return ['key' => 'b:' . $b, 'id' => 0, 'builtin' => true, 'updated_at' => ''] + self::BUILTIN[$b];
        }
        return ctype_digit($key) ? self::find((int) $key) : null;
    }

    /** Tous les gabarits (fournis puis enregistrés), pour l'éditeur et la page des gabarits. @return list<array> */
    public static function all(): array
    {
        $out = [];
        foreach (array_keys(self::BUILTIN) as $k) {
            $out[] = self::get($k);
        }
        return array_merge($out, self::saved());
    }

    /**
     * Contrôle d'un gabarit saisi (nom, HTML nettoyé, dimensions).
     * @return array{0: ?array, 1: list<string>} [gabarit propre ou null, erreurs]
     */
    public static function sanitize(array $in): array
    {
        $errors = [];
        $name = trim(preg_replace('/\s+/u', ' ', (string) ($in['name'] ?? '')) ?? '');
        if ($name === '') {
            $errors[] = 'Donnez un nom au gabarit.';
        }
        $html = HtmlSanitizer::clean((string) ($in['html'] ?? ''));
        if ($html === '') {
            $errors[] = 'Le gabarit est vide : rédigez son contenu.';
        }
        if ($errors !== []) {
            return [null, $errors];
        }
        return [[
            'name' => mb_substr($name, 0, 190, 'UTF-8'), 'html' => $html,
            'max_width' => max(280, min(1200, (int) ($in['max_width'] ?? 600) ?: 600)),
            'min_height' => max(0, min(1200, (int) ($in['min_height'] ?? 0))),
        ], []];
    }

    /** Enregistre (création, ou modification si $id existe) ; renvoie l'identifiant. */
    public static function save(array $t, ?int $id): int
    {
        $pid = \DeepFind\Project::id();
        $now = date('Y-m-d H:i:s');
        $row = ['name' => $t['name'], 'html' => $t['html'], 'max_width' => $t['max_width'], 'min_height' => $t['min_height'], 'updated_at' => $now];
        if ($id !== null && self::find($id) !== null) {
            Db::update('popin_templates', $row, 'id = ? AND project_id = ?', [$id, $pid]);
            return $id;
        }
        return Db::insert('popin_templates', $row + ['project_id' => $pid, 'created_at' => $now]);
    }

    /** Identifiant du gabarit enregistré portant ce nom (casse ignorée), sinon null. */
    public static function idByName(string $name): ?int
    {
        $id = Db::value('SELECT id FROM popin_templates WHERE project_id = ? AND LOWER(name) = LOWER(?) ORDER BY id LIMIT 1', [\DeepFind\Project::id(), trim($name)]);
        return $id === null ? null : (int) $id;
    }

    public static function delete(int $id): bool
    {
        return Db::exec('DELETE FROM popin_templates WHERE id = ? AND project_id = ?', [$id, \DeepFind\Project::id()]) > 0;
    }

    /** Nom libre pour une copie : « Nom (copie) », « Nom (copie 2) »… */
    public static function copyName(string $name): string
    {
        $base = mb_substr($name, 0, 170, 'UTF-8') . ' (copie';
        for ($i = 1; $i < 100; $i++) {
            $n = $base . ($i > 1 ? ' ' . $i : '') . ')';
            if (self::idByName($n) === null) {
                return $n;
            }
        }
        return $base . ' ' . date('His') . ')';
    }
}
