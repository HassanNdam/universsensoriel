<?php

/**
 * Sécurité : rien de public ne donne l'identifiant de connexion d'un compte, et XML-RPC est coupé.
 *
 * Le nom public des comptes est réglé par la mise à jour nom-public-2026-12 (app/mises-a-jour.php) :
 * « Univers Sensoriel » dans les articles, le flux RSS et les données Yoast, à la place de l'identifiant.
 */

namespace App;

// Liste des comptes de l'API REST (/wp-json/wp/v2/users) : seulement pour une personne connectée (éditeur de blocs).
add_filter('rest_endpoints', function (array $routes): array {
    if (! is_user_logged_in()) {
        foreach (array_keys($routes) as $route) {
            if (str_starts_with($route, '/wp/v2/users')) {
                unset($routes[$route]);
            }
        }
    }

    return $routes;
});

// Aperçu d'une page partagée (oEmbed) : sans nom ni adresse d'auteur.
add_filter('oembed_response_data', function (array $donnees): array {
    unset($donnees['author_name'], $donnees['author_url']);

    return $donnees;
});

// XML-RPC (ancienne interface de publication à distance, cible des essais de mots de passe) : coupé.
add_filter('xmlrpc_enabled', '__return_false');
add_filter('xmlrpc_methods', fn () => []);
add_filter('wp_headers', function (array $entetes): array {
    unset($entetes['X-Pingback']);

    return $entetes;
});
