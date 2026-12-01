<?php

/**
 * Menu « Lettre » de l'administration : Contacts, Campagnes, Nouvelle campagne, Importer.
 * Les données et l'envoi sont dans app/lettre.php ; ici, seulement les écrans et leurs actions.
 */

namespace App;

if (! is_admin()) {
    return;
}

/*
|--------------------------------------------------------------------------
| Menu
|--------------------------------------------------------------------------
*/

add_action('admin_menu', function (): void {
    $contacts = add_menu_page('Contacts de la lettre', 'Lettre', LETTRE_DROIT, 'us-lettre', __NAMESPACE__ . '\lettre_page_contacts', 'dashicons-email-alt', '3.1');
    add_submenu_page('us-lettre', 'Contacts de la lettre', 'Contacts', LETTRE_DROIT, 'us-lettre', __NAMESPACE__ . '\lettre_page_contacts');
    add_action("load-{$contacts}", __NAMESPACE__ . '\lettre_actions_groupees');
}, 9);

// Après la liste des campagnes, que WordPress ajoute lui-même (show_in_menu du type us_campagne).
add_action('admin_menu', function (): void {
    add_submenu_page('us-lettre', 'Nouvelle campagne', 'Nouvelle campagne', LETTRE_DROIT, 'post-new.php?post_type=us_campagne');
    add_submenu_page('us-lettre', 'Importer des contacts', 'Importer', LETTRE_DROIT, 'us-lettre-import', __NAMESPACE__ . '\lettre_page_import');
}, 11);

/** Message affiché au prochain écran (après une redirection). */
function lettre_avis(string $message, string $type = 'success'): void
{
    set_transient('us_lettre_avis_' . get_current_user_id(), [$message, $type], MINUTE_IN_SECONDS);
}

add_action('admin_notices', function (): void {
    $avis = get_transient('us_lettre_avis_' . get_current_user_id());
    if ($avis) {
        delete_transient('us_lettre_avis_' . get_current_user_id());
        printf('<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr($avis[1]), wp_kses_post($avis[0]));
    }
});

function lettre_url(array $args = []): string
{
    return add_query_arg($args, admin_url('admin.php?page=us-lettre'));
}

/** Pluriel simple : « 1 contact », « 3 contacts ». */
function lettre_nombre(int $n, string $singulier, string $pluriel): string
{
    return $n . ' ' . ($n > 1 ? $pluriel : $singulier);
}

add_action('admin_head', function (): void {
    $ecran = get_current_screen();
    if (! $ecran || ! str_contains($ecran->id, 'us-lettre') && $ecran->post_type !== 'us_campagne') {
        return;
    }
    echo '<style>
        .us-statut{display:inline-block;padding:2px 8px;border-radius:2px;font-size:12px;line-height:1.6}
        .us-statut-abonne{background:#e7efe8;color:#1F3124}.us-statut-a_verifier{background:#fbefd9;color:#7B4C0F}.us-statut-desinscrit{background:#f0f0f1;color:#50575e}
        .us-note{display:block;color:#787c82;font-size:12px;margin-top:3px}
        .us-groupe{display:inline-block;margin:0 4px 4px 0;padding:1px 6px;border:1px solid #dcdcde;border-radius:2px;font-size:12px}
        .column-email{width:30%;word-break:break-all}.column-statut{width:150px}.column-source,.column-cree{width:120px}
        .us-champs th{width:180px}.us-champs .regular-text{width:100%;max-width:28rem}
        .us-chiffres{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin:8px 0}.us-chiffres div{background:#f6f7f7;padding:8px}.us-chiffres strong{display:block;font-size:20px}
        #us_envoi .button{margin-top:6px}.us-essai input{width:100%}
        .us-cible label{display:block;margin:4px 0}.us-cible .us-groupes{margin-left:24px}
    </style>';
});

/*
|--------------------------------------------------------------------------
| Contacts : liste
|--------------------------------------------------------------------------
*/

require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';

class LettreContacts extends \WP_List_Table
{
    public function __construct()
    {
        parent::__construct(['singular' => 'contact', 'plural' => 'contacts', 'ajax' => false]);
    }

    /** Filtres de l'adresse en cours (statut, groupe, recherche). */
    public static function filtres(): array
    {
        return [
            'statut' => sanitize_key($_REQUEST['statut'] ?? ''),
            'groupes' => array_filter([sanitize_text_field(wp_unslash($_REQUEST['groupe'] ?? ''))]),
            'recherche' => sanitize_text_field(wp_unslash($_REQUEST['s'] ?? '')),
        ];
    }

    public function get_columns(): array
    {
        return ['cb' => '<input type="checkbox">', 'email' => 'E-mail', 'prenom' => 'Prénom', 'nom' => 'Nom', 'groupes' => 'Groupes',
            'statut' => 'Statut', 'source' => 'Arrivée par', 'cree' => 'Ajouté le'];
    }

    protected function get_sortable_columns(): array
    {
        return ['email' => ['email', false], 'prenom' => ['prenom', false], 'nom' => ['nom', false], 'statut' => ['statut', false],
            'source' => ['source', false], 'cree' => ['cree', true]];
    }

    public function prepare_items(): void
    {
        $parPage = 50;
        [$this->items, $total] = lettre_contacts(self::filtres(), $this->get_pagenum(), $parPage,
            sanitize_key($_REQUEST['orderby'] ?? 'cree'), sanitize_key($_REQUEST['order'] ?? 'desc'));
        $this->set_pagination_args(['total_items' => $total, 'per_page' => $parPage]);
        $this->_column_headers = [$this->get_columns(), [], $this->get_sortable_columns(), 'email'];
    }

    protected function get_views(): array
    {
        $comptes = lettre_compte_statuts();
        $actuel = sanitize_key($_REQUEST['statut'] ?? '');
        $vues = ['tous' => sprintf('<a href="%s"%s>Tous <span class="count">(%d)</span></a>', esc_url(lettre_url()), $actuel === '' ? ' class="current"' : '', array_sum($comptes))];
        foreach (LETTRE_STATUTS as $cle => $libelle) {
            $vues[$cle] = sprintf('<a href="%s"%s>%s <span class="count">(%d)</span></a>', esc_url(lettre_url(['statut' => $cle])), $actuel === $cle ? ' class="current"' : '', $libelle, $comptes[$cle]);
        }

        return $vues;
    }

    protected function get_bulk_actions(): array
    {
        return ['abonner' => 'Valider (abonner)', 'desinscrire' => 'Désinscrire', 'supprimer' => 'Supprimer'];
    }

    protected function extra_tablenav($position): void
    {
        if ($position !== 'top') {
            return;
        }
        $actuel = sanitize_text_field(wp_unslash($_REQUEST['groupe'] ?? ''));
        echo '<div class="alignleft actions"><select name="groupe"><option value="">Tous les groupes</option>';
        foreach (array_keys(lettre_groupes()) as $groupe) {
            printf('<option value="%s"%s>%s</option>', esc_attr($groupe), selected($actuel, $groupe, false), esc_html($groupe));
        }
        echo '</select>';
        submit_button('Filtrer', '', 'filtrer', false);
        printf(' <a class="button" href="%s">Exporter en CSV</a></div>', esc_url(wp_nonce_url(add_query_arg(['action' => 'us_lettre_export'] + array_filter([
            'statut' => sanitize_key($_REQUEST['statut'] ?? ''), 'groupe' => $actuel, 's' => sanitize_text_field(wp_unslash($_REQUEST['s'] ?? '')),
        ]), admin_url('admin-post.php')), 'us_lettre_export')));
    }

    public function no_items(): void
    {
        echo 'Aucun contact. <a href="' . esc_url(admin_url('admin.php?page=us-lettre-import')) . '">Importer une liste</a>';
    }

    protected function column_cb($item): string
    {
        return '<input type="checkbox" name="contacts[]" value="' . (int) $item['id'] . '">';
    }

    protected function column_email($item): string
    {
        $lien = fn (string $faire) => wp_nonce_url(admin_url("admin-post.php?action=us_lettre_contact&faire={$faire}&id={$item['id']}"), "us_lettre_contact_{$item['id']}");
        $actions = ['modifier' => '<a href="' . esc_url(lettre_url(['modifier' => $item['id']])) . '">Modifier</a>'];
        if ($item['statut'] === 'a_verifier') {
            $actions['abonner'] = '<a href="' . esc_url($lien('abonner')) . '">Valider</a>';
        } elseif ($item['statut'] === 'desinscrit') {
            $actions['abonner'] = '<a href="' . esc_url($lien('abonner')) . '" onclick="return confirm(\'Réabonner seulement si la personne l’a demandé. Continuer ?\')">Réabonner</a>';
        }
        if ($item['statut'] !== 'desinscrit') {
            $actions['desinscrire'] = '<a href="' . esc_url($lien('desinscrire')) . '">Désinscrire</a>';
        }
        $actions['delete'] = '<a class="submitdelete" href="' . esc_url($lien('supprimer')) . '" onclick="return confirm(\'Supprimer ce contact ?\')">Supprimer</a>';

        return '<strong><a href="' . esc_url(lettre_url(['modifier' => $item['id']])) . '">' . esc_html($item['email']) . '</a></strong>' . $this->row_actions($actions);
    }

    protected function column_groupes($item): string
    {
        return implode('', array_map(fn ($g) => '<span class="us-groupe">' . esc_html($g) . '</span>', $item['groupes']));
    }

    protected function column_statut($item): string
    {
        $html = '<span class="us-statut us-statut-' . esc_attr($item['statut']) . '">' . esc_html(LETTRE_STATUTS[$item['statut']] ?? $item['statut']) . '</span>';
        if ($item['note'] !== '') {
            $html .= '<span class="us-note">' . esc_html($item['note']) . '</span>';
        }
        if ($item['statut'] === 'desinscrit' && $item['desinscrit']) {
            $html .= '<span class="us-note">le ' . esc_html(mysql2date('j M Y', $item['desinscrit'])) . '</span>';
        }

        return $html;
    }

    protected function column_source($item): string
    {
        return esc_html(LETTRE_SOURCES[$item['source']] ?? $item['source']);
    }

    protected function column_cree($item): string
    {
        return esc_html(mysql2date('j M Y', $item['cree']));
    }

    protected function column_default($item, $colonne): string
    {
        return esc_html((string) ($item[$colonne] ?? ''));
    }
}

/** Actions groupées de la liste (avant l'affichage, pour pouvoir rediriger). */
function lettre_actions_groupees(): void
{
    $table = new LettreContacts();
    $action = $table->current_action();
    $ids = array_map('intval', (array) ($_REQUEST['contacts'] ?? []));
    if (! $action || ! $ids) {
        // Formulaire de filtre envoyé en GET : on nettoie l'adresse.
        if (isset($_GET['_wpnonce']) || isset($_GET['filtrer'])) {
            wp_safe_redirect(lettre_url(array_filter([
                'statut' => sanitize_key($_GET['statut'] ?? ''),
                'groupe' => sanitize_text_field(wp_unslash($_GET['groupe'] ?? '')),
                's' => sanitize_text_field(wp_unslash($_GET['s'] ?? '')),
                'orderby' => sanitize_key($_GET['orderby'] ?? ''),
                'order' => sanitize_key($_GET['order'] ?? ''),
            ])));
            exit;
        }

        return;
    }
    check_admin_referer('bulk-contacts');
    $n = match ($action) {
        'supprimer' => lettre_supprimer($ids),
        'abonner' => lettre_changer_statut($ids, 'abonne'),
        'desinscrire' => lettre_changer_statut($ids, 'desinscrit'),
        default => 0,
    };
    $faits = ['supprimer' => 'supprimé', 'abonner' => 'abonné', 'desinscrire' => 'désinscrit'];
    lettre_avis(lettre_nombre($n, 'contact ' . ($faits[$action] ?? 'modifié'), 'contacts ' . ($faits[$action] ?? 'modifié') . 's') . '.');
    wp_safe_redirect(wp_get_referer() ?: lettre_url());
    exit;
}

add_action('admin_post_us_lettre_contact', function (): void {
    $id = (int) ($_GET['id'] ?? 0);
    if (! current_user_can(LETTRE_DROIT)) {
        wp_die('Action non autorisée.');
    }
    check_admin_referer("us_lettre_contact_{$id}");
    $contact = lettre_contact($id);
    $faire = sanitize_key($_GET['faire'] ?? '');
    if ($contact) {
        match ($faire) {
            'supprimer' => lettre_supprimer([$id]),
            'abonner' => lettre_changer_statut([$id], 'abonne'),
            'desinscrire' => lettre_changer_statut([$id], 'desinscrit'),
            default => null,
        };
        $messages = ['supprimer' => 'supprimé', 'abonner' => 'abonné', 'desinscrire' => 'désinscrit'];
        lettre_avis(esc_html($contact['email']) . ' : ' . ($messages[$faire] ?? 'inchangé') . '.');
    }
    $retour = wp_get_referer() ?: lettre_url();
    wp_safe_redirect($faire === 'supprimer' && str_contains($retour, 'modifier=') ? lettre_url() : $retour);
    exit;
});

/*
|--------------------------------------------------------------------------
| Contacts : page (liste, ajout, modification)
|--------------------------------------------------------------------------
*/

function lettre_page_contacts(): void
{
    if (isset($_GET['modifier']) || isset($_GET['ajouter'])) {
        lettre_page_contact((int) ($_GET['modifier'] ?? 0));

        return;
    }
    $table = new LettreContacts();
    $table->prepare_items();
    $abonnes = lettre_compte_statuts()['abonne'];
    ?>
    <div class="wrap">
      <h1 class="wp-heading-inline">Contacts de la lettre</h1>
      <a class="page-title-action" href="<?= esc_url(lettre_url(['ajouter' => 1])) ?>">Ajouter un contact</a>
      <a class="page-title-action" href="<?= esc_url(admin_url('admin.php?page=us-lettre-import')) ?>">Importer</a>
      <a class="page-title-action" href="<?= esc_url(admin_url('post-new.php?post_type=us_campagne')) ?>">Nouvelle campagne</a>
      <hr class="wp-header-end">
      <p><?= esc_html(lettre_nombre($abonnes, 'contact abonné reçoit', 'contacts abonnés reçoivent')) ?> les campagnes. Les contacts « À vérifier » n'en reçoivent pas tant qu'on ne les a pas validés.</p>
      <?php $table->views(); ?>
      <form method="get">
        <input type="hidden" name="page" value="us-lettre">
        <?php if (! empty($_REQUEST['statut'])) : ?><input type="hidden" name="statut" value="<?= esc_attr(sanitize_key($_REQUEST['statut'])) ?>"><?php endif; ?>
        <?php $table->search_box('Rechercher', 'us-lettre'); ?>
        <?php $table->display(); ?>
      </form>
    </div>
    <?php
}

function lettre_page_contact(int $id): void
{
    $contact = $id ? lettre_contact($id) : null;
    if ($id && ! $contact) {
        echo '<div class="wrap"><h1>Contact introuvable</h1><p><a href="' . esc_url(lettre_url()) . '">Retour aux contacts</a></p></div>';

        return;
    }
    $c = $contact ?? ['email' => '', 'prenom' => '', 'nom' => '', 'statut' => 'abonne', 'groupes' => [], 'note' => '', 'source' => 'manuel'];
    $saisie = get_transient('us_lettre_saisie_' . get_current_user_id());
    if ($saisie) {
        delete_transient('us_lettre_saisie_' . get_current_user_id());
        $c = array_merge($c, $saisie);
    }
    ?>
    <div class="wrap">
      <h1><?= $contact ? esc_html($contact['email']) : 'Ajouter un contact' ?></h1>
      <p><a href="<?= esc_url(lettre_url()) ?>">← Tous les contacts</a></p>
      <form method="post" action="<?= esc_url(admin_url('admin-post.php')) ?>">
        <input type="hidden" name="action" value="us_lettre_enregistrer">
        <input type="hidden" name="id" value="<?= (int) $id ?>">
        <?php wp_nonce_field('us_lettre_enregistrer'); ?>
        <table class="form-table us-champs" role="presentation">
          <tr><th><label for="us-email">Adresse e-mail</label></th><td><input class="regular-text" type="email" id="us-email" name="email" value="<?= esc_attr($c['email']) ?>" required></td></tr>
          <tr><th><label for="us-prenom">Prénom</label></th><td><input class="regular-text" type="text" id="us-prenom" name="prenom" value="<?= esc_attr($c['prenom']) ?>"></td></tr>
          <tr><th><label for="us-nom">Nom</label></th><td><input class="regular-text" type="text" id="us-nom" name="nom" value="<?= esc_attr($c['nom']) ?>"></td></tr>
          <tr><th><label for="us-statut">Statut</label></th><td>
            <select id="us-statut" name="statut">
              <?php foreach (LETTRE_STATUTS as $cle => $libelle) : ?>
                <option value="<?= esc_attr($cle) ?>" <?php selected($c['statut'], $cle); ?>><?= esc_html($libelle) ?></option>
              <?php endforeach; ?>
            </select>
            <p class="description">Ne réabonner une personne désinscrite que si elle l'a demandé.</p>
          </td></tr>
          <tr><th>Groupes</th><td>
            <?php foreach (array_keys(lettre_groupes()) as $groupe) : ?>
              <label style="display:block;margin-bottom:4px"><input type="checkbox" name="groupes[]" value="<?= esc_attr($groupe) ?>" <?php checked(in_array($groupe, $c['groupes'], true)); ?>> <?= esc_html($groupe) ?></label>
            <?php endforeach; ?>
            <input class="regular-text" type="text" name="nouveau_groupe" placeholder="Nouveau groupe" style="margin-top:6px">
          </td></tr>
          <tr><th><label for="us-note">Note</label></th><td><input class="regular-text" type="text" id="us-note" name="note" value="<?= esc_attr($c['note']) ?>"></td></tr>
          <?php if ($contact) : ?>
            <tr><th>Arrivée</th><td><?= esc_html((LETTRE_SOURCES[$contact['source']] ?? $contact['source']) . ', le ' . mysql2date('j F Y', $contact['cree'])) ?></td></tr>
          <?php endif; ?>
        </table>
        <?php submit_button($contact ? 'Enregistrer' : 'Ajouter le contact'); ?>
      </form>
    </div>
    <?php
}

add_action('admin_post_us_lettre_enregistrer', function (): void {
    if (! current_user_can(LETTRE_DROIT)) {
        wp_die('Action non autorisée.');
    }
    check_admin_referer('us_lettre_enregistrer');
    $id = (int) ($_POST['id'] ?? 0);
    $donnees = wp_unslash($_POST);
    $donnees['groupes'] = array_merge((array) ($donnees['groupes'] ?? []), [(string) ($donnees['nouveau_groupe'] ?? '')]);
    $resultat = lettre_enregistrer($donnees, $id);
    if (is_wp_error($resultat)) {
        lettre_avis($resultat->get_error_message(), 'error');
        set_transient('us_lettre_saisie_' . get_current_user_id(), array_intersect_key($donnees, array_flip(['email', 'prenom', 'nom', 'statut', 'note'])), MINUTE_IN_SECONDS);
        wp_safe_redirect(lettre_url($id ? ['modifier' => $id] : ['ajouter' => 1]));
        exit;
    }
    lettre_avis($id ? 'Contact enregistré.' : 'Contact ajouté.');
    wp_safe_redirect(lettre_url());
    exit;
});

/** Export CSV (séparateur « ; » et BOM : s'ouvre tel quel dans Excel). Respecte le filtre en cours. */
add_action('admin_post_us_lettre_export', function (): void {
    if (! current_user_can(LETTRE_DROIT)) {
        wp_die('Action non autorisée.');
    }
    check_admin_referer('us_lettre_export');
    [$contacts] = lettre_contacts(LettreContacts::filtres(), 1, 0, 'email', 'ASC');
    nocache_headers();
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="contacts-lettre-' . wp_date('Y-m-d') . '.csv"');
    $sortie = fopen('php://output', 'w');
    fwrite($sortie, "\xEF\xBB\xBF");
    fputcsv($sortie, ['E-mail', 'Prénom', 'Nom', 'Statut', 'Groupes', 'Arrivée par', 'Ajouté le', 'Note'], ';', '"', '\\');
    foreach ($contacts as $c) {
        fputcsv($sortie, [$c['email'], $c['prenom'], $c['nom'], LETTRE_STATUTS[$c['statut']] ?? $c['statut'], implode(', ', $c['groupes']),
            LETTRE_SOURCES[$c['source']] ?? $c['source'], $c['cree'], $c['note']], ';', '"', '\\');
    }
    fclose($sortie);
    exit;
});

/*
|--------------------------------------------------------------------------
| Import
|--------------------------------------------------------------------------
*/

function lettre_page_import(): void
{
    ?>
    <div class="wrap">
      <h1>Importer des contacts</h1>
      <p>Une adresse par ligne, ou un export CSV (Shopify, Mailchimp, tableur) avec une colonne « Email ». Les colonnes prénom, nom et consentement sont reprises si elles existent.</p>
      <p>Les doublons sont ignorés. Une adresse déjà présente garde son statut : une personne désinscrite le reste. Les adresses qui semblent fausses arrivent « À vérifier ».</p>
      <form method="post" enctype="multipart/form-data" action="<?= esc_url(admin_url('admin-post.php')) ?>">
        <input type="hidden" name="action" value="us_lettre_import">
        <?php wp_nonce_field('us_lettre_import'); ?>
        <table class="form-table us-champs" role="presentation">
          <tr><th><label for="us-fichier">Fichier</label></th><td><input type="file" id="us-fichier" name="fichier" accept=".csv,.txt,text/csv,text/plain"></td></tr>
          <tr><th><label for="us-texte">Ou adresses collées</label></th><td><textarea id="us-texte" name="texte" rows="10" class="large-text code"></textarea></td></tr>
          <tr><th><label for="us-groupe">Groupe</label></th><td>
            <select id="us-groupe" name="groupe">
              <?php foreach (array_keys(lettre_groupes()) as $groupe) : ?>
                <option value="<?= esc_attr($groupe) ?>" <?php selected($groupe, LETTRE_GROUPE_SHOPIFY); ?>><?= esc_html($groupe) ?></option>
              <?php endforeach; ?>
            </select>
            <input class="regular-text" type="text" name="nouveau_groupe" placeholder="Ou nouveau groupe" style="margin-left:6px;max-width:16rem">
          </td></tr>
        </table>
        <?php submit_button('Importer'); ?>
      </form>
    </div>
    <?php
}

add_action('admin_post_us_lettre_import', function (): void {
    if (! current_user_can(LETTRE_DROIT)) {
        wp_die('Action non autorisée.');
    }
    check_admin_referer('us_lettre_import');
    $texte = (string) wp_unslash($_POST['texte'] ?? '');
    if (! empty($_FILES['fichier']['tmp_name']) && is_uploaded_file($_FILES['fichier']['tmp_name'])) {
        $texte .= "\n" . (string) file_get_contents($_FILES['fichier']['tmp_name']);
    }
    if (! mb_check_encoding($texte, 'UTF-8')) {
        $texte = mb_convert_encoding($texte, 'UTF-8', 'Windows-1252');
    }
    $groupe = trim(sanitize_text_field(wp_unslash($_POST['nouveau_groupe'] ?? ''))) ?: sanitize_text_field(wp_unslash($_POST['groupe'] ?? LETTRE_GROUPE_SHOPIFY));
    $lignes = lettre_lire_import(trim($texte));
    if (! $lignes) {
        lettre_avis('Aucune adresse trouvée.', 'error');
        wp_safe_redirect(admin_url('admin.php?page=us-lettre-import'));
        exit;
    }
    $b = lettre_importer($lignes, $groupe, $groupe === LETTRE_GROUPE_FORMULAIRE ? 'formulaire' : 'import');
    $phrases = array_filter([
        $b['cree'] ? lettre_nombre($b['cree'], 'contact ajouté', 'contacts ajoutés') . ' au groupe « ' . esc_html($groupe) . ' »' : '',
        $b['a_verifier'] ? 'dont ' . $b['a_verifier'] . ' à vérifier' : '',
        $b['complete'] ? lettre_nombre($b['complete'], 'déjà présent', 'déjà présents') . ' (groupe ajouté)' : '',
        $b['doublon'] ? lettre_nombre($b['doublon'], 'doublon ignoré', 'doublons ignorés') : '',
        $b['invalide'] ? lettre_nombre($b['invalide'], 'adresse invalide', 'adresses invalides') : '',
    ]);
    lettre_avis(ucfirst(implode(', ', $phrases)) . '.');
    wp_safe_redirect(lettre_url($b['a_verifier'] ? ['statut' => 'a_verifier'] : []));
    exit;
});

/*
|--------------------------------------------------------------------------
| Campagnes : écran de rédaction
|--------------------------------------------------------------------------
| Éditeur classique (HTML simple, lisible par les messageries). La boîte « Publier » est remplacée par « Envoi » :
| enregistrer, aperçu, essai, envoi à tous ou à des groupes. Une campagne envoyée montre son bilan.
*/

add_filter('use_block_editor_for_post_type', fn ($bloc, $type) => $type === 'us_campagne' ? false : $bloc, 10, 2);
add_filter('enter_title_here', fn ($texte, $post) => $post->post_type === 'us_campagne' ? 'Objet de l\'e-mail' : $texte, 10, 2);

add_action('add_meta_boxes_us_campagne', function (\WP_Post $post): void {
    remove_meta_box('submitdiv', 'us_campagne', 'side');
    remove_meta_box('slugdiv', 'us_campagne', 'normal');
    add_meta_box('us_envoi', 'Envoi', __NAMESPACE__ . '\lettre_boite_envoi', 'us_campagne', 'side', 'high');
    add_meta_box('us_cible', 'Destinataires', __NAMESPACE__ . '\lettre_boite_cible', 'us_campagne', 'side', 'default');
    add_meta_box('us_reglages', 'Titre, aperçu et bouton', __NAMESPACE__ . '\lettre_boite_reglages', 'us_campagne', 'normal', 'high');
});

add_action('edit_form_after_title', function (\WP_Post $post): void {
    if ($post->post_type === 'us_campagne') {
        echo '<p class="description" style="margin:8px 0 0">Écrivez {prenom} pour mettre le prénom du contact (retiré quand on ne le connaît pas). Le lien de désinscription est ajouté en bas de l\'e-mail.</p>';
    }
});

function lettre_boite_reglages(\WP_Post $post): void
{
    $v = fn (string $cle) => esc_attr((string) get_post_meta($post->ID, $cle, true));
    wp_nonce_field('us_campagne', 'us_campagne_nonce');
    ?>
    <table class="form-table us-champs" role="presentation">
      <tr><th><label for="us-ambiance">Visuel d'en-tête</label></th><td>
        <select id="us-ambiance" name="us_ambiance">
          <option value="">Aucun</option>
          <?php foreach (AMBIANCES as $cle => $libelle) : ?>
            <option value="<?= esc_attr($cle) ?>" <?php selected(get_post_meta($post->ID, '_us_ambiance', true), $cle); ?>><?= esc_html($libelle) ?></option>
          <?php endforeach; ?>
        </select>
        <p class="description">Bande illustrée sous le logo, aux couleurs de l'ambiance du bandeau.</p></td></tr>
      <tr><th><label for="us-titre">Grand titre</label></th><td><input class="regular-text" id="us-titre" name="us_titre" value="<?= $v('_us_titre') ?>" placeholder="Reprend l'objet si vide"></td></tr>
      <tr><th><label for="us-apercu">Texte d'aperçu</label></th><td><input class="regular-text" id="us-apercu" name="us_apercu" value="<?= $v('_us_apercu') ?>" maxlength="140">
        <p class="description">Ligne grise affichée après l'objet dans la boîte de réception.</p></td></tr>
      <tr><th><label for="us-bouton-texte">Bouton</label></th><td>
        <input class="regular-text" id="us-bouton-texte" name="us_bouton_texte" value="<?= $v('_us_bouton_texte') ?>" placeholder="Texte, par exemple : Découvrir les nouveautés" style="margin-bottom:6px"><br>
        <input class="regular-text" type="url" name="us_bouton_lien" value="<?= $v('_us_bouton_lien') ?>" placeholder="<?= esc_attr(home_url('/nouveautes/')) ?>">
      </td></tr>
    </table>
    <?php
}

function lettre_boite_cible(\WP_Post $post): void
{
    $cible = get_post_meta($post->ID, '_us_cible', true) ?: 'tous';
    $choisis = (array) get_post_meta($post->ID, '_us_groupes', true);
    $verrou = get_post_meta($post->ID, '_us_etat', true) ? ' disabled' : '';
    $groupes = lettre_groupes();
    ?>
    <div class="us-cible">
      <label><input type="radio" name="us_cible" value="tous" <?php checked($cible, 'tous'); ?><?= $verrou ?>> Tous les abonnés (<?= (int) lettre_compte_statuts()['abonne'] ?>)</label>
      <label><input type="radio" name="us_cible" value="groupes" <?php checked($cible, 'groupes'); ?><?= $verrou ?>> Certains groupes :</label>
      <div class="us-groupes">
        <?php foreach ($groupes as $groupe => $n) : ?>
          <label><input type="checkbox" name="us_groupes[]" value="<?= esc_attr($groupe) ?>" <?php checked(in_array($groupe, $choisis, true)); ?><?= $verrou ?>> <?= esc_html($groupe) ?> (<?= (int) $n ?>)</label>
        <?php endforeach; ?>
      </div>
    </div>
    <?php
}

function lettre_boite_envoi(\WP_Post $post): void
{
    $etat = (string) get_post_meta($post->ID, '_us_etat', true);
    $statut = in_array($post->post_status, ['auto-draft', 'draft', ''], true) ? 'draft' : $post->post_status;
    echo '<input type="hidden" name="post_status" value="' . esc_attr($statut) . '"><input type="hidden" name="original_post_status" value="' . esc_attr($post->post_status) . '">';

    if ($etat) {
        $chiffre = fn (string $cle) => (int) get_post_meta($post->ID, $cle, true);
        $echecs = (array) get_post_meta($post->ID, '_us_echecs_adresses', true);
        if ($etat === 'en_cours') {
            printf('<p><strong>Envoi en cours</strong> : %d sur %d. La suite part par paquets de %d chaque minute. <a href="%s">Actualiser</a></p>',
                $chiffre('_us_envoyes') + $chiffre('_us_echecs'), $chiffre('_us_total'), LETTRE_LOT, esc_url(get_edit_post_link($post->ID)));
        } else {
            printf('<p><strong>Envoyée</strong> le %s.</p>', esc_html(mysql2date('j F Y à H:i', (string) get_post_meta($post->ID, '_us_fin', true))));
        }
        printf('<div class="us-chiffres"><div><strong>%d</strong>envoyés</div><div><strong>%d</strong>échecs</div><div><strong>%d</strong>destinataires</div><div><strong>%d</strong>désinscriptions</div></div>',
            $chiffre('_us_envoyes'), $chiffre('_us_echecs'), $chiffre('_us_total'), lettre_desinscriptions($post->ID));
        if ($echecs) {
            echo '<p class="description">Non envoyés : ' . esc_html(implode(', ', $echecs)) . '</p>';
        }
        echo '<p><input type="submit" name="save" class="button" value="Enregistrer"> ';
        printf('<a class="button" href="%s">Dupliquer</a></p>', esc_url(lettre_lien_duplication($post->ID)));

        return;
    }
    $moi = wp_get_current_user()->user_email;
    ?>
    <p><input type="submit" name="save" class="button" value="Enregistrer le brouillon">
      <?php if ($post->post_status !== 'auto-draft') : ?>
        <a class="button" target="_blank" href="<?= esc_url(wp_nonce_url(admin_url('admin-post.php?action=us_lettre_apercu&campagne=' . $post->ID), 'us_lettre_apercu_' . $post->ID)) ?>">Aperçu</a>
      <?php endif; ?>
    </p>
    <hr>
    <p class="us-essai"><label for="us-essai">Envoyer un essai à</label><br>
      <input type="email" id="us-essai" name="us_essai_adresse" value="<?= esc_attr($moi) ?>">
      <input type="submit" name="us_essai" class="button" value="Envoyer l'essai">
    </p>
    <hr>
    <p><strong id="us-compte">…</strong></p>
    <?php
    $programme = (int) get_post_meta($post->ID, '_us_programme', true);
    $propose = (int) get_post_meta($post->ID, '_us_programme_propose', true);
    $erreur = (string) get_post_meta($post->ID, '_us_programme_erreur', true);
    if ($erreur !== '') {
        echo '<p class="description" style="color:#b32d2e">L\'envoi programmé n\'est pas parti : ' . esc_html($erreur) . '</p>';
    }
    ?>
    <?php if ($programme) : ?>
      <p><strong>Programmée le <?= esc_html(wp_date('j F Y à H:i', $programme)) ?>.</strong> Les destinataires sont choisis à ce moment-là.</p>
      <p><input type="submit" name="us_deprogrammer" class="button" value="Annuler la programmation"></p>
    <?php else : ?>
      <p><input type="submit" name="us_envoyer" id="us-envoyer" class="button button-primary button-large" value="Envoyer maintenant"></p>
      <p class="us-essai"><label for="us-programme">Ou programmer l'envoi le</label><br>
        <input type="datetime-local" id="us-programme" name="us_programme" value="<?= esc_attr($propose > time() ? wp_date('Y-m-d\TH:i', $propose) : '') ?>">
        <input type="submit" name="us_programmer" class="button" value="Programmer">
      </p>
    <?php endif; ?>
    <p class="description">Un envoi parti ne peut pas être annulé. Le texte est enregistré avant.</p>
    <script>
    (() => {
      const form = document.getElementById('post');
      const compte = document.getElementById('us-compte');
      let n = 0;
      const actualiser = () => {
        const donnees = new FormData();
        donnees.append('action', 'us_lettre_compte');
        donnees.append('_ajax_nonce', <?= wp_json_encode(wp_create_nonce('us_lettre_compte')) ?>);
        donnees.append('cible', form.querySelector('[name="us_cible"]:checked')?.value || 'tous');
        form.querySelectorAll('[name="us_groupes[]"]:checked').forEach((c) => donnees.append('groupes[]', c.value));
        fetch(ajaxurl, { method: 'POST', body: donnees, credentials: 'same-origin' }).then((r) => r.json()).then((r) => {
          n = r.data || 0;
          compte.textContent = n + (n > 1 ? ' destinataires' : ' destinataire');
        });
      };
      form.addEventListener('change', (e) => { if (e.target.name === 'us_cible' || e.target.name === 'us_groupes[]') actualiser(); });
      document.getElementById('us-envoyer')?.addEventListener('click', (e) => {
        if (!n || !confirm('Envoyer cette campagne à ' + n + (n > 1 ? ' contacts' : ' contact') + ' maintenant ?')) e.preventDefault();
      });
      actualiser();
    })();
    </script>
    <?php
}

add_action('wp_ajax_us_lettre_compte', function (): void {
    check_ajax_referer('us_lettre_compte');
    if (! current_user_can(LETTRE_DROIT)) {
        wp_send_json_error();
    }
    $groupes = ($_POST['cible'] ?? '') === 'groupes' ? array_map('sanitize_text_field', wp_unslash((array) ($_POST['groupes'] ?? []))) : [];
    $n = ($_POST['cible'] ?? '') === 'groupes' && ! $groupes ? 0 : count(lettre_destinataires($groupes));
    wp_send_json_success($n);
});

/** Enregistre les réglages, puis envoie l'essai ou lance la campagne selon le bouton cliqué. */
add_action('save_post_us_campagne', function (int $id, \WP_Post $post): void {
    static $enCours = false;
    if ($enCours || wp_is_post_revision($id) || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)
        || ! isset($_POST['us_campagne_nonce']) || ! wp_verify_nonce($_POST['us_campagne_nonce'], 'us_campagne') || ! current_user_can(LETTRE_DROIT)) {
        return;
    }
    $enCours = true;
    $p = wp_unslash($_POST);
    update_post_meta($id, '_us_titre', sanitize_text_field($p['us_titre'] ?? ''));
    update_post_meta($id, '_us_apercu', sanitize_text_field($p['us_apercu'] ?? ''));
    update_post_meta($id, '_us_bouton_texte', sanitize_text_field($p['us_bouton_texte'] ?? ''));
    update_post_meta($id, '_us_bouton_lien', esc_url_raw($p['us_bouton_lien'] ?? ''));
    update_post_meta($id, '_us_ambiance', isset(AMBIANCES[$p['us_ambiance'] ?? '']) ? $p['us_ambiance'] : '');
    if (! get_post_meta($id, '_us_etat', true)) {
        update_post_meta($id, '_us_cible', ($p['us_cible'] ?? '') === 'groupes' ? 'groupes' : 'tous');
        update_post_meta($id, '_us_groupes', array_values(array_map('sanitize_text_field', (array) ($p['us_groupes'] ?? []))));
    }

    if (isset($p['us_essai'])) {
        $adresse = sanitize_email($p['us_essai_adresse'] ?? '');
        if (! is_email($adresse)) {
            lettre_avis('Adresse d\'essai invalide.', 'error');
        } elseif (lettre_envoyer_essai($id, $adresse)) {
            lettre_avis('Essai envoyé à ' . esc_html($adresse) . '.');
        } else {
            lettre_avis('L\'essai n\'est pas parti : vérifiez le réglage SMTP du site.', 'error');
        }
    } elseif (isset($p['us_programmer'])) {
        $quand = \DateTimeImmutable::createFromFormat('Y-m-d\TH:i', (string) ($p['us_programme'] ?? ''), wp_timezone());
        $resultat = $quand ? lettre_programmer($id, $quand->getTimestamp()) : new \WP_Error('date', 'Choisissez la date et l\'heure de l\'envoi.');
        lettre_avis(is_wp_error($resultat) ? $resultat->get_error_message() : 'Envoi programmé le ' . esc_html(wp_date('j F Y à H:i', $quand->getTimestamp())) . '.', is_wp_error($resultat) ? 'error' : 'success');
    } elseif (isset($p['us_deprogrammer'])) {
        lettre_deprogrammer($id);
        lettre_avis('Programmation annulée : la campagne reste en brouillon.');
    } elseif (isset($p['us_envoyer'])) {
        lettre_deprogrammer($id);
        $resultat = lettre_lancer($id);
        if (is_wp_error($resultat)) {
            lettre_avis($resultat->get_error_message(), 'error');
        } else {
            $reste = $resultat > LETTRE_LOT ? ' Les premiers sont partis, la suite part chaque minute.' : '';
            lettre_avis('Campagne lancée : ' . lettre_nombre($resultat, 'destinataire', 'destinataires') . '.' . $reste);
        }
    }
    $enCours = false;
}, 10, 2);

// Pas de « Article mis à jour » de WordPress par-dessus nos messages.
add_filter('post_updated_messages', function ($messages) {
    $messages['us_campagne'] = array_fill(0, 11, 'Campagne enregistrée.');
    $messages['us_campagne'][0] = '';

    return $messages;
});

/** Aperçu de l'e-mail dans un nouvel onglet, tel qu'il partira (avec le prénom de la personne connectée). */
add_action('admin_post_us_lettre_apercu', function (): void {
    $id = (int) ($_GET['campagne'] ?? 0);
    if (! current_user_can(LETTRE_DROIT)) {
        wp_die('Action non autorisée.');
    }
    check_admin_referer('us_lettre_apercu_' . $id);
    [, $html] = lettre_mail($id, ['prenom' => wp_get_current_user()->first_name, 'jeton' => 'essai'], true);
    echo $html; // phpcs:ignore -- e-mail complet, déjà échappé à sa construction
    exit;
});

/*
|--------------------------------------------------------------------------
| Campagnes : liste
|--------------------------------------------------------------------------
*/

add_filter('manage_us_campagne_posts_columns', fn () => ['cb' => '<input type="checkbox">', 'title' => 'Objet', 'us_cible' => 'Destinataires', 'us_etat' => 'État', 'us_bilan' => 'Bilan']);

add_action('manage_us_campagne_posts_custom_column', function (string $colonne, int $id): void {
    $etat = (string) get_post_meta($id, '_us_etat', true);
    $chiffre = fn (string $cle) => (int) get_post_meta($id, $cle, true);
    switch ($colonne) {
        case 'us_cible':
            $groupes = lettre_cible($id);
            echo esc_html($groupes ? implode(', ', $groupes) : 'Tous les abonnés');
            break;
        case 'us_etat':
            echo match ($etat) {
                'en_cours' => esc_html("En cours : {$chiffre('_us_envoyes')} sur {$chiffre('_us_total')}"),
                'envoyee' => 'Envoyée le ' . esc_html(mysql2date('j F Y', (string) get_post_meta($id, '_us_fin', true))),
                default => ($programme = (int) get_post_meta($id, '_us_programme', true)) ? 'Programmée le ' . esc_html(wp_date('j F Y à H:i', $programme)) : 'Brouillon',
            };
            break;
        case 'us_bilan':
            if ($etat) {
                echo esc_html(lettre_nombre($chiffre('_us_envoyes'), 'envoyé', 'envoyés') . ' · ' . lettre_nombre($chiffre('_us_echecs'), 'échec', 'échecs') . ' · ' . lettre_nombre(lettre_desinscriptions($id), 'désinscription', 'désinscriptions'));
            }
            break;
    }
}, 10, 2);

add_filter('views_edit-us_campagne', fn ($vues) => array_map(fn ($v) => str_replace(['Publiées', 'Publiés', 'Publié'], 'Envoyées', $v), $vues));
add_filter('display_post_states', fn ($etats, $post) => $post->post_type === 'us_campagne' ? [] : $etats, 10, 2);

add_filter('post_row_actions', function ($actions, $post) {
    if ($post->post_type === 'us_campagne') {
        unset($actions['inline hide-if-no-js'], $actions['view']);
        $actions['dupliquer'] = '<a href="' . esc_url(lettre_lien_duplication($post->ID)) . '">Dupliquer</a>';
    }

    return $actions;
}, 10, 2);

function lettre_lien_duplication(int $id): string
{
    return wp_nonce_url(admin_url('admin-post.php?action=us_lettre_dupliquer&campagne=' . $id), 'us_lettre_dupliquer_' . $id);
}

/** Copie une campagne en brouillon (texte, titre, bouton, destinataires), pour un nouvel envoi. */
add_action('admin_post_us_lettre_dupliquer', function (): void {
    $id = (int) ($_GET['campagne'] ?? 0);
    if (! current_user_can(LETTRE_DROIT)) {
        wp_die('Action non autorisée.');
    }
    check_admin_referer('us_lettre_dupliquer_' . $id);
    $source = get_post($id);
    if (! $source || $source->post_type !== 'us_campagne') {
        wp_die('Campagne introuvable.');
    }
    $copie = wp_insert_post(['post_type' => 'us_campagne', 'post_status' => 'draft', 'post_title' => $source->post_title, 'post_content' => $source->post_content]);
    foreach (['_us_titre', '_us_apercu', '_us_bouton_texte', '_us_bouton_lien', '_us_cible', '_us_groupes', '_us_ambiance'] as $cle) {
        update_post_meta($copie, $cle, get_post_meta($id, $cle, true));
    }
    lettre_avis('Copie créée en brouillon.');
    wp_safe_redirect(get_edit_post_link($copie, 'url'));
    exit;
});
