<?php

/**
 * Outils et services branchés depuis l'administration (Univers Sensoriel › Outils et services).
 *
 * Les champs sont décrits dans REGLAGES (app/reglages.php, page us-outils). Chaque outil a déjà sa place dans
 * l'extension qui le fait marcher : à l'enregistrement de l'écran, la valeur y est recopiée.
 * - Google Analytics → Complianz, qui ne le charge qu'après l'accord du visiteur (mode de consentement de Google).
 * - Google Search Console, Bing → Yoast, qui pose la balise de vérification dans l'en-tête des pages.
 * - Anti-robots → Forminator : clés du service choisi, champ de vérification dans les formulaires Contact et Lettre.
 * On saisit ces valeurs ici et nulle part ailleurs : changées dans l'extension, elles seraient remplacées au
 * prochain enregistrement de l'écran.
 */

namespace App;

/** Services anti-robots : nom => [option Forminator de la clé du site, de la clé secrète, réglages du champ]. */
const CAPTCHAS = [
    'turnstile' => ['forminator_turnstile_key', 'forminator_turnstile_secret', ['captcha_provider' => 'turnstile', 'turnstile_theme' => 'light', 'turnstile_size' => 'flexible']],
    'recaptcha' => ['forminator_v3_captcha_key', 'forminator_v3_captcha_secret', ['captcha_provider' => 'recaptcha', 'captcha_type' => 'v3_recaptcha', 'score_threshold' => '0.5']],
    'hcaptcha' => ['forminator_hcaptcha_key', 'forminator_hcaptcha_secret', ['captcha_provider' => 'hcaptcha', 'hcaptcha_type' => 'hc_checkbox']],
];

/** Réglages de la page Outils et services recopiés dans les extensions. */
const OUTILS = ['google_analytics', 'search_console', 'bing_webmaster', 'captcha_service', 'captcha_cle', 'captcha_secret'];

/**
 * Valeur enregistrée d'un outil, lue sans le cache de reglage() : la synchronisation suit un enregistrement
 * fait dans la même requête.
 */
function outil(string $cle): string
{
    $valeur = function_exists('get_field') ? get_field($cle, 'option') : null;

    return trim((string) ($valeur ?? reglages_champs()[$cle][2] ?? ''));
}

/**
 * Champ anti-robots des formulaires Forminator, réglé pour le service choisi ; null sans clé (Forminator chargerait
 * quand même le script du service pour un champ qu'il n'affiche pas). Utilisé ici et par scripts/formulaires.php.
 */
function champ_captcha(): ?array
{
    if (outil('captcha_cle') === '' || outil('captcha_secret') === '') {
        return null;
    }
    $erreur = 'La vérification anti-robots a échoué. Réessayez.';

    return [
        'element_id' => 'captcha-1',
        'type' => 'captcha',
        'cols' => '12',
        'captcha_alignment' => 'left',
        'recaptcha_error_message' => $erreur,
        'hcaptcha_error_message' => $erreur,
        'turnstile_error_message' => $erreur,
    ] + (CAPTCHAS[outil('captcha_service')][2] ?? CAPTCHAS['turnstile'][2]);
}

/** Code d'une balise de vérification collée entière (<meta name="…" content="CODE">), ou le code tel quel. */
function code_verification(string $saisie): string
{
    if (preg_match('/content\s*=\s*["\']([^"\']+)["\']/i', $saisie, $trouve)) {
        $saisie = $trouve[1];
    }

    return preg_replace('/[^A-Za-z0-9_\-]/', '', $saisie);
}

/**
 * Recopie les réglages dans Complianz, Yoast et Forminator. Une empreinte évite de tout réécrire quand on enregistre
 * l'écran sans rien changer ; $forcer passe outre (mises à jour, seed).
 */
function synchroniser_outils(bool $forcer = false): void
{
    $valeurs = array_combine(OUTILS, array_map(__NAMESPACE__ . '\\outil', OUTILS));
    $empreinte = md5(wp_json_encode($valeurs));
    if (! $forcer && get_option('us_outils_empreinte') === $empreinte) {
        return;
    }

    // Google Analytics : Complianz l'insère lui-même, bloqué jusqu'à l'accord, et le cite dans la politique de cookies.
    if (function_exists('cmplz_update_option')) {
        $statistiques = $valeurs['google_analytics'] !== '' ? 'google-analytics' : 'yes';
        foreach (['ua_code' => $valeurs['google_analytics'], 'compile_statistics' => $statistiques, 'configuration_by_complianz' => 'yes'] as $option => $valeur) {
            if (cmplz_get_option($option, false) !== $valeur) {
                cmplz_update_option($option, $valeur);
            }
        }
    }

    // Vérification Google et Bing : balise <meta> posée par Yoast.
    if (class_exists('WPSEO_Options')) {
        foreach (['search_console' => 'googleverify', 'bing_webmaster' => 'msverify'] as $cle => $option) {
            if ((string) \WPSEO_Options::get($option, '') !== $valeurs[$cle]) {
                \WPSEO_Options::set($option, $valeurs[$cle]);
            }
        }
    }

    // Anti-robots : clés du service choisi, celles des autres vidées (un seul service à la fois).
    foreach (CAPTCHAS as $service => [$optionCle, $optionSecret]) {
        $actif = $service === $valeurs['captcha_service'];
        update_option($optionCle, $actif ? $valeurs['captcha_cle'] : '');
        update_option($optionSecret, $actif ? $valeurs['captcha_secret'] : '');
    }
    // Champ ajouté, mis à jour ou retiré (pas de clé) dans chaque formulaire.
    if (class_exists('Forminator_API')) {
        $champ = champ_captcha();
        foreach ((array) get_option('us_formulaires', []) as $id) {
            if (! $id = (int) $id) {
                continue;
            }
            $existant = \Forminator_API::get_form_field($id, 'captcha-1');
            $existant = $existant && ! is_wp_error($existant);
            $resultat = match (true) {
                $champ === null => $existant ? \Forminator_API::delete_form_field($id, 'captcha-1') : true,
                $existant => \Forminator_API::update_form_field($id, 'captcha-1', $champ),
                default => \Forminator_API::add_form_field($id, 'captcha', $champ),
            };
            if (is_wp_error($resultat)) {
                return; // formulaire illisible : l'empreinte n'est pas notée, on réessaiera au prochain enregistrement
            }
        }
    }

    update_option('us_outils_empreinte', $empreinte, false);
}

/*
|--------------------------------------------------------------------------
| Contrôles à la saisie
|--------------------------------------------------------------------------
*/

add_filter('acf/validate_value/name=google_analytics', function ($valide, $valeur) {
    $valeur = strtoupper(trim((string) $valeur));

    return $valide === true && $valeur !== '' && ! preg_match('/^G-[A-Z0-9]{4,}$/', $valeur)
        ? 'L\'identifiant commence par G-, par exemple G-AB12CD34EF.'
        : $valide;
}, 10, 2);

add_filter('acf/update_value/name=google_analytics', fn ($valeur) => strtoupper(trim((string) $valeur)));

foreach (['search_console', 'bing_webmaster'] as $cle) {
    add_filter("acf/update_value/name={$cle}", fn ($valeur) => code_verification((string) $valeur));
}
foreach (['captcha_cle', 'captcha_secret'] as $cle) {
    add_filter("acf/update_value/name={$cle}", fn ($valeur) => trim((string) $valeur));
}

// Une clé sans l'autre : le formulaire refuserait tous les envois (clé du site seule) ou ne vérifierait rien.
add_filter('acf/validate_value/name=captcha_secret', function ($valide, $valeur) {
    $cle = trim((string) ($_POST['acf']['field_us_captcha_cle'] ?? ''));
    $secret = trim((string) $valeur);
    if ($valide !== true || ($cle === '') === ($secret === '')) {
        return $valide;
    }

    return $cle === '' ? 'Ajoutez aussi la clé du site.' : 'Ajoutez aussi la clé secrète.';
}, 10, 2);

// Complianz remplace le message d'échec de tous les CAPTCHA par « acceptez les cookies… reCAPTCHA » : il ne vaut que
// pour reCAPTCHA, que Complianz peut bloquer. Turnstile et hCaptcha retrouvent le message du champ.
add_filter('forminator_invalid_captcha_message', function ($message, $element_id, $field) {
    $service = (string) ($field['captcha_provider'] ?? 'recaptcha');

    return $service === 'recaptcha' ? $message : (string) ($field[$service . '_error_message'] ?? $message);
}, 20, 3);

// Après l'enregistrement d'un écran d'options (empreinte : rien n'est réécrit si cet écran n'a pas changé).
add_action('acf/save_post', function ($post_id) {
    if ($post_id === 'options') {
        synchroniser_outils();
    }
}, 20);
