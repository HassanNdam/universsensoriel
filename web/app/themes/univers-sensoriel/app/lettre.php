<?php

/**
 * Lettre d'information : contacts, campagnes et envoi depuis le site (menu « Lettre » de l'administration).
 *
 * - Contacts : table {préfixe}lettre_contacts (une ligne par adresse), créée d'elle-même au premier chargement.
 *   Ils arrivent par l'import (anciens clients Shopify), le formulaire newsletter de Forminator, la case
 *   « Recevoir la lettre » du paiement, ou à la main. Statuts : abonné·e, à vérifier (exclu des envois), désinscrit·e.
 *   Un contact désinscrit ne revient jamais par un import : seulement s'il se réinscrit lui-même.
 * - Campagnes : type de contenu us_campagne (objet, texte, bouton), envoyées dans l'habillage des e-mails du thème
 *   (app/mails.php) par paquets de LETTRE_LOT par minute (Action Scheduler, fourni par WooCommerce).
 * - Chaque e-mail porte un lien de désinscription personnel et les en-têtes List-Unsubscribe (désinscription
 *   en un clic depuis Gmail, Yahoo, Outlook).
 *
 * Écrans de l'administration : app/lettre-admin.php. Page de désinscription : resources/views/lettre.blade.php.
 */

namespace App;

/** Version de la structure de la table : la changer relance dbDelta au prochain chargement. */
const LETTRE_TABLE_VERSION = '1';

/** Droit nécessaire pour gérer la lettre (administratrice et gérante de la boutique). */
const LETTRE_DROIT = 'manage_woocommerce';

/** E-mails envoyés par minute : rester sous les limites d'envoi de l'hébergeur. */
const LETTRE_LOT = 30;

const LETTRE_STATUTS = ['abonne' => 'Abonné·e', 'a_verifier' => 'À vérifier', 'desinscrit' => 'Désinscrit·e'];

const LETTRE_SOURCES = ['import' => 'Import', 'formulaire' => 'Formulaire du site', 'commande' => 'Commande', 'manuel' => 'Ajout manuel'];

const LETTRE_GROUPE_SHOPIFY = 'Anciens clients Shopify';
const LETTRE_GROUPE_FORMULAIRE = 'Inscrits à la lettre';
const LETTRE_GROUPE_COMMANDE = 'Clients du site';

/** Identifiant de la case « Recevoir la lettre » du paiement (champ additionnel du bloc Paiement). */
const LETTRE_CHAMP_PAIEMENT = 'univers-sensoriel/lettre';

/*
|--------------------------------------------------------------------------
| Table des contacts
|--------------------------------------------------------------------------
*/

function lettre_table(): string
{
    global $wpdb;

    return $wpdb->prefix . 'lettre_contacts';
}

function lettre_table_creer(): void
{
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    dbDelta('CREATE TABLE ' . lettre_table() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  email varchar(190) NOT NULL,
  prenom varchar(100) NOT NULL DEFAULT '',
  nom varchar(100) NOT NULL DEFAULT '',
  statut varchar(20) NOT NULL DEFAULT 'abonne',
  groupes varchar(255) NOT NULL DEFAULT '',
  source varchar(20) NOT NULL DEFAULT 'manuel',
  note varchar(255) NOT NULL DEFAULT '',
  jeton char(32) NOT NULL DEFAULT '',
  cree datetime NOT NULL,
  modifie datetime NOT NULL,
  desinscrit datetime DEFAULT NULL,
  desinscrit_campagne bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY email (email),
  KEY statut (statut)
) " . $wpdb->get_charset_collate() . ';');

    update_option('us_lettre_table', LETTRE_TABLE_VERSION);
}

add_action('init', function (): void {
    if (get_option('us_lettre_table') !== LETTRE_TABLE_VERSION) {
        lettre_table_creer();
    }
}, 5);

/** Groupes enregistrés sous la forme « ,Groupe A,Groupe B, » : une recherche LIKE '%,Groupe A,%' suffit. */
function lettre_groupes_lire(string $groupes): array
{
    return array_values(array_filter(array_map('trim', explode(',', $groupes))));
}

function lettre_groupes_ecrire(array $groupes): string
{
    $groupes = array_unique(array_filter(array_map(fn ($g) => trim(str_replace(',', ' ', wp_strip_all_tags((string) $g))), $groupes)));
    sort($groupes, SORT_NATURAL | SORT_FLAG_CASE);

    return $groupes ? ',' . implode(',', $groupes) . ',' : '';
}

/** Un contact par son identifiant ou son adresse, avec ses groupes en tableau. */
function lettre_contact(int|string $cle): ?array
{
    global $wpdb;
    $colonne = is_int($cle) ? 'id' : 'email';
    $ligne = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . lettre_table() . " WHERE {$colonne} = %s", is_int($cle) ? $cle : lettre_normaliser($cle)), ARRAY_A);
    if (! $ligne) {
        return null;
    }
    $ligne['id'] = (int) $ligne['id'];
    $ligne['groupes'] = lettre_groupes_lire($ligne['groupes']);

    return $ligne;
}

function lettre_normaliser(string $email): string
{
    return strtolower(trim(sanitize_email($email)));
}

/**
 * Crée ou modifie un contact depuis l'administration. $id = 0 : nouveau contact.
 * Retourne l'identifiant, ou une erreur (adresse invalide ou déjà présente).
 */
function lettre_enregistrer(array $donnees, int $id = 0): int|\WP_Error
{
    global $wpdb;
    $email = lettre_normaliser((string) ($donnees['email'] ?? ''));
    if (! is_email($email)) {
        return new \WP_Error('email', 'Cette adresse e-mail n\'est pas valide.');
    }
    $existant = lettre_contact($email);
    if ($existant && $existant['id'] !== $id) {
        return new \WP_Error('doublon', 'Cette adresse est déjà dans les contacts.');
    }
    $avant = $id ? lettre_contact($id) : null;
    $statut = array_key_exists($donnees['statut'] ?? '', LETTRE_STATUTS) ? $donnees['statut'] : 'abonne';
    $maintenant = current_time('mysql');

    $ligne = [
        'email' => $email,
        'prenom' => sanitize_text_field((string) ($donnees['prenom'] ?? '')),
        'nom' => sanitize_text_field((string) ($donnees['nom'] ?? '')),
        'statut' => $statut,
        'groupes' => lettre_groupes_ecrire((array) ($donnees['groupes'] ?? [])),
        'note' => sanitize_text_field((string) ($donnees['note'] ?? '')),
        'modifie' => $maintenant,
    ];
    if ($statut === 'desinscrit' && ($avant['statut'] ?? '') !== 'desinscrit') {
        $ligne['desinscrit'] = $maintenant;
    } elseif ($statut !== 'desinscrit') {
        $ligne['desinscrit'] = null;
    }

    if ($avant) {
        $wpdb->update(lettre_table(), $ligne, ['id' => $id]);

        return $id;
    }

    $wpdb->insert(lettre_table(), $ligne + [
        'source' => array_key_exists($donnees['source'] ?? '', LETTRE_SOURCES) ? $donnees['source'] : 'manuel',
        'jeton' => wp_generate_password(32, false),
        'cree' => $maintenant,
    ]);

    return (int) $wpdb->insert_id;
}

/**
 * Ajoute une adresse venue d'un import, du formulaire ou d'une commande, sans rien écraser :
 * les groupes s'ajoutent, le prénom et le nom ne remplissent que des cases vides.
 * Un contact désinscrit le reste, sauf si la personne se réinscrit elle-même ($infos['reabonner']).
 *
 * $infos : prenom, nom, groupes (tableau), source, statut (abonne ou a_verifier), note, reabonner.
 * Retourne 'cree', 'complete' (déjà là) ou 'invalide'.
 */
function lettre_ajouter(string $email, array $infos = []): string
{
    global $wpdb;
    $email = lettre_normaliser($email);
    if (! is_email($email)) {
        return 'invalide';
    }
    $statut = ($infos['statut'] ?? 'abonne') === 'a_verifier' ? 'a_verifier' : 'abonne';
    $contact = lettre_contact($email);

    if (! $contact) {
        $wpdb->insert(lettre_table(), [
            'email' => $email,
            'prenom' => sanitize_text_field((string) ($infos['prenom'] ?? '')),
            'nom' => sanitize_text_field((string) ($infos['nom'] ?? '')),
            'statut' => $statut,
            'groupes' => lettre_groupes_ecrire((array) ($infos['groupes'] ?? [])),
            'source' => array_key_exists($infos['source'] ?? '', LETTRE_SOURCES) ? $infos['source'] : 'manuel',
            'note' => $statut === 'a_verifier' ? sanitize_text_field((string) ($infos['note'] ?? '')) : '',
            'jeton' => wp_generate_password(32, false),
            'cree' => $infos['cree'] ?? current_time('mysql'),
            'modifie' => current_time('mysql'),
        ]);

        return 'cree';
    }

    $ligne = [
        'groupes' => lettre_groupes_ecrire(array_merge($contact['groupes'], (array) ($infos['groupes'] ?? []))),
        'prenom' => $contact['prenom'] !== '' ? $contact['prenom'] : sanitize_text_field((string) ($infos['prenom'] ?? '')),
        'nom' => $contact['nom'] !== '' ? $contact['nom'] : sanitize_text_field((string) ($infos['nom'] ?? '')),
        'modifie' => current_time('mysql'),
    ];
    // La personne s'inscrit elle-même : son adresse est confirmée, même si elle était à vérifier ou désinscrite.
    if (! empty($infos['reabonner']) && $contact['statut'] !== 'abonne') {
        $ligne += ['statut' => 'abonne', 'note' => '', 'desinscrit' => null];
    }
    $wpdb->update(lettre_table(), $ligne, ['id' => $contact['id']]);

    return 'complete';
}

function lettre_supprimer(array $ids): int
{
    global $wpdb;
    $ids = array_filter(array_map('intval', $ids));

    return $ids ? (int) $wpdb->query('DELETE FROM ' . lettre_table() . ' WHERE id IN (' . implode(',', $ids) . ')') : 0;
}

function lettre_changer_statut(array $ids, string $statut, int $campagne = 0): int
{
    global $wpdb;
    $ids = array_filter(array_map('intval', $ids));
    if (! $ids || ! array_key_exists($statut, LETTRE_STATUTS)) {
        return 0;
    }
    $desinscrit = $statut === 'desinscrit' ? $wpdb->prepare('%s', current_time('mysql')) : 'NULL';
    $note = $statut === 'abonne' ? ", note = ''" : '';

    return (int) $wpdb->query($wpdb->prepare(
        'UPDATE ' . lettre_table() . " SET statut = %s, desinscrit = {$desinscrit}, desinscrit_campagne = %d, modifie = %s{$note} WHERE statut <> %s AND id IN (" . implode(',', $ids) . ')',
        $statut, $statut === 'desinscrit' ? $campagne : 0, current_time('mysql'), $statut
    ));
}

/** Clauses WHERE communes à la liste, à l'export et au choix des destinataires. */
function lettre_conditions(array $filtres): string
{
    global $wpdb;
    $where = ['1=1'];
    if (array_key_exists($filtres['statut'] ?? '', LETTRE_STATUTS)) {
        $where[] = $wpdb->prepare('statut = %s', $filtres['statut']);
    }
    $groupes = array_filter((array) ($filtres['groupes'] ?? []));
    if ($groupes) {
        $where[] = '(' . implode(' OR ', array_map(fn ($g) => $wpdb->prepare('groupes LIKE %s', '%,' . $wpdb->esc_like($g) . ',%'), $groupes)) . ')';
    }
    if (($filtres['recherche'] ?? '') !== '') {
        $mot = '%' . $wpdb->esc_like($filtres['recherche']) . '%';
        $where[] = $wpdb->prepare('(email LIKE %s OR prenom LIKE %s OR nom LIKE %s)', $mot, $mot, $mot);
    }

    return implode(' AND ', $where);
}

/** Contacts filtrés et paginés : [lignes, total]. */
function lettre_contacts(array $filtres = [], int $page = 1, int $parPage = 50, string $ordre = 'cree', string $sens = 'DESC'): array
{
    global $wpdb;
    $ordre = in_array($ordre, ['email', 'prenom', 'nom', 'statut', 'source', 'cree'], true) ? $ordre : 'cree';
    $sens = strtoupper($sens) === 'ASC' ? 'ASC' : 'DESC';
    $where = lettre_conditions($filtres);
    $limite = $parPage > 0 ? $wpdb->prepare(' LIMIT %d OFFSET %d', $parPage, max(0, $page - 1) * $parPage) : '';
    $lignes = $wpdb->get_results('SELECT * FROM ' . lettre_table() . " WHERE {$where} ORDER BY {$ordre} {$sens}, id DESC{$limite}", ARRAY_A);
    $total = (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . lettre_table() . " WHERE {$where}");

    return [array_map(fn ($l) => ['id' => (int) $l['id'], 'groupes' => lettre_groupes_lire($l['groupes'])] + $l, $lignes), $total];
}

/** Nombre de contacts par statut. */
function lettre_compte_statuts(): array
{
    global $wpdb;
    $comptes = array_fill_keys(array_keys(LETTRE_STATUTS), 0);
    foreach ($wpdb->get_results('SELECT statut, COUNT(*) n FROM ' . lettre_table() . ' GROUP BY statut') as $l) {
        $comptes[$l->statut] = (int) $l->n;
    }

    return $comptes;
}

/** Tous les groupes, avec le nombre d'abonné·es de chacun (les trois groupes de base toujours présents). */
function lettre_groupes(): array
{
    global $wpdb;
    $groupes = array_fill_keys([LETTRE_GROUPE_SHOPIFY, LETTRE_GROUPE_FORMULAIRE, LETTRE_GROUPE_COMMANDE], 0);
    foreach ($wpdb->get_results('SELECT groupes, statut FROM ' . lettre_table() . " WHERE groupes <> ''") as $l) {
        foreach (lettre_groupes_lire($l->groupes) as $g) {
            $groupes[$g] = ($groupes[$g] ?? 0) + ($l->statut === 'abonne' ? 1 : 0);
        }
    }
    uksort($groupes, 'strnatcasecmp');

    return $groupes;
}

/** Identifiants des abonné·es d'une liste de groupes (tous les abonné·es si la liste est vide). */
function lettre_destinataires(array $groupes = []): array
{
    global $wpdb;

    return array_map('intval', $wpdb->get_col('SELECT id FROM ' . lettre_table() . ' WHERE ' . lettre_conditions(['statut' => 'abonne', 'groupes' => $groupes]) . ' ORDER BY id'));
}

/*
|--------------------------------------------------------------------------
| Import et adresses douteuses
|--------------------------------------------------------------------------
*/

/** Prénoms et noms américains très courants : « james.johnson2058@… » est la marque des faux comptes de test. */
const LETTRE_PRENOMS_TEST = ['james', 'john', 'robert', 'michael', 'william', 'david', 'richard', 'joseph', 'charles', 'christopher', 'daniel', 'matthew', 'mary', 'patricia', 'jennifer', 'linda', 'elizabeth', 'barbara', 'susan', 'jessica', 'sarah', 'karen', 'emma', 'olivia', 'emily'];
const LETTRE_NOMS_TEST = ['smith', 'johnson', 'williams', 'brown', 'jones', 'garcia', 'miller', 'davis', 'rodriguez', 'martinez', 'hernandez', 'lopez', 'gonzalez', 'wilson', 'anderson', 'taylor', 'moore', 'jackson', 'thompson', 'white', 'harris'];

/**
 * Raison pour laquelle une adresse semble fausse, ou '' si elle paraît bonne.
 * Une adresse douteuse est importée « à vérifier » : exclue des envois tant qu'on ne l'a pas validée.
 */
function lettre_douteuse(string $email): string
{
    [$local, $domaine] = array_pad(explode('@', strtolower($email), 2), 2, '');
    if (str_contains($local, '+') && preg_match('/myshopify|maisondubien|ellesensorielle|universsensoriel/', $local)) {
        return 'Adresse de test de la boutique Shopify';
    }
    if (preg_match('/^t\d{10,}$/', $local)) {
        return 'Adresse créée par un robot';
    }
    if (preg_match('/^([a-z]+)\.([a-z]+)\d*$/', $local, $m) && in_array($m[1], LETTRE_PRENOMS_TEST, true) && in_array($m[2], LETTRE_NOMS_TEST, true)) {
        return 'Prénom et nom de test : faux compte probable';
    }
    if (! lettre_domaine_valide($domaine)) {
        return 'Domaine sans messagerie';
    }

    return '';
}

/** Vrai si le domaine peut recevoir des e-mails. Sans réponse DNS (hors ligne), on ne conclut rien. */
function lettre_domaine_valide(string $domaine): bool
{
    static $dns = null, $vus = [];
    if ($domaine === '') {
        return false;
    }
    $dns ??= function_exists('checkdnsrr') && checkdnsrr('gmail.com', 'MX');
    if (! $dns) {
        return true;
    }

    return $vus[$domaine] ??= checkdnsrr($domaine, 'MX') || checkdnsrr($domaine, 'A');
}

/**
 * Lit ce qui a été collé ou envoyé : une liste d'adresses (une par ligne ou n'importe comment),
 * ou un export CSV (Shopify, Mailchimp, tableur) avec une colonne e-mail, et si possible prénom, nom et consentement.
 * Retourne des lignes [email, prenom, nom, refus] ; refus = vrai si la colonne de consentement dit « non ».
 */
function lettre_lire_import(string $texte): array
{
    $texte = preg_replace('/^\xEF\xBB\xBF/', '', str_replace(["\r\n", "\r"], "\n", $texte));
    $lignes = array_values(array_filter(explode("\n", $texte), fn ($l) => trim($l) !== ''));
    $entete = $lignes[0] ?? '';
    $separateur = substr_count($entete, ';') > substr_count($entete, ',') ? ';' : (str_contains($entete, "\t") ? "\t" : ',');
    $colonnes = array_map(fn ($c) => strtolower(trim(remove_accents((string) $c))), str_getcsv($entete, $separateur, '"', '\\'));
    $cherche = function (string $motif) use ($colonnes): ?int {
        foreach ($colonnes as $i => $c) {
            if (preg_match($motif, $c)) {
                return $i;
            }
        }

        return null;
    };
    $colEmail = $cherche('/^(e-?mail|email address|adresse e-?mail|courriel)$/');

    // Pas d'en-tête reconnu : on prend toutes les adresses trouvées dans le texte.
    if ($colEmail === null) {
        preg_match_all('/[A-Z0-9._%+\'-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $texte, $trouvees);

        return array_map(fn ($e) => ['email' => $e, 'prenom' => '', 'nom' => '', 'refus' => false], $trouvees[0]);
    }

    $colPrenom = $cherche('/^(first name|prenom)$/');
    $colNom = $cherche('/^(last name|nom|nom de famille)$/');
    $colAccord = $cherche('/accepts? (email )?marketing|email marketing consent|consentement|newsletter/');
    $resultat = [];
    foreach (array_slice($lignes, 1) as $ligne) {
        $c = str_getcsv($ligne, $separateur, '"', '\\');
        $accord = $colAccord !== null ? strtolower(trim((string) ($c[$colAccord] ?? ''))) : '';
        $resultat[] = [
            'email' => trim((string) ($c[$colEmail] ?? '')),
            'prenom' => $colPrenom !== null ? trim((string) ($c[$colPrenom] ?? '')) : '',
            'nom' => $colNom !== null ? trim((string) ($c[$colNom] ?? '')) : '',
            'refus' => in_array($accord, ['no', 'non', 'false', '0', 'unsubscribed', 'not_subscribed'], true),
        ];
    }

    return $resultat;
}

/** Importe des lignes lues par lettre_lire_import() dans un groupe. Retourne le compte de chaque cas. */
function lettre_importer(array $lignes, string $groupe, string $source = 'import'): array
{
    $bilan = ['cree' => 0, 'complete' => 0, 'invalide' => 0, 'doublon' => 0, 'a_verifier' => 0];
    $vues = [];
    foreach ($lignes as $l) {
        $email = lettre_normaliser($l['email']);
        if (isset($vues[$email])) {
            $bilan['doublon']++;

            continue;
        }
        $vues[$email] = true;
        $raison = is_email($email) ? lettre_douteuse($email) : '';
        if ($raison === '' && $l['refus']) {
            $raison = 'N\'avait pas accepté les e-mails marketing';
        }
        $etat = lettre_ajouter($email, [
            'prenom' => $l['prenom'], 'nom' => $l['nom'], 'groupes' => [$groupe], 'source' => $source,
            'statut' => $raison ? 'a_verifier' : 'abonne', 'note' => $raison,
        ]);
        $bilan[$etat]++;
        if ($etat === 'cree' && $raison) {
            $bilan['a_verifier']++;
        }
    }

    return $bilan;
}

/*
|--------------------------------------------------------------------------
| Arrivées automatiques : formulaire newsletter et case du paiement
|--------------------------------------------------------------------------
*/

/** Chaque inscription au formulaire newsletter (pied de page, page d'attente) arrive aussi dans les contacts. */
add_action('forminator_custom_form_submit_before_set_fields', function ($entree, $formulaire, $champs): void {
    if ((int) $formulaire !== (int) (get_option('us_formulaires', [])['newsletter'] ?? 0)) {
        return;
    }
    foreach ((array) $champs as $champ) {
        if (str_starts_with((string) ($champ['name'] ?? ''), 'email-') && is_email((string) ($champ['value'] ?? ''))) {
            lettre_ajouter((string) $champ['value'], ['groupes' => [LETTRE_GROUPE_FORMULAIRE], 'source' => 'formulaire', 'reabonner' => true]);
        }
    }
}, 10, 3);

/** Reprend les inscriptions déjà enregistrées par Forminator (une fois, à l'installation). Retourne le nombre lu. */
function lettre_reprendre_forminator(): int|false
{
    $formulaire = (int) (get_option('us_formulaires', [])['newsletter'] ?? 0);
    if (! $formulaire) {
        return 0;
    }
    if (! class_exists('Forminator_API')) {
        return false;
    }
    $entrees = \Forminator_API::get_entries($formulaire);
    if (is_wp_error($entrees)) {
        return 0;
    }
    $lues = 0;
    foreach ((array) $entrees as $entree) {
        foreach ((array) ($entree->meta_data ?? []) as $cle => $valeur) {
            if (str_starts_with((string) $cle, 'email-') && is_email((string) ($valeur['value'] ?? ''))) {
                lettre_ajouter((string) $valeur['value'], [
                    'groupes' => [LETTRE_GROUPE_FORMULAIRE], 'source' => 'formulaire', 'reabonner' => true,
                    'cree' => $entree->date_created_sql ?? current_time('mysql'),
                ]);
                $lues++;
            }
        }
    }

    return $lues;
}

/** Case « Recevoir la lettre » dans le bloc Paiement, décochée par défaut (consentement explicite). */
add_action('woocommerce_init', function (): void {
    if (function_exists('woocommerce_register_additional_checkout_field')) {
        woocommerce_register_additional_checkout_field([
            'id' => LETTRE_CHAMP_PAIEMENT,
            'label' => 'Recevoir la lettre : nouveautés et offres, sans excès',
            'location' => 'order',
            'type' => 'checkbox',
        ]);
    }
});

add_action('woocommerce_store_api_checkout_order_processed', function ($commande): void {
    if (! $commande instanceof \WC_Order || ! $commande->get_meta('_wc_other/' . LETTRE_CHAMP_PAIEMENT)) {
        return;
    }
    lettre_ajouter($commande->get_billing_email(), [
        'prenom' => $commande->get_billing_first_name(), 'nom' => $commande->get_billing_last_name(),
        'groupes' => [LETTRE_GROUPE_COMMANDE], 'source' => 'commande', 'reabonner' => true,
    ]);
});

/*
|--------------------------------------------------------------------------
| Campagnes
|--------------------------------------------------------------------------
| Une campagne est un contenu us_campagne : titre = objet de l'e-mail, contenu = texte (éditeur classique, qui donne
| du HTML simple, lisible par les messageries). Métas : _us_titre (grand titre, sinon l'objet), _us_apercu (texte
| d'aperçu dans la boîte de réception), _us_bouton_texte / _us_bouton_lien, _us_cible (tous | groupes), _us_groupes.
| Envoi : _us_etat (en_cours | envoyee), _us_file (contacts restants), _us_total, _us_envoyes, _us_echecs,
| _us_echecs_adresses, _us_debut, _us_fin. Une campagne envoyée passe en « publiée » et ne se renvoie plus.
*/

add_action('init', function (): void {
    $droits = array_fill_keys(['edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'publish_posts',
        'read_private_posts', 'delete_posts', 'delete_others_posts', 'delete_published_posts', 'edit_published_posts', 'create_posts'], LETTRE_DROIT);
    register_post_type('us_campagne', [
        'labels' => [
            'name' => 'Campagnes', 'singular_name' => 'Campagne', 'menu_name' => 'Campagnes', 'all_items' => 'Campagnes',
            'add_new' => 'Nouvelle campagne', 'add_new_item' => 'Nouvelle campagne', 'edit_item' => 'Modifier la campagne',
            'new_item' => 'Nouvelle campagne', 'search_items' => 'Rechercher une campagne', 'not_found' => 'Aucune campagne.',
            'not_found_in_trash' => 'Aucune campagne dans la corbeille.', 'item_updated' => 'Campagne enregistrée.',
        ],
        'public' => false,
        'show_ui' => true,
        'show_in_menu' => 'us-lettre',
        'show_in_rest' => false,
        'supports' => ['title', 'editor', 'revisions'],
        'capabilities' => $droits,
        'map_meta_cap' => false,
        'rewrite' => false,
        'query_var' => false,
    ]);
});

/** Texte d'une campagne mis en forme pour un destinataire : [objet, html complet, en-têtes]. */
function lettre_mail(int $campagne, array $contact, bool $essai = false): array
{
    $post = get_post($campagne);
    $prenom = trim((string) ($contact['prenom'] ?? ''));
    // {prenom} : remplacé par le prénom, ou retiré avec l'espace qui le précède quand on ne le connaît pas.
    $personnaliser = fn (string $t) => $prenom !== '' ? str_replace('{prenom}', esc_html($prenom), $t) : preg_replace('/\s?\{prenom\}/', '', $t);

    $objet = $personnaliser(wp_strip_all_tags($post->post_title));
    $titre = $personnaliser(wp_strip_all_tags((string) get_post_meta($campagne, '_us_titre', true))) ?: $objet;
    $corps = $personnaliser(wpautop(wptexturize($post->post_content)));

    $boutonTexte = trim((string) get_post_meta($campagne, '_us_bouton_texte', true));
    $boutonLien = trim((string) get_post_meta($campagne, '_us_bouton_lien', true));
    if ($boutonTexte !== '' && $boutonLien !== '') {
        $corps .= '<table role="presentation" class="bouton-zone" align="center" cellpadding="0" cellspacing="0" border="0"><tr>'
            . '<td class="bouton-case" align="center"><a class="bouton" href="' . esc_url($boutonLien) . '">' . esc_html($boutonTexte) . '</a></td></tr></table>';
    }

    $lien = lettre_lien_desinscription($contact['jeton'] ?? '', $campagne);
    $marque = function_exists(__NAMESPACE__ . '\texte') ? (texte('marque') ?: get_bloginfo('name')) : get_bloginfo('name');
    $corps = '<div class="message">' . $corps . '</div>'
        . '<p class="discret" style="margin-top:32px">Vous recevez cet e-mail parce que vous êtes client·e de ' . esc_html($marque)
        . ' ou inscrit·e à sa lettre. <a href="' . esc_url($lien) . '">Se désinscrire</a></p>';

    $html = function_exists(__NAMESPACE__ . '\habiller_mail') ? habiller_mail($titre, $corps) : "<html><body><h1>{$titre}</h1>{$corps}</body></html>";

    // Visuel d'ambiance (Noël, Black Friday…) sous le logo : app/lettre-evenements.php.
    $ambiance = (string) get_post_meta($campagne, '_us_ambiance', true);
    if ($ambiance !== '' && function_exists(__NAMESPACE__ . '\lettre_visuel_ambiance')) {
        $html = lettre_visuel_ambiance($html, $ambiance, $titre);
    }

    // Texte d'aperçu : la ligne grise qui suit l'objet dans la boîte de réception, caché dans l'e-mail.
    $apercu = trim((string) get_post_meta($campagne, '_us_apercu', true));
    if ($apercu !== '') {
        $cache = '<div style="display:none;max-height:0;overflow:hidden;opacity:0;mso-hide:all">' . esc_html($personnaliser($apercu)) . str_repeat('&#8203;&nbsp;', 40) . '</div>';
        $html = preg_replace('/<body[^>]*>/i', '$0' . $cache, $html, 1);
    }

    $entetes = ['Content-Type: text/html; charset=UTF-8'];
    $courriel = function_exists(__NAMESPACE__ . '\coordonnees') ? (string) (coordonnees()['courriel'] ?? '') : '';
    if (is_email($courriel)) {
        $entetes[] = 'Reply-To: ' . $marque . ' <' . $courriel . '>';
    }
    if (! $essai) {
        $entetes[] = 'List-Unsubscribe: <' . $lien . '>';
        $entetes[] = 'List-Unsubscribe-Post: List-Unsubscribe=One-Click';
    }

    return [($essai ? '[Essai] ' : '') . $objet, $html, $entetes];
}

/** Envoie la campagne à une adresse d'essai (le prénom de la personne connectée remplace {prenom}). */
function lettre_envoyer_essai(int $campagne, string $email): bool
{
    $moi = wp_get_current_user();
    [$objet, $html, $entetes] = lettre_mail($campagne, ['prenom' => $moi->first_name, 'jeton' => 'essai'], true);

    return wp_mail($email, $objet, $html, $entetes);
}

/** Groupes visés par une campagne ([] = tous les abonné·es). */
function lettre_cible(int $campagne): array
{
    return get_post_meta($campagne, '_us_cible', true) === 'groupes' ? array_values((array) get_post_meta($campagne, '_us_groupes', true)) : [];
}

/**
 * Lance l'envoi : la liste des destinataires est figée maintenant, le premier paquet part tout de suite,
 * la suite chaque minute. Retourne le nombre de destinataires, ou une erreur.
 */
function lettre_lancer(int $campagne): int|\WP_Error
{
    if (get_post_meta($campagne, '_us_etat', true)) {
        return new \WP_Error('deja', 'Cette campagne a déjà été envoyée.');
    }
    if (trim((string) get_post($campagne)?->post_title) === '') {
        return new \WP_Error('objet', 'Indiquez l\'objet de l\'e-mail.');
    }
    $cible = lettre_cible($campagne);
    if (get_post_meta($campagne, '_us_cible', true) === 'groupes' && ! $cible) {
        return new \WP_Error('groupes', 'Choisissez au moins un groupe.');
    }
    $ids = lettre_destinataires($cible);
    if (! $ids) {
        return new \WP_Error('vide', 'Aucun contact abonné dans ces groupes.');
    }

    update_post_meta($campagne, '_us_etat', 'en_cours');
    update_post_meta($campagne, '_us_file', $ids);
    update_post_meta($campagne, '_us_total', count($ids));
    update_post_meta($campagne, '_us_envoyes', 0);
    update_post_meta($campagne, '_us_echecs', 0);
    update_post_meta($campagne, '_us_echecs_adresses', []);
    update_post_meta($campagne, '_us_debut', current_time('mysql'));
    lettre_envoyer_lot($campagne);

    return count($ids);
}

/** Envoie le paquet suivant d'une campagne et programme le suivant s'il en reste. */
function lettre_envoyer_lot(int $campagne): void
{
    // Un seul envoi à la fois pour une campagne (l'action planifiée et un chargement de page peuvent se croiser).
    $verrou = 'us_lettre_verrou_' . $campagne;
    if (! add_option($verrou, time(), '', false)) {
        if (time() - (int) get_option($verrou) < 300) {
            return;
        }
        update_option($verrou, time(), false);
    }

    try {
        if (get_post_meta($campagne, '_us_etat', true) !== 'en_cours') {
            return;
        }
        $file = array_values((array) get_post_meta($campagne, '_us_file', true));
        $lot = array_splice($file, 0, LETTRE_LOT);
        // La file est raccourcie avant l'envoi : un paquet interrompu n'est jamais renvoyé en double.
        update_post_meta($campagne, '_us_file', $file);

        $envoyes = (int) get_post_meta($campagne, '_us_envoyes', true);
        $echecs = (int) get_post_meta($campagne, '_us_echecs', true);
        $adresses = (array) get_post_meta($campagne, '_us_echecs_adresses', true);
        foreach ($lot as $id) {
            $contact = lettre_contact((int) $id);
            if (! $contact || $contact['statut'] !== 'abonne') {
                continue; // désinscrit ou supprimé entre-temps
            }
            [$objet, $html, $entetes] = lettre_mail($campagne, $contact);
            if (wp_mail($contact['email'], $objet, $html, $entetes)) {
                $envoyes++;
            } else {
                $echecs++;
                $adresses[] = $contact['email'];
            }
        }
        update_post_meta($campagne, '_us_envoyes', $envoyes);
        update_post_meta($campagne, '_us_echecs', $echecs);
        update_post_meta($campagne, '_us_echecs_adresses', $adresses);

        if ($file) {
            if (function_exists('as_schedule_single_action')) {
                as_schedule_single_action(time() + MINUTE_IN_SECONDS, 'us_lettre_lot', [$campagne], 'us-lettre');
            } else {
                wp_schedule_single_event(time() + MINUTE_IN_SECONDS, 'us_lettre_lot', [$campagne]);
            }

            return;
        }
        update_post_meta($campagne, '_us_etat', 'envoyee');
        update_post_meta($campagne, '_us_fin', current_time('mysql'));
        delete_post_meta($campagne, '_us_file');
        wp_update_post(['ID' => $campagne, 'post_status' => 'publish']);
    } finally {
        delete_option($verrou);
    }
}

add_action('us_lettre_lot', fn ($campagne) => lettre_envoyer_lot((int) $campagne));

/** Nombre de personnes désinscrites depuis une campagne. */
function lettre_desinscriptions(int $campagne): int
{
    global $wpdb;

    return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . lettre_table() . ' WHERE desinscrit_campagne = %d', $campagne));
}

/*
|--------------------------------------------------------------------------
| Désinscription
|--------------------------------------------------------------------------
| Lien de chaque e-mail : /?lettre=desinscription&j=<jeton>&c=<campagne>. À l'ouverture, une page demande de
| confirmer (les antivirus des messageries ouvrent les liens tout seuls) ; la confirmation, ou l'appel en un clic
| des messageries (POST List-Unsubscribe=One-Click), désinscrit. La page passe avant la page d'attente.
*/

function lettre_lien_desinscription(string $jeton, int $campagne = 0): string
{
    return add_query_arg(array_filter(['lettre' => 'desinscription', 'j' => $jeton, 'c' => $campagne ?: null]), home_url('/'));
}

add_action('template_redirect', function (): void {
    if (($_GET['lettre'] ?? '') !== 'desinscription') {
        return;
    }
    global $wpdb;
    $jeton = preg_replace('/[^A-Za-z0-9]/', '', (string) ($_GET['j'] ?? ''));
    $id = strlen($jeton) === 32 ? (int) $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . lettre_table() . ' WHERE jeton = %s', $jeton)) : 0;
    $contact = $id ? lettre_contact($id) : null;

    $vue = ['titre' => 'Lien expiré', 'texte' => 'Ce lien de désinscription n\'est plus valable. Écrivez-nous et nous retirerons votre adresse.', 'confirmer' => false];
    if ($contact) {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            lettre_changer_statut([$contact['id']], 'desinscrit', (int) ($_GET['c'] ?? 0));
            $contact['statut'] = 'desinscrit';
        }
        $vue = $contact['statut'] === 'desinscrit'
            ? ['titre' => 'Vous êtes désinscrit·e', 'texte' => 'Vous ne recevrez plus notre lettre à l\'adresse ' . $contact['email'] . '.', 'confirmer' => false]
            : ['titre' => 'Se désinscrire', 'texte' => 'Vous ne recevrez plus notre lettre à l\'adresse ' . $contact['email'] . '.', 'confirmer' => true];
    }

    nocache_headers();
    header('X-Robots-Tag: noindex, nofollow');
    add_filter('wpseo_robots', fn () => 'noindex, nofollow', 99);
    add_filter('pre_get_document_title', fn () => $vue['titre'], 99);
    add_filter('wpseo_title', fn () => $vue['titre'], 99);
    add_filter('body_class', fn () => ['attente-page', 'attente-page-legale']);
    echo \Roots\view('lettre', $vue + ['action' => lettre_lien_desinscription($jeton, (int) ($_GET['c'] ?? 0))])->render();
    exit;
}, 0);
