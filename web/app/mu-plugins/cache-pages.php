<?php

/**
 * Plugin Name: Cache de pages
 * Description: Garde une copie des pages vues par les visiteurs sans panier ni compte, une par pays, servie par app/advanced-cache.php sans démarrer WordPress. Vidée à chaque modification (produit, stock, page, réglage, menu, avis, taux de change) et chaque nuit. Bouton « Vider le cache » dans la barre d'administration.
 */

namespace UniversSensoriel\Cache;

/** Durée de vie d'une copie (au plus tard minuit, heure du site : le bandeau change de jour en jour). */
const DUREE = 8 * HOUR_IN_SECONDS;

/** Réglages qui changent l'affichage des pages : leur modification vide le cache. */
const REGLAGES_AFFICHES = '/^(options_|blogname$|blogdescription$|page_on_front$|show_on_front$|permalink_structure$|sidebars_widgets$|'
    . 'woocommerce_(allowed_countries|specific_allowed_countries|default_country|default_customer_address|currency|price_|permalinks|[a-z]+_page_id)|'
    . 'wc_price_based_country|trp_settings$|wpseo(_titles|_social)?$|us_mises_a_jour$|us_taux_mis_a_jour$)/';

/** Types de contenu non publics dont la modification change quand même les pages. */
const TYPES_AFFICHES = ['product_variation', 'nav_menu_item', 'wp_block', 'forminator_forms'];

function dossier(): string
{
    return WP_CONTENT_DIR . '/cache/us-pages';
}

/** Réglages lus par app/advanced-cache.php. */
function config(): array
{
    $pays = function_exists('WC') && WC()->countries ? array_keys(WC()->countries->get_allowed_countries()) : [];
    $base = function_exists('wc_format_country_state_string')
        ? wc_format_country_state_string(apply_filters('woocommerce_customer_default_location', get_option('woocommerce_default_country', '')))['country']
        : '';
    $maxmind = get_option('woocommerce_maxmind_geolocation_settings', []);

    $exclus = ['/wp/', '/wp-json/', '/app/', '/wp-login', '/xmlrpc'];
    if (function_exists('wc_get_page_id')) {
        // Préfixes des langues de TranslatePress autres que la langue par défaut (ex. « en »).
        $traduction = (array) get_option('trp_settings', []);
        $langues = (array) ($traduction['url-slugs'] ?? []);
        unset($langues[$traduction['default-language'] ?? '']);
        foreach (['cart', 'checkout', 'myaccount'] as $page) {
            $chemin = (string) wp_parse_url((string) get_permalink(wc_get_page_id($page)), PHP_URL_PATH);
            if ($chemin !== '' && $chemin !== '/') {
                $exclus[] = $chemin;
                foreach ($langues as $langue) {
                    $exclus[] = '/' . $langue . $chemin;
                }
            }
        }
    }

    return [
        // Coupé pendant la page d'attente, avec une clé MaxMind (autre base, non lue ici) ou sans WooCommerce.
        'actif' => (! defined('WP_CACHE') || WP_CACHE) && $pays && empty($maxmind['license_key'])
            && ! (function_exists('App\maintenance_active') && \App\maintenance_active()),
        'us_maintenance' => defined('US_MAINTENANCE') && (bool) US_MAINTENANCE,
        'hote' => strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST)),
        'pays_base' => in_array($base, $pays, true) && get_option('woocommerce_default_customer_address') !== '' ? $base : '',
        'geolocalisation' => in_array(get_option('woocommerce_default_customer_address'), ['geolocation', 'geolocation_ajax'], true),
        'pays_vente' => $pays,
        'base_ip' => function_exists('App\base_pays') ? \App\base_pays() : '',
        'lecteur_ip' => WP_PLUGIN_DIR . '/woocommerce/vendor/maxmind-db/reader/src/MaxMind/Db',
        'exclus' => array_values(array_unique($exclus)),
    ];
}

/** Réécrit les réglages s'ils ont changé (et vide alors le cache). */
function mettre_a_jour_config(bool $forcer = false): void
{
    $config = config();
    $empreinte = md5(serialize($config));
    if (! $forcer && get_option('us_cache_empreinte') === $empreinte && is_file(dossier() . '/config.php')) {
        return;
    }
    wp_mkdir_p(dossier());
    if (! is_file(dossier() . '/.htaccess')) {
        file_put_contents(dossier() . '/.htaccess', "Require all denied\n");
    }
    $provisoire = dossier() . '/config.php.' . getmypid() . '.tmp';
    file_put_contents($provisoire, "<?php\n\n// Écrit par mu-plugins/cache-pages.php : ne pas modifier.\nreturn " . var_export($config, true) . ";\n");
    rename($provisoire, dossier() . '/config.php');
    update_option('us_cache_empreinte', $empreinte, true);
    vider();
}

/** Copie à garder ? Renvoie sa date de fin de validité, ou 0. Appelé par app/advanced-cache.php une fois la page finie. */
function fin_de_validite(string $html, string $pays): int
{
    if (http_response_code() !== 200 || (defined('DONOTCACHEPAGE') && DONOTCACHEPAGE) || is_user_logged_in()) {
        return 0;
    }
    foreach (headers_list() as $entete) {
        $entete = strtolower($entete);
        if (str_starts_with($entete, 'set-cookie:') || str_starts_with($entete, 'location:')
            || (str_starts_with($entete, 'content-type:') && ! str_contains($entete, 'text/html'))) {
            return 0;
        }
    }
    if (! did_action('wp') || is_admin() || wp_doing_ajax() || is_feed() || is_search() || is_preview() || is_404() || is_robots() || ! str_contains($html, '</html>')) {
        return 0;
    }
    // Le pays retenu par WooCommerce doit être celui deviné avant WordPress, sinon la copie irait à d'autres visiteurs.
    if (function_exists('WC') && WC()->session && WC()->session->has_session()) {
        return 0;
    }
    $retenu = function_exists('wcpbc_get_woocommerce_country') ? (string) wcpbc_get_woocommerce_country()
        : (function_exists('WC') && WC()->customer ? (string) WC()->customer->get_shipping_country() : '');
    if (strtoupper($retenu) !== strtoupper($pays)) {
        return 0;
    }

    $minuit = (new \DateTimeImmutable('tomorrow', wp_timezone()))->getTimestamp();

    return min(time() + DUREE, $minuit);
}

/** Vide le cache tout de suite (le dossier est renommé, puis effacé). */
function vider(): void
{
    $pages = dossier() . '/pages';
    if (is_dir($pages)) {
        $corbeille = dossier() . '/pages-' . time() . '-' . wp_rand(1000, 9999) . '.vider';
        @rename($pages, $corbeille);
    }
    foreach (glob(dossier() . '/pages-*.vider') ?: [] as $ancien) {
        effacer($ancien);
    }
}

function effacer(string $chemin): void
{
    if (is_file($chemin)) {
        @unlink($chemin);

        return;
    }
    foreach (glob($chemin . '/*') ?: [] as $element) {
        effacer($element);
    }
    @rmdir($chemin);
}

/** Demande de vidage : faite une seule fois, en fin de requête. */
function a_vider(): void
{
    static $prevu = false;
    if (! $prevu) {
        $prevu = true;
        add_action('shutdown', __NAMESPACE__ . '\\vider', 0);
    }
}

/*
|--------------------------------------------------------------------------
| Quand vider
|--------------------------------------------------------------------------
*/

$contenu = function ($id) {
    $type = get_post_type($id);
    if (! $type || wp_is_post_revision($id) || wp_is_post_autosave($id)) {
        return;
    }
    $objet = get_post_type_object($type);
    if (($objet && $objet->public) || in_array($type, TYPES_AFFICHES, true)) {
        a_vider();
    }
};
foreach (['save_post', 'deleted_post', 'trashed_post', 'untrashed_post'] as $crochet) {
    add_action($crochet, $contenu);
}
foreach (['created_term', 'edited_term', 'delete_term', 'wp_update_nav_menu', 'woocommerce_product_set_stock', 'woocommerce_variation_set_stock',
    'woocommerce_product_set_stock_status', 'woocommerce_variation_set_stock_status', 'woocommerce_update_product', 'woocommerce_new_product',
    'transition_comment_status', 'edit_comment', 'deleted_comment', 'after_switch_theme', 'activated_plugin', 'deactivated_plugin',
    'upgrader_process_complete', 'customize_save_after'] as $crochet) {
    add_action($crochet, __NAMESPACE__ . '\\a_vider');
}
add_action('comment_post', function ($id, $approuve) {
    if ($approuve === 1) {
        a_vider();
    }
}, 10, 2);
add_action('acf/save_post', function ($id) {
    if (is_string($id) && str_starts_with($id, 'option')) {
        a_vider();
    }
});
foreach (['updated_option', 'added_option', 'deleted_option'] as $crochet) {
    add_action($crochet, function ($nom) {
        if (preg_match(REGLAGES_AFFICHES, (string) $nom)) {
            a_vider();
        }
    });
}

// Réglages du cache : vérifiés dans l'administration, et dès que la page d'attente du .env ne correspond plus.
add_action('wp_loaded', function () {
    $fichier = dossier() . '/config.php';
    $config = is_file($fichier) ? @include $fichier : null;
    $maintenance = defined('US_MAINTENANCE') && (bool) US_MAINTENANCE;
    if (is_admin() || ! is_array($config) || $config['us_maintenance'] !== $maintenance) {
        mettre_a_jour_config();
    }
});
// Après un enregistrement de réglages (pays de vente, page d'attente…), les réglages du cache sont refaits au chargement suivant.
add_action('acf/save_post', fn () => delete_option('us_cache_empreinte'), 20);

// Ménage de nuit : copies périmées et dossiers en attente d'effacement.
add_action('init', function () {
    if (! wp_next_scheduled('us_cache_menage')) {
        wp_schedule_event(strtotime('tomorrow 03:30') ?: time(), 'daily', 'us_cache_menage');
    }
});
add_action('us_cache_menage', function () {
    foreach (glob(dossier() . '/pages/*.html') ?: [] as $copie) {
        if (@filemtime($copie) <= time()) {
            @unlink($copie);
        }
    }
    foreach (glob(dossier() . '/pages-*.vider') ?: [] as $ancien) {
        effacer($ancien);
    }
});

/*
|--------------------------------------------------------------------------
| Bouton « Vider le cache »
|--------------------------------------------------------------------------
*/

add_action('admin_bar_menu', function (\WP_Admin_Bar $barre) {
    if (! current_user_can('edit_posts')) {
        return;
    }
    $copies = count(glob(dossier() . '/pages/*.html') ?: []);
    $barre->add_node([
        'id' => 'us-cache',
        'title' => 'Vider le cache',
        'href' => wp_nonce_url(admin_url('admin-post.php?action=us_vider_cache'), 'us_vider_cache'),
        'meta' => ['title' => $copies . ' page' . ($copies > 1 ? 's' : '') . ' en cache. Le cache se vide seul à chaque modification.'],
    ]);
}, 100);

add_action('admin_post_us_vider_cache', function () {
    if (! current_user_can('edit_posts') || ! check_admin_referer('us_vider_cache')) {
        wp_die('Action non autorisée.');
    }
    mettre_a_jour_config(true);
    wp_safe_redirect(add_query_arg('us-cache', 'vide', wp_get_referer() ?: admin_url()));
    exit;
});

add_action('admin_notices', function () {
    if (($_GET['us-cache'] ?? '') === 'vide') {
        echo '<div class="notice notice-success is-dismissible"><p>Cache vidé : les pages seront refaites à la prochaine visite.</p></div>';
    }
});

if (defined('WP_CLI') && WP_CLI) {
    \WP_CLI::add_command('us-cache vider', function () {
        mettre_a_jour_config(true);
        \WP_CLI::success('Cache vidé.');
    });
}
