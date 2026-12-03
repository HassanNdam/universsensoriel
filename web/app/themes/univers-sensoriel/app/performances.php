<?php

/**
 * Affichage plus rapide sur mobile (PageSpeed, 03/12/2026) : rien ne doit retarder le dessin de la page.
 *
 * - Scripts : tous en fin de page sur le site (jQuery, WooCommerce, TranslatePress…), jQuery Migrate retiré
 *   (WordPress le garde pour de vieilles extensions, aucune ici n'en a besoin). Le script du thème (module) est déjà
 *   différé par nature.
 * - Styles des extensions qui ne servent pas au premier écran (bandeau des cookies, sélecteur de langue de
 *   TranslatePress, formulaires) : chargés sans bloquer l'affichage.
 * L'administration, la connexion et l'aperçu de l'éditeur ne sont pas concernés.
 */

namespace App;

/** Styles chargés sans bloquer : identifiants WordPress (ou début d'identifiant, « forminator-… »). */
const STYLES_DIFFERES = ['cmplz-general', 'cmplz-banner-', 'trp-language-switcher', 'forminator-', 'buttons'];

function performances_actives(): bool
{
    return ! is_admin() && ! wp_doing_ajax() && ! (defined('REST_REQUEST') && REST_REQUEST) && ($GLOBALS['pagenow'] ?? '') !== 'wp-login.php';
}

// Tous les scripts en fin de page, jQuery sans jQuery Migrate. Priorité haute : après l'enregistrement par les extensions.
add_action('wp_enqueue_scripts', function () {
    if (! performances_actives()) {
        return;
    }
    $scripts = wp_scripts();
    if (isset($scripts->registered['jquery'])) {
        $scripts->registered['jquery']->deps = array_values(array_diff($scripts->registered['jquery']->deps, ['jquery-migrate']));
    }
    foreach (array_keys($scripts->registered) as $script) {
        $scripts->add_data($script, 'group', 1);
    }
}, 9999);

// Styles secondaires : media="print" le temps du chargement, puis « all » (sans JavaScript : <noscript>).
add_filter('style_loader_tag', function ($balise, $style) {
    if (! performances_actives() || ! array_filter(STYLES_DIFFERES, fn ($debut) => str_starts_with($style, $debut))) {
        return $balise;
    }
    $differee = preg_replace("/media=(['\"])all\\1/", 'media="print" onload="this.media=\'all\'"', $balise, 1, $remplacements);

    return $remplacements ? $differee . '<noscript>' . trim($balise) . '</noscript>' . "\n" : $balise;
}, 10, 2);


/**
 * Blocs Gutenberg de WooCommerce (une centaine) : WooCommerce les enregistre à chaque page, ce qui coûte près d'une
 * demi-seconde de serveur. Seuls le panier, la commande et le compte en contiennent (le reste du site est dessiné par
 * le thème) : ailleurs, l'enregistrement est sauté. Filet de sécurité : un contenu qui contiendrait quand même un bloc
 * WooCommerce les fait enregistrer avant d'être affiché (comme WooCommerce le fait déjà pour les descriptions).
 */
function blocs_woocommerce_inutiles(): bool
{
    $adresse = (string) ($_SERVER['REQUEST_URI'] ?? '');

    return performances_actives() && ! wp_doing_cron() && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET'
        && ! isset($_GET['wc-ajax']) && ! isset($_GET['rest_route'])
        && ! preg_match('#/(wp-json|panier|commande|mon-compte|cart|checkout|my-account)(/|\?|$)#', $adresse);
}

add_action('init', function () {
    if (! blocs_woocommerce_inutiles() || ! class_exists(\Automattic\WooCommerce\Blocks\Package::class)) {
        return;
    }
    $controleur = \Automattic\WooCommerce\Blocks\Package::container()->get(\Automattic\WooCommerce\Blocks\BlockTypesController::class);
    remove_action('init', [$controleur, 'register_blocks']);
    add_filter('the_content', function ($contenu) use ($controleur) {
        if (is_string($contenu) && str_contains($contenu, '<!-- wp:woocommerce/') && ! $controleur->register_blocks_has_run()) {
            $controleur->register_blocks();
        }

        return $contenu;
    }, 1);
}, 9);
