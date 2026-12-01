<?php

/**
 * Campagnes d'événement : les événements de l'année sont ceux du bandeau (Univers Sensoriel › Bandeau et événements,
 * réglage « evenements »). Il n'y a qu'une liste : un événement ajouté au bandeau apparaît dans Lettre › Événements,
 * et un événement ajouté depuis Lettre › Événements est écrit dans le bandeau.
 *
 * Pour chaque événement, « Préparer l'e-mail » crée une campagne en brouillon déjà rédigée : visuel d'en-tête de son
 * ambiance (resources/images/mail/evenement-<ambiance>.png, fabriqués par scripts/lettre-visuels.php), objet, texte
 * et bouton repris de l'événement, envoi proposé au premier jour. On relit, on modifie, on envoie ou on programme.
 *
 * Une campagne reste liée à son événement par l'ambiance et le premier jour (_us_evenement_theme, _us_evenement_debut) :
 * déplacer l'événement de quelques jours dans le bandeau ne casse pas le lien (tolérance LETTRE_EVENEMENT_ECART).
 */

namespace App;

/** Écart toléré entre le premier jour d'un événement et celui noté sur sa campagne (dates retouchées dans le bandeau). */
const LETTRE_EVENEMENT_ECART = 45 * DAY_IN_SECONDS;

/** Couleur de fond de chaque visuel d'ambiance : affichée tant que la messagerie bloque les images. */
const LETTRE_AMBIANCE_FONDS = [
    'noel' => '#16241A', 'black-friday' => '#0C0F0D', 'nouvel-an' => '#121C15', 'saint-valentin' => '#4A1C24',
    'fete-des-meres' => '#F3E2DA', 'fete-des-peres' => '#2B4231', 'soldes' => '#A63D2A', 'maison' => '#1F3124',
];

/**
 * Texte proposé pour chaque ambiance. Repères : {titre}, {message}, {fin} (« 24 décembre »), {annee_fin}, {seuil}.
 * Court et factuel ; tout reste modifiable dans la campagne avant l'envoi.
 */
const LETTRE_TEXTES_EVENEMENTS = [
    'noel' => ['apercu' => 'Coffrets et parfums à offrir. Livraison offerte dès {seuil} €.', 'texte' => ['Coffrets, extraits de parfum et soins : nos idées cadeaux pour Noël sont prêtes.'], 'livraison' => true],
    'black-friday' => ['apercu' => 'Jusqu\'au {fin} : prix réduits sur une sélection.', 'texte' => ['Black Friday jusqu\'au {fin} : prix réduits sur une sélection de parfums et de soins.'], 'livraison' => true],
    'nouvel-an' => ['apercu' => 'Merci pour votre fidélité.', 'texte' => ['Toute la Maison Univers Sensoriel vous souhaite une belle année {annee_fin}.', 'Merci pour votre fidélité.'], 'livraison' => false],
    'saint-valentin' => ['apercu' => 'Un parfum pour elle, un parfum pour lui.', 'texte' => ['Saint-Valentin le {fin} : un parfum pour elle, un parfum pour lui.'], 'livraison' => true],
    'fete-des-meres' => ['apercu' => 'Parfums et coffrets pour elle, avant le {fin}.', 'texte' => ['Fête des mères le {fin} : parfums, soins et coffrets pour lui dire merci.'], 'livraison' => true],
    'fete-des-peres' => ['apercu' => 'Parfums pour lui, avant le {fin}.', 'texte' => ['Fête des pères le {fin} : parfums et soins pour lui.'], 'livraison' => true],
    'soldes' => ['apercu' => 'Jusqu\'au {fin}.', 'texte' => ['Soldes jusqu\'au {fin} : prix réduits sur une sélection.'], 'livraison' => true],
    'maison' => ['apercu' => '{message}', 'texte' => ['{message}.'], 'livraison' => true],
];

/** Nom court d'une ambiance (« Noël » pour « Noël : neige et boules de sapin »). */
function lettre_nom_ambiance(string $ambiance): string
{
    return explode(' : ', AMBIANCES[$ambiance] ?? $ambiance)[0];
}

/** Date Ymd du réglage => horodatage (minuit, fuseau du site), ou 0. */
function lettre_jour(string $ymd, string $heure = '000000'): int
{
    $ymd = preg_replace('/\D/', '', $ymd);
    $date = strlen($ymd) === 8 ? \DateTimeImmutable::createFromFormat('YmdHis', $ymd . $heure, wp_timezone()) : false;

    return $date ? $date->getTimestamp() : 0;
}

/** « 1er décembre », « 24 décembre 2026 ». */
function lettre_date(int $horodatage, bool $annee = false): string
{
    $jour = (int) wp_date('j', $horodatage);

    return ($jour === 1 ? '1er' : $jour) . wp_date($annee ? ' F Y' : ' F', $horodatage);
}

/** « du 1er au 24 décembre 2026 », « du 31 décembre 2026 au 7 janvier 2027 ». */
function lettre_periode(int $debut, int $fin): string
{
    if (! $debut || ! $fin) {
        return $debut ? 'à partir du ' . lettre_date($debut, true) : ($fin ? 'jusqu\'au ' . lettre_date($fin, true) : 'sans date');
    }
    if (wp_date('Y', $debut) !== wp_date('Y', $fin)) {
        return 'du ' . lettre_date($debut, true) . ' au ' . lettre_date($fin, true);
    }
    if (wp_date('m', $debut) !== wp_date('m', $fin)) {
        return 'du ' . lettre_date($debut) . ' au ' . lettre_date($fin, true);
    }
    $jour = (int) wp_date('j', $debut);

    return 'du ' . ($jour === 1 ? '1er' : $jour) . ' au ' . lettre_date($fin, true);
}

/**
 * Événements du bandeau, du plus proche au plus lointain, avec leur campagne s'il y en a une.
 * Chaque ligne : index (rang dans le réglage), theme, titre, message, lien, lien_texte, actif, debut, fin (horodatages),
 * etat (passe | en_cours | a_venir), campagne (identifiant ou 0).
 */
function lettre_evenements(): array
{
    $evenements = [];
    foreach ((array) reglage('evenements') as $index => $ligne) {
        if (! is_array($ligne) || trim((string) ($ligne['titre'] ?? '')) === '' || ! isset(AMBIANCES[$ligne['theme'] ?? ''])) {
            continue;
        }
        $debut = lettre_jour((string) ($ligne['debut'] ?? ''));
        $fin = lettre_jour((string) ($ligne['fin'] ?? ''), '235959');
        $evenements[] = [
            'index' => $index,
            'theme' => $ligne['theme'],
            'titre' => trim((string) $ligne['titre']),
            'message' => trim((string) ($ligne['message'] ?? '')),
            'lien' => trim((string) ($ligne['lien'] ?? '')),
            'lien_texte' => trim((string) ($ligne['lien_texte'] ?? '')),
            'actif' => ! empty($ligne['actif']),
            'debut' => $debut,
            'fin' => $fin,
            'etat' => $fin && $fin < time() ? 'passe' : ($debut && $debut > time() ? 'a_venir' : 'en_cours'),
            'campagne' => lettre_campagne_evenement($ligne['theme'], $debut),
        ];
    }
    usort($evenements, fn ($a, $b) => [$a['etat'] === 'passe', $a['debut']] <=> [$b['etat'] === 'passe', $b['debut']]);

    return $evenements;
}

/** Campagne liée à un événement (même ambiance, premier jour proche), ou 0. */
function lettre_campagne_evenement(string $theme, int $debut): int
{
    static $campagnes = null;
    $campagnes ??= array_map(fn ($id) => [
        'id' => $id,
        'theme' => (string) get_post_meta($id, '_us_evenement_theme', true),
        'debut' => (int) get_post_meta($id, '_us_evenement_debut', true),
    ], get_posts(['post_type' => 'us_campagne', 'post_status' => ['draft', 'publish', 'future', 'pending', 'private'], 'numberposts' => -1,
        'fields' => 'ids', 'meta_key' => '_us_evenement_theme', 'orderby' => 'ID', 'order' => 'DESC']));

    $retenue = 0;
    $ecart = LETTRE_EVENEMENT_ECART + 1;
    foreach ($campagnes as $c) {
        if ($c['theme'] === $theme && abs($c['debut'] - $debut) < $ecart) {
            $retenue = $c['id'];
            $ecart = abs($c['debut'] - $debut);
        }
    }

    return $retenue;
}

/** Crée la campagne d'un événement, déjà rédigée, en brouillon. Retourne son identifiant ou une erreur. */
function lettre_preparer_evenement(int $index): int|\WP_Error
{
    $evenement = current(array_filter(lettre_evenements(), fn ($e) => $e['index'] === $index));
    if (! $evenement) {
        return new \WP_Error('evenement', 'Événement introuvable dans le bandeau.');
    }
    if ($evenement['campagne']) {
        return $evenement['campagne'];
    }

    $modele = LETTRE_TEXTES_EVENEMENTS[$evenement['theme']] ?? LETTRE_TEXTES_EVENEMENTS['maison'];
    $reperes = [
        'titre' => $evenement['titre'],
        'message' => $evenement['message'],
        'fin' => $evenement['fin'] ? lettre_date($evenement['fin']) : '',
        'annee_fin' => $evenement['fin'] ? wp_date('Y', $evenement['fin']) : wp_date('Y'),
    ];
    $remplir = fn (string $t) => trim(completer($t, $reperes), " \t\n.") === '' ? '' : completer($t, $reperes);

    $paragraphes = array_merge(['Bonjour {prenom},'], array_filter(array_map($remplir, $modele['texte'])));
    if ($modele['livraison'] && seuil_livraison() > 0) {
        $paragraphes[] = completer('Livraison offerte dès {seuil} € en France, retrait gratuit à Metz.');
    }
    $contenu = implode("\n\n", array_map(fn ($p) => str_replace('..', '.', $p), $paragraphes));

    $id = wp_insert_post([
        'post_type' => 'us_campagne',
        'post_status' => 'draft',
        'post_title' => $evenement['message'] !== '' ? $evenement['titre'] . ' : ' . lcfirst($evenement['message']) : $evenement['titre'],
        'post_content' => $contenu,
    ], true);
    if (is_wp_error($id)) {
        return $id;
    }
    $lien = $evenement['lien'] !== '' ? $evenement['lien'] : '/boutique/';
    $metas = [
        '_us_titre' => $evenement['titre'],
        '_us_apercu' => $remplir($modele['apercu']),
        '_us_bouton_texte' => $evenement['lien_texte'] !== '' ? $evenement['lien_texte'] : 'La boutique',
        '_us_bouton_lien' => str_starts_with($lien, '/') ? home_url($lien) : $lien,
        '_us_cible' => 'tous',
        '_us_ambiance' => $evenement['theme'],
        '_us_evenement_theme' => $evenement['theme'],
        '_us_evenement_debut' => $evenement['debut'],
        // Envoi proposé : premier jour à 9 h, ou demain 9 h si l'événement a déjà commencé.
        '_us_programme_propose' => max(lettre_jour(wp_date('Ymd', $evenement['debut'] ?: time()), '090000'), lettre_jour(wp_date('Ymd', time() + DAY_IN_SECONDS), '090000')),
    ];
    foreach ($metas as $cle => $valeur) {
        update_post_meta($id, $cle, $valeur);
    }

    return $id;
}

/** Ajoute un événement à la liste du bandeau (le seul endroit où les événements sont enregistrés). */
function lettre_ajouter_evenement(array $donnees): true|\WP_Error
{
    $titre = sanitize_text_field((string) ($donnees['titre'] ?? ''));
    $theme = sanitize_key((string) ($donnees['theme'] ?? ''));
    $debut = preg_replace('/\D/', '', (string) ($donnees['debut'] ?? ''));
    $fin = preg_replace('/\D/', '', (string) ($donnees['fin'] ?? ''));
    if ($titre === '' || ! isset(AMBIANCES[$theme])) {
        return new \WP_Error('evenement', 'Indiquez le titre et l\'ambiance.');
    }
    if (strlen($debut) !== 8 || strlen($fin) !== 8 || $fin < $debut) {
        return new \WP_Error('dates', 'Indiquez un premier et un dernier jour (le dernier après le premier).');
    }
    if (! function_exists('update_field')) {
        return new \WP_Error('scf', 'Secure Custom Fields est inactive.');
    }
    $lignes = array_values(array_filter((array) reglage('evenements'), 'is_array'));
    $lignes[] = [
        'actif' => ! empty($donnees['actif']),
        'theme' => $theme,
        'titre' => $titre,
        'message' => sanitize_text_field((string) ($donnees['message'] ?? '')),
        'lien_texte' => sanitize_text_field((string) ($donnees['lien_texte'] ?? '')),
        'lien' => sanitize_text_field((string) ($donnees['lien'] ?? '')),
        'debut' => $debut,
        'fin' => $fin,
        'compte' => ! empty($donnees['compte']),
    ];
    update_field('field_us_evenements', $lignes, 'option');

    return true;
}

/*
|--------------------------------------------------------------------------
| Visuel d'ambiance dans l'e-mail
|--------------------------------------------------------------------------
*/

/** Place le visuel d'ambiance sous le logo, sur toute la largeur de l'e-mail (avant le corps). */
function lettre_visuel_ambiance(string $html, string $ambiance, string $alt): string
{
    if (! isset(AMBIANCES[$ambiance]) || ! is_file(get_theme_file_path("resources/images/mail/evenement-{$ambiance}.png"))) {
        return $html;
    }
    $ligne = sprintf(
        '<tr><td style="padding:0;line-height:0;font-size:0;background-color:%s"><img src="%s" width="600" height="105" alt="%s" style="display:block;width:100%%;max-width:600px;height:auto;border:0"></td></tr>',
        LETTRE_AMBIANCE_FONDS[$ambiance] ?? '#1F3124', esc_url(image("mail/evenement-{$ambiance}.png")), esc_attr($alt)
    );
    $avec = preg_replace('/<tr[^>]*>\s*<td[^>]*class="corps"/', $ligne . '$0', $html, 1, $remplace);

    return $remplace ? $avec : $html;
}

/*
|--------------------------------------------------------------------------
| Envoi programmé
|--------------------------------------------------------------------------
| _us_programme : horodatage prévu. L'action planifiée us_lettre_programmee lance l'envoi (lettre_lancer) à l'heure dite ;
| il part au premier passage de la file d'Action Scheduler après cette heure (une visite du site suffit à la déclencher).
*/

function lettre_programmer(int $campagne, int $horodatage): true|\WP_Error
{
    if (get_post_meta($campagne, '_us_etat', true)) {
        return new \WP_Error('deja', 'Cette campagne a déjà été envoyée.');
    }
    if ($horodatage < time() + MINUTE_IN_SECONDS) {
        return new \WP_Error('date', 'Choisissez une date à venir.');
    }
    if (trim((string) get_post($campagne)?->post_title) === '') {
        return new \WP_Error('objet', 'Indiquez l\'objet de l\'e-mail.');
    }
    lettre_deprogrammer($campagne);
    update_post_meta($campagne, '_us_programme', $horodatage);
    delete_post_meta($campagne, '_us_programme_erreur');
    if (function_exists('as_schedule_single_action')) {
        as_schedule_single_action($horodatage, 'us_lettre_programmee', [$campagne], 'us-lettre');
    } else {
        wp_schedule_single_event($horodatage, 'us_lettre_programmee', [$campagne]);
    }

    return true;
}

function lettre_deprogrammer(int $campagne): void
{
    delete_post_meta($campagne, '_us_programme');
    if (function_exists('as_unschedule_all_actions')) {
        as_unschedule_all_actions('us_lettre_programmee', [$campagne], 'us-lettre');
    }
    wp_clear_scheduled_hook('us_lettre_programmee', [$campagne]);
}

add_action('us_lettre_programmee', function ($campagne): void {
    $campagne = (int) $campagne;
    if (! get_post_meta($campagne, '_us_programme', true)) {
        return; // déprogrammée entre-temps
    }
    delete_post_meta($campagne, '_us_programme');
    $resultat = lettre_lancer($campagne);
    if (is_wp_error($resultat)) {
        update_post_meta($campagne, '_us_programme_erreur', $resultat->get_error_message());
    }
});

/*
|--------------------------------------------------------------------------
| Administration : Lettre › Événements
|--------------------------------------------------------------------------
*/

if (! is_admin()) {
    return;
}

add_action('admin_menu', function (): void {
    add_submenu_page('us-lettre', 'Événements de l\'année', 'Événements', LETTRE_DROIT, 'us-lettre-evenements', __NAMESPACE__ . '\lettre_page_evenements');
}, 10);

// Ordre du menu : Contacts, Campagnes, Événements, Nouvelle campagne, Importer.
add_action('admin_menu', function (): void {
    global $submenu;
    if (! isset($submenu['us-lettre'])) {
        return;
    }
    $ordre = array_flip(['us-lettre', 'edit.php?post_type=us_campagne', 'us-lettre-evenements', 'post-new.php?post_type=us_campagne', 'us-lettre-import']);
    usort($submenu['us-lettre'], fn ($a, $b) => ($ordre[$a[2]] ?? 99) <=> ($ordre[$b[2]] ?? 99));
}, 999);

function lettre_page_evenements(): void
{
    $evenements = lettre_evenements();
    $reglages = admin_url('admin.php?page=us-bandeau');
    $prochain = current(array_filter($evenements, fn ($e) => $e['etat'] !== 'passe' && ! $e['campagne']));
    ?>
    <div class="wrap">
      <h1 class="wp-heading-inline">Événements de l'année</h1>
      <a class="page-title-action" href="#us-ajout" onclick="document.getElementById('us-ajout').open = true">Ajouter un événement</a>
      <hr class="wp-header-end">
      <p>Ce sont les événements du bandeau du site (<a href="<?= esc_url($reglages) ?>">Univers Sensoriel › Bandeau et événements</a>) : un événement ajouté ou modifié d'un côté l'est aussi de l'autre. « Préparer l'e-mail » crée une campagne déjà rédigée, à relire avant de l'envoyer ou de la programmer.</p>

      <table class="widefat striped us-evenements">
        <thead><tr><th>Événement</th><th>Dates</th><th>Bandeau</th><th>E-mail</th></tr></thead>
        <tbody>
        <?php if (! $evenements) : ?>
          <tr><td colspan="4">Aucun événement dans le bandeau.</td></tr>
        <?php endif; ?>
        <?php foreach ($evenements as $e) : ?>
          <tr class="<?= $e['etat'] === 'passe' ? 'us-passe' : '' ?>">
            <td>
              <span class="us-pastille" style="background:<?= esc_attr(LETTRE_AMBIANCE_FONDS[$e['theme']] ?? '#1F3124') ?>"></span>
              <strong><?= esc_html($e['titre']) ?></strong>
              <span class="us-note"><?= esc_html(lettre_nom_ambiance($e['theme']) . ($e['message'] !== '' ? ' · ' . $e['message'] : '')) ?></span>
            </td>
            <td>
              <?= esc_html(ucfirst(lettre_periode($e['debut'], $e['fin']))) ?>
              <span class="us-note"><?= esc_html(match ($e['etat']) {
                  'passe' => 'Passé',
                  'en_cours' => 'En cours',
                  default => $e['debut'] ? 'Dans ' . lettre_nombre((int) ceil(($e['debut'] - time()) / DAY_IN_SECONDS), 'jour', 'jours') : '',
              }) ?></span>
            </td>
            <td><?= $e['actif'] ? 'Affiché' : '<span class="us-note" style="margin:0">Masqué</span>' ?></td>
            <td><?php lettre_cellule_campagne($e, $prochain && $prochain['index'] === $e['index']); ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>

      <details id="us-ajout" class="us-ajout">
        <summary>Ajouter un événement</summary>
        <p>Il est ajouté au bandeau du site, qui l'affichera du premier au dernier jour (cochez « Affiché dans le bandeau »).</p>
        <form method="post" action="<?= esc_url(admin_url('admin-post.php')) ?>">
          <input type="hidden" name="action" value="us_lettre_evenement">
          <?php wp_nonce_field('us_lettre_evenement'); ?>
          <table class="form-table us-champs" role="presentation">
            <tr><th><label for="us-ev-titre">Titre</label></th><td><input class="regular-text" id="us-ev-titre" name="titre" required placeholder="Soldes d'hiver"></td></tr>
            <tr><th><label for="us-ev-theme">Ambiance</label></th><td><select id="us-ev-theme" name="theme">
              <?php foreach (AMBIANCES as $cle => $libelle) : ?><option value="<?= esc_attr($cle) ?>"><?= esc_html($libelle) ?></option><?php endforeach; ?>
            </select></td></tr>
            <tr><th><label for="us-ev-message">Message</label></th><td><input class="regular-text" id="us-ev-message" name="message" placeholder="Prix réduits sur une sélection"></td></tr>
            <tr><th>Dates</th><td><input type="date" name="debut" required> au <input type="date" name="fin" required></td></tr>
            <tr><th><label for="us-ev-lien-texte">Lien</label></th><td><input id="us-ev-lien-texte" name="lien_texte" placeholder="Voir les offres" style="width:12rem"> <input name="lien" placeholder="/promotions/" style="width:16rem"></td></tr>
            <tr><th>Bandeau</th><td>
              <label><input type="checkbox" name="actif" value="1" checked> Affiché dans le bandeau</label><br>
              <label><input type="checkbox" name="compte" value="1" checked> Compte à rebours</label>
            </td></tr>
          </table>
          <?php submit_button('Ajouter l\'événement'); ?>
        </form>
      </details>
    </div>
    <?php
}

/** Cellule « E-mail » d'un événement : préparer, modifier, programmé, envoyé. */
function lettre_cellule_campagne(array $e, bool $mettreEnAvant): void
{
    $id = $e['campagne'];
    if (! $id) {
        if ($e['etat'] === 'passe') {
            echo '<span class="us-note" style="margin:0">Pas d\'e-mail</span>';

            return;
        }
        printf('<a class="button%s" href="%s">Préparer l\'e-mail</a>', $mettreEnAvant ? ' button-primary' : '',
            esc_url(wp_nonce_url(admin_url('admin-post.php?action=us_lettre_preparer&evenement=' . $e['index']), 'us_lettre_preparer')));

        return;
    }
    $lien = esc_url(get_edit_post_link($id));
    $etat = (string) get_post_meta($id, '_us_etat', true);
    $programme = (int) get_post_meta($id, '_us_programme', true);
    if ($etat === 'envoyee') {
        printf('<a href="%s">Envoyé le %s</a><span class="us-note">%s</span>', $lien, esc_html(mysql2date('j F Y', (string) get_post_meta($id, '_us_fin', true))),
            esc_html(lettre_nombre((int) get_post_meta($id, '_us_envoyes', true), 'envoi', 'envois')));
    } elseif ($etat === 'en_cours') {
        printf('<a href="%s">Envoi en cours</a>', $lien);
    } elseif ($programme) {
        printf('<a href="%s">Programmé le %s</a>', $lien, esc_html(wp_date('j F Y à H:i', $programme)));
        if ($e['debut'] && abs($programme - $e['debut']) > 2 * DAY_IN_SECONDS && $programme > $e['fin']) {
            echo '<span class="us-note" style="color:#b32d2e">Après la fin de l\'événement</span>';
        }
    } else {
        printf('<a class="button" href="%s">Brouillon : relire et envoyer</a>', $lien);
    }
    $erreur = (string) get_post_meta($id, '_us_programme_erreur', true);
    if ($erreur !== '') {
        echo '<span class="us-note" style="color:#b32d2e">Envoi programmé non parti : ' . esc_html($erreur) . '</span>';
    }
}

add_action('admin_post_us_lettre_preparer', function (): void {
    if (! current_user_can(LETTRE_DROIT)) {
        wp_die('Action non autorisée.');
    }
    check_admin_referer('us_lettre_preparer');
    $resultat = lettre_preparer_evenement((int) ($_GET['evenement'] ?? -1));
    if (is_wp_error($resultat)) {
        lettre_avis($resultat->get_error_message(), 'error');
        wp_safe_redirect(admin_url('admin.php?page=us-lettre-evenements'));
        exit;
    }
    lettre_avis('E-mail préparé. Relisez-le, envoyez-vous un essai, puis envoyez-le ou programmez-le.');
    wp_safe_redirect(get_edit_post_link($resultat, 'url'));
    exit;
});

add_action('admin_post_us_lettre_evenement', function (): void {
    if (! current_user_can(LETTRE_DROIT)) {
        wp_die('Action non autorisée.');
    }
    check_admin_referer('us_lettre_evenement');
    $resultat = lettre_ajouter_evenement(wp_unslash($_POST));
    lettre_avis(is_wp_error($resultat) ? $resultat->get_error_message() : 'Événement ajouté au bandeau et à la liste.', is_wp_error($resultat) ? 'error' : 'success');
    wp_safe_redirect(admin_url('admin.php?page=us-lettre-evenements'));
    exit;
});

/** Sur la campagne d'un événement : rappel de l'événement et de ses dates. */
add_action('edit_form_after_title', function (\WP_Post $post): void {
    $theme = (string) get_post_meta($post->ID, '_us_evenement_theme', true);
    if ($post->post_type !== 'us_campagne' || $theme === '') {
        return;
    }
    $debut = (int) get_post_meta($post->ID, '_us_evenement_debut', true);
    $evenement = current(array_filter(lettre_evenements(), fn ($e) => $e['campagne'] === $post->ID));
    $texte = $evenement
        ? sprintf('Événement du bandeau : <strong>%s</strong>, %s.', esc_html($evenement['titre']), esc_html(lettre_periode($evenement['debut'], $evenement['fin'])))
        : sprintf('Événement « %s » du %s : il n\'est plus dans le bandeau.', esc_html(lettre_nom_ambiance($theme)), esc_html(lettre_date($debut, true)));
    echo '<div class="notice notice-info inline" style="margin:12px 0 0"><p>' . $texte . ' <a href="' . esc_url(admin_url('admin.php?page=us-lettre-evenements')) . '">Tous les événements</a></p></div>';
}, 5);

add_action('admin_head', function (): void {
    $ecran = get_current_screen();
    if ($ecran && str_contains($ecran->id, 'us-lettre-evenements')) {
        echo '<style>
            .us-evenements td{vertical-align:middle}.us-evenements .us-passe td{opacity:.55}
            .us-pastille{display:inline-block;width:14px;height:14px;border-radius:2px;margin-right:8px;vertical-align:-2px;box-shadow:inset 0 0 0 1px rgb(0 0 0 / 12%)}
            .us-ajout{margin-top:24px;max-width:56rem}.us-ajout summary{cursor:pointer;font-weight:600;font-size:14px}
        </style>';
    }
});
