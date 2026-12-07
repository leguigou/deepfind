<?php

declare(strict_types=1);

namespace DeepFind;

/**
 * Interrupteurs d'urgence (Paramètres › Interrupteurs) : chaque fonction visible sur le site se coupe seule, sans toucher
 * aux autres ni à leur réglage (bannières, carrousels… restent prêts à repartir). Propres au projet.
 * Couper tout le projet : Paramètres › Projets (interrupteur du projet).
 * Effet : configuration du widget relue à chaque page (navigateur : 60 s de cache, donc 1 minute au plus pour un visiteur déjà sur le site),
 * et API qui ne répond plus pour la fonction coupée.
 */
final class Features
{
    /** clé => [titre, effet quand c'est coupé] */
    public const LIST = [
        'search' => ['Moteur de recherche', 'La barre de recherche du site reprend son fonctionnement d\'origine (autocomplétion et page de résultats du site). Le clic dans le champ vide et les bannières de recherche disparaissent avec.'],
        'search_banners' => ['Bannières de recherche', 'Plus de bannière dans les résultats de recherche ; la recherche continue.'],
        'labels' => ['Libellés produits', 'Plus de libellé (« Promo », « Exclu web »…) sur les cartes produits.'],
        'site_banners' => ['Bannières du site', 'Plus aucune bannière insérée dans les pages du site.'],
        'carousels' => ['Carrousels', 'Plus aucun carrousel sur les pages du site (fiche produit, panier, accueil…).'],
        'popins' => ['Popins', 'Plus aucune popin.'],
        'push' => ['Invitation aux notifications', 'Plus d\'invitation à s\'abonner sur le site. Les envois se gèrent à part (Recommandations › Envoi de notifications).'],
    ];

    public static function on(string $feature): bool
    {
        return Project::isActive() && Settings::get('feature_' . $feature) !== '0';
    }

    public static function set(string $feature, bool $on): void
    {
        if (isset(self::LIST[$feature])) {
            Settings::set('feature_' . $feature, $on ? '1' : '0');
            CacheVersion::bump();
        }
    }

    /** @return list<string> fonctions coupées */
    public static function off(): array
    {
        return array_values(array_filter(array_keys(self::LIST), static fn ($f) => Settings::get('feature_' . $f) === '0'));
    }
}
