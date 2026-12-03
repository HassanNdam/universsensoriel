<?php

/**
 * Cache de pages d'Univers Sensoriel : partie lue avant WordPress (WP_CACHE vaut true, voir config/application.php).
 *
 * - Un visiteur sans panier, sans compte connecté et sans session reçoit la copie enregistrée de la page, sans que
 *   WordPress ne démarre. Il n'en existe qu'une par adresse et par pays : le pays est deviné comme le fait WooCommerce
 *   (en-tête Cloudflare, puis base DB-IP), pour garder les prix, la devise et le sélecteur « Langue et pays » justes.
 * - Sinon la page est fabriquée normalement ; si elle peut servir à d'autres, elle est enregistrée (mu-plugins/cache-pages.php
 *   décide, vérifie le pays retenu par WooCommerce et fixe la durée de vie).
 * - Réglages écrits par WordPress dans app/cache/us-pages/config.php. Sans ce fichier, rien ne se passe.
 * - Couper : US_CACHE=false dans le .env.
 */

namespace UniversSensoriel\Cache;

const DOSSIER = WP_CONTENT_DIR . '/cache/us-pages';

/** Cookies d'un visiteur dont la page lui est propre. */
const COOKIES_PERSONNELS = [
    'wordpress_logged_in_', 'wp_woocommerce_session_', 'woocommerce_items_in_cart', 'woocommerce_cart_hash',
    'woocommerce_recently_viewed', 'comment_author_', 'wp-postpass_',
];

/** Paramètres de suivi sans effet sur la page : ignorés. Tout autre paramètre fait passer à WordPress. */
const PARAMETRES_IGNORES = '/^(utm_[a-z]+|fbclid|gclid|gbraid|wbraid|msclkid|mc_cid|mc_eid|_ga|_gl|igshid|srsltid)$/';

/** Requête à servir ou à enregistrer : renvoie [fichier, pays], ou null. */
function requete(): ?array
{
    if (PHP_SAPI === 'cli' || ! in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)) {
        return null;
    }
    if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') !== 'index.php' || defined('WP_ADMIN') || defined('DOING_AJAX') || defined('REST_REQUEST')) {
        return null;
    }
    $config = @include DOSSIER . '/config.php';
    if (! is_array($config) || empty($config['actif'])) {
        return null;
    }
    // Page d'attente réglée dans le .env depuis l'écriture des réglages : WordPress les refera.
    if (defined('US_MAINTENANCE') && (bool) US_MAINTENANCE !== $config['us_maintenance']) {
        return null;
    }
    if (strtolower($_SERVER['HTTP_HOST'] ?? '') !== $config['hote']) {
        return null;
    }

    $adresse = (string) ($_SERVER['REQUEST_URI'] ?? '/');
    $chemin = (string) parse_url($adresse, PHP_URL_PATH);
    $requete = (string) parse_url($adresse, PHP_URL_QUERY);
    if ($chemin === '' || ! str_ends_with($chemin, '/') || str_contains($chemin, '..')) {
        return null;
    }
    if ($requete !== '') {
        parse_str($requete, $parametres);
        foreach (array_keys($parametres) as $nom) {
            if (! preg_match(PARAMETRES_IGNORES, (string) $nom)) {
                return null;
            }
        }
    }
    foreach ($config['exclus'] as $debut) {
        if (str_starts_with($chemin, $debut)) {
            return null;
        }
    }
    foreach (array_keys($_COOKIE) as $nom) {
        foreach (COOKIES_PERSONNELS as $debut) {
            if (str_starts_with((string) $nom, $debut)) {
                return null;
            }
        }
    }

    $pays = pays($config);
    $fichier = DOSSIER . '/pages/' . md5($config['hote'] . strtolower(rawurldecode($chemin))) . '-' . ($pays ?: 'xx') . '.html';

    return [$fichier, $pays];
}

/**
 * Pays retenu par WooCommerce pour un nouveau visiteur (wc_get_customer_default_location) : pays de base pour les robots,
 * pays deviné s'il fait partie des pays de vente, pays de base sinon.
 */
function pays(array $config): string
{
    $base = $config['pays_base'];
    $agent = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    if (! $config['geolocalisation'] || stripos($agent, 'bot') !== false || stripos($agent, 'spider') !== false || stripos($agent, 'crawl') !== false) {
        return $base;
    }
    $code = strtoupper((string) ($_SERVER['HTTP_CF_IPCOUNTRY'] ?? ''));
    if ($code === '' && $config['base_ip'] && is_file($config['base_ip'])) {
        $code = pays_par_ip($config);
    }

    return $code !== '' && in_array($code, $config['pays_vente'], true) ? $code : $base;
}

/** Pays de l'adresse IP du visiteur dans la base DB-IP (même lecteur et même adresse que WooCommerce). */
function pays_par_ip(array $config): string
{
    if (isset($_SERVER['HTTP_X_REAL_IP'])) {
        $ip = $_SERVER['HTTP_X_REAL_IP'];
    } elseif (isset($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $ip = preg_replace('/([0-9]+\.[0-9]+\.[0-9]+\.[0-9]+)\:.*|\[([^]]+)\].*/', '$1$2', trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0]));
    } else {
        $ip = trim(explode(',', (string) ($_SERVER['REMOTE_ADDR'] ?? ''))[0]);
    }
    if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        return '';
    }
    try {
        if (! class_exists('MaxMind\Db\Reader', false)) {
            foreach (['Reader/InvalidDatabaseException', 'Reader/Util', 'Reader/Metadata', 'Reader/Decoder', 'Reader'] as $classe) {
                require_once $config['lecteur_ip'] . '/' . $classe . '.php';
            }
        }
        $lecteur = new \MaxMind\Db\Reader($config['base_ip']);
        $code = (string) ($lecteur->get($ip)['country']['iso_code'] ?? '');
        $lecteur->close();

        return strtoupper($code);
    } catch (\Throwable $e) {
        return '';
    }
}

$requete = requete();
if ($requete === null) {
    return;
}
[$fichier, $pays] = $requete;

// Copie valable : la date de fin de validité est la date de modification du fichier.
if (is_file($fichier) && @filemtime($fichier) > time()) {
    header('Content-Type: text/html; charset=UTF-8');
    header('X-US-Cache: HIT');
    header('Vary: Accept-Encoding, Cookie');
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        readfile($fichier);
    }
    exit;
}

// Sinon WordPress fabrique la page ; à la fin, mu-plugins/cache-pages.php dit si elle peut être gardée et jusqu'à quand.
define('US_CACHE_FICHIER', $fichier);
define('US_CACHE_PAYS', $pays);
ob_start(function (string $html, int $phase) use ($fichier, $pays): string {
    // Seulement une page reçue d'un seul tenant (rien n'a été envoyé avant la fin).
    $entiere = ($phase & PHP_OUTPUT_HANDLER_START) && ($phase & PHP_OUTPUT_HANDLER_FINAL);
    if (! $entiere || ! function_exists('UniversSensoriel\Cache\fin_de_validite')) {
        return $html;
    }
    $fin = fin_de_validite($html, $pays);
    if ($fin > time()) {
        @mkdir(dirname($fichier), 0755, true);
        $provisoire = $fichier . '.' . getmypid() . '.tmp';
        if (@file_put_contents($provisoire, $html) !== false && @rename($provisoire, $fichier)) {
            @touch($fichier, $fin);
        } else {
            @unlink($provisoire);
        }
    }

    return $html;
});
