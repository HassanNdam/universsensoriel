<?php

/**
 * Fonctions d'aide du thème : pictos, coordonnées, menu, données d'une fiche produit.
 */

namespace App;

use Illuminate\Support\Facades\Vite;

/** Pluriel d'une famille olfactive : « Parfums floraux », « Parfums boisés ». */
function famille_au_pluriel(string $nom): string
{
    $bas = mb_strtolower($nom);

    return match ($bas) {
        'floral' => 'floraux',
        'fougère' => 'fougère',
        default => $bas . 's',
    };
}

/** Picto au trait fin (1,2 px), sans remplissage, comme les filets du logo. */
function icone(string $nom, int $taille = 24, string $classe = ''): string
{
    $traces = [
        'recherche' => '<circle cx="11" cy="11" r="6.5"/><path d="m16 16 4.5 4.5"/>',
        'compte' => '<circle cx="12" cy="8" r="3.6"/><path d="M4.5 20.5c.8-4 3.8-6 7.5-6s6.700 2 7.500 6"/>',
        'panier' => '<path d="M5 8h14l-1 12H6L5 8Z"/><path d="M9 8V6.500a3 3 0 0 1 6 0V8"/>',
        'menu' => '<path d="M3.500 7h17M3.500 12h17M3.500 17h17"/>',
        'fermer' => '<path d="m5.500 5.500 13 13M18.500 5.500l-13 13"/>',
        'chevron' => '<path d="m8 10 4 4 4-4"/>',
        'document' => '<path d="M6.500 3h7.500l4 4v14h-11.500z"/><path d="M14 3v4h4"/><path d="M9.500 12h5M9.500 15.500h5"/>',
        'telecharger' => '<path d="M12 4v11m-4.500-4.500L12 15l4.500-4.500"/><path d="M5 19.500h14"/>',
        'fleche' => '<path d="M4 12h16M14 6l6 6-6 6"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'moins' => '<path d="M5 12h14"/>',
        'filtres' => '<path d="M4 7h10M18 7h2M4 17h2M10 17h10"/><circle cx="16" cy="7" r="2"/><circle cx="8" cy="17" r="2"/>',
        'livraison' => '<path d="M2.500 6.500h11v10h-11zM13.500 9.500h4l3 3.500v3.500h-7z"/><circle cx="7" cy="17.500" r="1.800"/><circle cx="17" cy="17.500" r="1.800"/>',
        'cadenas' => '<rect x="5" y="10.500" width="14" height="9.500" rx="1"/><path d="M8 10.500V8a4 4 0 0 1 8 0v2.500"/>',
        'boutique' => '<path d="M4 9.500 5.500 4h13L20 9.500M4 9.500V20h16V9.500M4 9.500c0 1.500 1.200 2.500 2.700 2.500s2.600-1 2.600-2.500c0 1.500 1.200 2.500 2.700 2.500s2.700-1 2.700-2.500c0 1.500 1.100 2.500 2.600 2.500S20 11 20 9.500M10 20v-5h4v5"/>',
        'goutte' => '<path d="M12 3.500c3 3.800 5.500 6.700 5.500 10a5.500 5.500 0 0 1-11 0c0-3.300 2.500-6.200 5.500-10Z"/>',
        'feuille' => '<path d="M5 19c0-8 5-13.500 14.500-14.500C19 13 14 19 5 19Zm0 0 8-8"/>',
        'fleur' => '<circle cx="12" cy="12" r="2.200"/><path d="M12 9.800c-2-2.300-1.500-5.300 0-6.300 1.500 1 2 4 0 6.300Zm0 4.400c2 2.300 1.500 5.300 0 6.300-1.500-1-2-4 0-6.300Zm2.200-2.200c2.300-2 5.300-1.500 6.300 0-1 1.500-4 2-6.300 0Zm-4.400 0c-2.300 2-5.300 1.500-6.300 0 1-1.500 4-2 6.300 0Z"/>',
        'echange' => '<path d="M4 8h13l-3-3M20 16H7l3 3"/>',
        'cadeau' => '<path d="M4 10h16v10H4zM3 7h18v3H3zM12 7v13M12 7c-1.500-3.500-5.500-3.500-5.500-1.200C6.500 7 9 7 12 7Zm0 0c1.500-3.500 5.500-3.500 5.500-1.200C17.500 7 15 7 12 7Z"/>',
        'whatsapp' => '<path d="M4 20l1.300-4.200A8 8 0 1 1 8.400 19L4 20Z"/><path d="M9.300 8.500c-.5 1.800 2.700 5.500 5.300 6l1.200-1.300-1.800-1.200-.9.700c-.9-.4-1.700-1.200-2.100-2.100l.7-.9-1.100-1.800-1.300.6Z"/>',
        'telephone' => '<path d="M5 4h4l1.500 4.500-2 1.500a11 11 0 0 0 5.500 5.500l1.500-2L20 15v4c0 .6-.4 1-1 1A15 15 0 0 1 4 5c0-.6.400-1 1-1Z"/>',
        'courriel' => '<rect x="3.500" y="6" width="17" height="12" rx="1"/><path d="m4 7 8 6 8-6"/>',
        'pyramide-tete' => '<path d="M12 4 3.500 20h17L12 4Z"/><path d="M9.300 9h5.400" stroke-width="2.400"/>',
        'pyramide-coeur' => '<path d="M12 4 3.500 20h17L12 4Z"/><path d="M7.200 13.500h9.600" stroke-width="2.400"/>',
        'pyramide-fond' => '<path d="M12 4 3.500 20h17L12 4Z"/><path d="M5 18h14" stroke-width="2.400"/>',
        'sablier' => '<path d="M7 3.500h10M7 20.500h10M8 3.500c0 4.500 4 5.500 4 8.500s-4 4-4 8.500M16 3.500c0 4.500-4 5.500-4 8.500s4 4 4 8.500"/>',
        'etoile' => '<path d="M12 2.500c.6 5.400 3.100 8.400 9.500 9.500-6.400 1.100-8.900 4.100-9.500 9.500-.6-5.400-3.100-8.400-9.500-9.500 6.400-1.100 8.900-4.100 9.500-9.500Z"/>',
        'instagram' => '<rect x="4" y="4" width="16" height="16" rx="4.500"/><circle cx="12" cy="12" r="3.600"/><circle cx="16.700" cy="7.300" r=".6"/>',
        'facebook' => '<path d="M14 21v-7.500h2.600l.4-3H14V8.700c0-.9.300-1.500 1.600-1.500H17V4.500c-.300 0-1.200-.1-2.200-.1-2.200 0-3.700 1.300-3.700 3.800v2.300H8.500v3h2.600V21"/>',
        'tiktok' => '<path d="M13.800 3.500v11.700a3.900 3.900 0 1 1-3.900-3.900"/><path d="M13.800 3.500c.4 2.800 2.200 4.600 5 4.900"/>',
        // Réseaux sociaux (RESEAUX, app/reglages.php) : formes simplifiées, au même trait.
        'youtube' => '<rect x="2.500" y="5.500" width="19" height="13" rx="4"/><path d="m10 9.200 4.800 2.800-4.800 2.800Z"/>',
        'pinterest' => '<circle cx="12" cy="12" r="8.500"/><path d="M12.600 7.200c-2.700 0-4.300 1.900-4.300 3.900 0 1 .5 1.900 1.200 2.200M10.700 20.300l1.600-6.600M11.900 14.800c.4.300.9.400 1.400.4 2.100 0 3.500-1.800 3.500-4 0-2.300-1.800-4-4.200-4"/>',
        'snapchat' => '<path d="M12 3.500c-2.800 0-4.600 2-4.600 4.700v2.300l-1.500.5c-.5.200-.5.800 0 1l1.300.5c-.6 1.700-1.800 3-3.400 3.600.3.700 1.300 1 2.400 1.100l.4 1.300c1.200-.2 2 0 2.900.6.800.5 1.500.9 2.500.9s1.700-.4 2.500-.9c.9-.6 1.700-.8 2.900-.6l.4-1.300c1.100-.1 2.100-.4 2.400-1.100-1.600-.6-2.800-1.900-3.400-3.600l1.300-.5c.5-.2.5-.8 0-1l-1.500-.5V8.200c0-2.700-1.800-4.700-4.600-4.700Z"/>',
        'telegram' => '<path d="M20.500 4.500 3.500 11.100l5.200 1.900 1.900 5.900 3-3.600 4.400 3.200Z"/><path d="m8.700 13 8.800-6.300"/>',
        'x' => '<path d="M4 4h4.300l11.700 16h-4.300Z"/><path d="m19.300 4-6.200 7M10.900 13l-6.200 7"/>',
        'threads' => '<path d="M16.300 10.600c-.6-2.300-2.200-3.400-4.300-3.400-2.500 0-4.400 1.900-4.400 4.800 0 3 1.900 4.900 4.500 4.900 2.200 0 3.800-1.300 3.800-3 0-1.600-1.300-2.500-3.200-2.500-1.500 0-2.500.8-2.500 1.800s.9 1.700 1.900 1.700c2.200 0 3.300-1.900 3.300-4.700"/><path d="M19.400 8.400C18.300 5.300 15.600 3.500 12 3.500 7.200 3.500 3.500 6.700 3.500 12s3.700 8.500 8.500 8.500c2.900 0 5.300-1.200 6.700-3.300"/>',
        'linkedin' => '<rect x="3.500" y="3.500" width="17" height="17" rx="2.500"/><path d="M8 10.500V16M8 7.700v.1M11.500 16v-5.500M11.500 13c0-1.600 1-2.600 2.300-2.600s2.200.9 2.200 2.600V16"/>',
        'bluesky' => '<path d="M12 11c-1.600-3.100-5.400-6.500-7-6.500-1.200 0-1.500 1-1.500 1.800 0 .8.4 4.400.7 5.200.9 2.700 3.600 3 5.300 2.700-3 .5-4.400 2.200-2.600 4 2.300 2.300 4 .5 5.100-2.500 1.100 3 2.800 4.800 5.100 2.500 1.800-1.800.4-3.500-2.600-4 1.700.3 4.400 0 5.300-2.700.3-.8.7-4.400.7-5.200 0-.8-.3-1.800-1.500-1.800-1.600 0-5.400 3.400-7 6.500Z"/>',
        'twitch' => '<path d="M5 3.500h15.500V14l-4 4H13l-3 3v-3H6V7Z"/><path d="M11 8v4M15.500 8v4"/>',
        'spotify' => '<circle cx="12" cy="12" r="8.500"/><path d="M7.300 9.600c3-.9 6.600-.6 9.300 1M7.900 12.700c2.500-.7 5.300-.4 7.400.8M8.500 15.600c2-.5 3.900-.3 5.600.6"/>',
        'google' => '<path d="M19.600 12.200c0-.6-.1-1.200-.2-1.700H12v3.300h4.300c-.4 1.900-2 3.400-4.300 3.400a5.200 5.200 0 1 1 3.300-9.200"/>',
        'lien' => '<path d="M10 14a4 4 0 0 0 5.700 0l3-3A4 4 0 0 0 13 5.300l-1 1"/><path d="M14 10a4 4 0 0 0-5.700 0l-3 3a4 4 0 0 0 5.700 5.700l1-1"/>',
        'coche' => '<path d="m5 12.500 4.500 4.500L19 7.500"/>',
        'globe' => '<circle cx="12" cy="12" r="8.500"/><path d="M3.500 12h17M12 3.500c2.400 2.500 3.600 5.300 3.600 8.500s-1.200 6-3.600 8.500c-2.400-2.500-3.600-5.300-3.600-8.500S9.600 6 12 3.500Z"/>',
    ];
    if (! isset($traces[$nom])) {
        return '';
    }

    return sprintf(
        '<svg class="icone %s" width="%d" height="%d" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">%s</svg>',
        esc_attr($classe), $taille, $taille, $traces[$nom]
    );
}

/** Adresse d'une image du thème (resources/images). */
function image(string $fichier): string
{
    return Vite::asset("resources/images/{$fichier}");
}

/** Balise <img> d'un visuel du thème, avec dimensions (pas de saut de mise en page). */
function visuel(string $nom, string $alt, array $attributs = []): string
{
    $chemin = get_theme_file_path("resources/images/site/{$nom}.webp");
    $taille = is_file($chemin) ? getimagesize($chemin) : [0, 0];
    $attributs += ['loading' => 'lazy', 'decoding' => 'async'];
    $html = '';
    foreach ($attributs as $cle => $valeur) {
        $html .= sprintf(' %s="%s"', $cle, esc_attr($valeur));
    }

    return sprintf('<img src="%s" alt="%s" width="%d" height="%d"%s>', esc_url(image("site/{$nom}.webp")), esc_attr($alt), $taille[0], $taille[1], $html);
}

/**
 * Coordonnées de la Maison, saisies dans Univers Sensoriel › Coordonnées (app/reglages.php) :
 * elles alimentent pied de page, contact, pages légales et données structurées.
 */
function coordonnees(): array
{
    return [
        'courriel' => sanitize_email(texte('courriel')),
        'telephone' => texte('telephone'),
        'whatsapp' => preg_replace('/\D+/', '', texte('whatsapp')),
        'boutiques' => array_map(fn ($b) => $b + ['ville' => '', 'pays' => '', 'enseigne' => '', 'adresse' => '', 'telephone' => '', 'telephone_2' => '', 'mention' => '']
            + ['horaires' => []], array_map(fn ($b) => ['horaires' => array_values(array_filter((array) ($b['horaires'] ?? []), 'is_array'))] + $b, lignes('boutiques', ['ville', 'enseigne']))),
    ];
}

/**
 * Comptes sur les réseaux (Univers Sensoriel › Coordonnées › Réseaux sociaux, une ligne par compte) :
 * [[nom, adresse, picto], …] dans l'ordre de la liste, sans les lignes sans adresse valable.
 * Nom : celui saisi, sinon celui du réseau sans précision (« WhatsApp », « Google »), sinon le site du lien.
 */
function reseaux(): array
{
    $reseaux = [];
    foreach (lignes('reseaux', ['adresse']) as $ligne) {
        $url = esc_url_raw(trim((string) $ligne['adresse']));
        $cle = isset(RESEAUX[$ligne['reseau'] ?? '']) ? $ligne['reseau'] : 'lien';
        if (! $url || ! str_starts_with($url, 'http')) {
            continue;
        }
        $nom = trim((string) ($ligne['nom'] ?? '')) ?: ($cle === 'lien'
            ? preg_replace('/^www\./', '', (string) wp_parse_url($url, PHP_URL_HOST))
            : trim(preg_replace('/\s*\(.*\)$/', '', RESEAUX[$cle])));
        $reseaux[] = [$nom, $url, $cle];
    }

    return $reseaux;
}

/**
 * « Notre boutique », ou « Nos boutiques » quand les adresses saisies dans Univers Sensoriel › Coordonnées sont dans
 * plusieurs villes (deux points de retrait à Metz restent « Notre boutique »).
 */
function boutiques_titre(): string
{
    return count(array_unique(array_column(coordonnees()['boutiques'], 'ville'))) > 1 ? 'Nos boutiques' : 'Notre boutique';
}

/** Nom affiché d'une boutique ou d'un point de retrait (« Borny », « Gare de Metz »), à défaut sa ville. */
function boutique_nom(array $b): string
{
    return $b['enseigne'] ?: $b['ville'];
}

/** Ligne sous le nom : l'adresse, à défaut « ville, pays » (ou le pays seul quand la ville sert déjà de nom). */
function boutique_lieu(array $b): string
{
    return $b['adresse'] ?: implode(', ', array_filter($b['enseigne'] ? [$b['ville'], $b['pays']] : [$b['pays']]));
}

/** Lien tel: d'un numéro écrit avec des espaces. */
function lien_telephone(string $numero): string
{
    return 'tel:' . preg_replace('/[^+\d]/', '', $numero);
}

/**
 * Formulaire Forminator (« contact », « newsletter »), rendu par son shortcode.
 * Les identifiants sont rangés dans l'option « us_formulaires » par scripts/formulaires.php.
 */
function formulaire(string $cle): string
{
    $id = (int) (get_option('us_formulaires', [])[$cle] ?? 0);

    return $id && shortcode_exists('forminator_form') ? do_shortcode('[forminator_form id="' . $id . '"]') : '';
}

/** Lien WhatsApp avec un message prérempli : celui du réglage $message (wa_message, wa_conseil, wa_commande), ou un texte libre. */
function lien_whatsapp(string $message = 'wa_message', array $reperes = []): string
{
    $texte = isset(reglages_champs()[$message]) ? texte($message, $reperes) : $message;

    return 'https://wa.me/' . coordonnees()['whatsapp'] . ($texte !== '' ? '?text=' . rawurlencode($texte) : '');
}

/** Garanties affichées au-dessus du pied de page et sur la fiche produit : [[icone, titre, texte], …]. */
function reassurances(): array
{
    return array_map(
        fn ($g) => [(string) ($g['icone'] ?? ''), completer((string) ($g['titre'] ?? '')), completer((string) ($g['texte'] ?? ''))],
        lignes('garanties', ['titre', 'texte'])
    );
}

/** Tuiles « Nos univers » de l'accueil : [slug du rayon => [terme, texte, image, alt]]. Leur photo sert aussi dans le menu. */
function univers(): array
{
    static $univers = null;
    if ($univers === null) {
        $univers = [];
        // Photo d'origine d'un univers, gardée tant qu'aucune photo n'est choisie dans l'administration.
        $origine = array_column(reglages_champs()['univers'][2], 'image', 'rayon');
        foreach (lignes('univers', ['rayon']) as $ligne) {
            if ($terme = rayon($ligne['rayon'])) {
                $univers[$terme->slug] = [
                    'terme' => $terme, 'texte' => (string) ($ligne['texte'] ?? ''),
                    'image' => ($ligne['image'] ?? '') ?: ($origine[$terme->slug] ?? ''), 'alt' => (string) ($ligne['alt'] ?? ''),
                ];
            }
        }
    }

    return $univers;
}

/**
 * Menu principal : les quatre univers, leurs rayons publiés et une colonne « à explorer ».
 * Construit depuis les catégories : un rayon ajouté dans l'admin apparaît tout seul.
 */
function menu_principal(): array
{
    static $menu = null;
    if ($menu !== null || ! taxonomy_exists('product_cat')) {
        return $menu ?? [];
    }
    $visuels = univers();
    $menu = [];
    $univers = get_terms(['taxonomy' => 'product_cat', 'parent' => 0, 'hide_empty' => true, 'meta_key' => 'order', 'orderby' => 'meta_value_num']);
    foreach (is_array($univers) ? $univers : [] as $terme) {
        // Nouveautés a son entrée à part (header.blade.php). WooCommerce lui donne un ordre quand elle est créée
        // depuis l'administration (import en ligne) : sans ce filtre, elle passerait pour un univers.
        if ($terme->slug === 'nouveautes') {
            continue;
        }
        $rayons = get_terms(['taxonomy' => 'product_cat', 'parent' => $terme->term_id, 'hide_empty' => true, 'meta_key' => 'order', 'orderby' => 'meta_value_num']);
        $explorer = [];
        if ($terme->slug === 'parfums' && taxonomy_exists('pa_famille-olfactive')) {
            $familles = get_terms(['taxonomy' => 'pa_famille-olfactive', 'hide_empty' => true, 'orderby' => 'count', 'order' => 'DESC', 'number' => 8]);
            foreach (is_array($familles) ? $familles : [] as $famille) {
                $explorer[] = ['titre' => $famille->name, 'url' => get_term_link($famille)];
            }
        }
        $menu[] = [
            'titre' => $terme->name,
            'slug' => $terme->slug,
            'url' => get_term_link($terme),
            'accroche' => get_term_meta($terme->term_id, '_us_accroche', true),
            'rayons' => array_map(fn ($r) => ['titre' => $r->name, 'url' => get_term_link($r), 'nombre' => $r->count], is_array($rayons) ? $rayons : []),
            'explorer' => $explorer,
            'visuel' => $visuels[$terme->slug]['image'] ?? '',
        ];
    }

    return $menu;
}

/** Données d'affichage d'une fiche : sous-titre, numéro, notes, familles, pour qui. */
function fiche(\WC_Product $produit): array
{
    // Une carte appelle fiche() plusieurs fois (carte, image) : calculée une fois par produit et par page.
    static $memoire = [];
    $id = $produit->get_id();
    if (isset($memoire[$id])) {
        return $memoire[$id];
    }
    // get_the_terms() lit le cache des termes (rempli en une fois pour toute une liste de produits),
    // là où wp_get_post_terms() interroge la base à chaque appel. Même ordre : par nom.
    $termes = fn (string $taxonomie) => taxonomy_exists($taxonomie) && is_array($t = get_the_terms($id, $taxonomie)) ? $t : [];
    $familles = $termes('pa_famille-olfactive');
    $genre = $termes('pa_genre');
    $gamme = $termes('pa_gamme');
    // Rayons : les sous-rayons d'abord (parent le plus grand), comme orderby parent DESC.
    $rayons = $termes('product_cat');
    usort($rayons, fn ($a, $b) => $b->parent <=> $a->parent);
    $rayon = is_array($rayons) && $rayons ? $rayons[0] : null;
    foreach (is_array($rayons) ? $rayons : [] as $r) {
        if ($r->parent && ! str_starts_with($r->slug, 'collection-')) {
            $rayon = $r;
            break;
        }
    }
    $notes = get_post_meta($id, '_us_notes', true);

    return $memoire[$id] = [
        'sous_titre' => (string) get_post_meta($id, '_us_sous_titre', true),
        'reference' => (string) get_post_meta($id, '_us_reference', true),
        'notes' => is_array($notes) ? $notes : [],
        'familles' => is_array($familles) ? $familles : [],
        'genre' => is_array($genre) && $genre ? $genre[0]->name : '',
        'gamme' => is_array($gamme) && $gamme ? $gamme[0]->name : '',
        'rayon' => $rayon,
        'parfum' => $rayon && in_array($rayon->slug, ['parfums-femme', 'parfums-homme', 'collection-mytologik', 'parfums-enfant'], true),
    ];
}

/** Vrai si l'image est un packshot détouré (fond transparent) : le thème lui donne un fond et une ombre. */
function est_detoure(int $imageId): bool
{
    return $imageId && get_post_meta($imageId, '_us_detoure', true) === '1';
}

/** Image d'un produit, avec le nom du produit en texte alternatif quand le visuel est partagé entre fiches. */
function image_produit(\WC_Product $produit, string $taille = 'medium', array $attributs = [], ?int $imageId = null): string
{
    $imageId = $imageId ?? (int) $produit->get_image_id();
    if (! $imageId) {
        return '<span class="visuel-absent" aria-hidden="true">' . icone('etoile', 40) . '</span>';
    }
    $infos = fiche($produit);
    $alt = trim($produit->get_name() . ($infos['sous_titre'] ? ', ' . mb_strtolower($infos['sous_titre']) : ''));
    $attributs += ['alt' => $alt, 'loading' => 'lazy', 'decoding' => 'async', 'class' => est_detoure($imageId) ? 'est-detoure' : 'est-photo'];

    return wp_get_attachment_image($imageId, $taille, false, $attributs);
}

/**
 * Prix de départ d'un produit : [montant, vrai si toutes les déclinaisons ont ce prix]. Sans l'échantillon (3 ml),
 * qui ferait croire à un prix de flacon. Montant '' si le produit n'a pas de prix.
 */
function prix_depart(\WC_Product $produit): array
{
    if (! $produit->is_type('variable')) {
        return [$produit->get_price(), true];
    }
    $prix = $produit->get_variation_prices(true)['price'] ?? [];
    // Formats de toutes les déclinaisons lus en une requête, pas une par déclinaison.
    update_meta_cache('post', array_keys($prix));
    $flacons = array_filter($prix, fn ($montant, $id) => ! preg_match('/^[1-5] ?ml$/i', (string) get_post_meta($id, '_us_format', true)), ARRAY_FILTER_USE_BOTH);

    return [$flacons ? min($flacons) : $produit->get_variation_price('min', true), $prix && min($prix) === max($prix)];
}

/** Prix court d'une carte : « À partir de 11,90 € » pour un produit à formats, le prix seul si toutes les teintes l'ont. */
function prix_carte(\WC_Product $produit): string
{
    if ($produit->is_type('variable')) {
        [$min, $unique] = prix_depart($produit);

        return $min === '' ? '' : ($unique ? '' : '<span class="prix-des">À partir de</span> ') . wc_price($min);
    }

    return $produit->get_price_html();
}

/**
 * Photos d'une liste de produits (principale et photo au survol) lues en deux requêtes, avant d'afficher les cartes :
 * sinon chaque carte lit sa photo puis ses métadonnées une à une.
 */
function amorcer_images(array $produits): array
{
    $ids = [];
    foreach ($produits as $produit) {
        if ($produit instanceof \WC_Product) {
            $ids[] = (int) $produit->get_image_id();
            $ids[] = (int) get_post_meta($produit->get_parent_id() ?: $produit->get_id(), 'survol_essai', true);
        }
    }
    if ($ids = array_values(array_unique(array_filter($ids)))) {
        _prime_post_caches($ids, false, true);
    }

    return $produits;
}

// Pages de liste (boutique, rayons, recherche) : les photos des produits de la page, d'un coup.
add_action('loop_start', function ($requete) {
    if ($requete->is_main_query() && ! is_admin() && $requete->posts && function_exists('wc_get_product')
        && in_array(get_post_type($requete->posts[0]), ['product'], true)) {
        amorcer_images(array_filter(array_map('wc_get_product', $requete->posts)));
    }
});

/** Produits publiés d'un rayon (slug), les produits vedettes d'abord. */
function produits_rayon(string|array $slugs, int $nombre = 8, array $exclure = []): array
{
    return amorcer_images(wc_get_products([
        'status' => 'publish', 'limit' => $nombre, 'category' => (array) $slugs, 'exclude' => $exclure,
        'orderby' => 'menu_order', 'order' => 'ASC', 'stock_status' => 'instock',
    ]));
}

function produits_vedettes(string|array $slugs, int $nombre = 8): array
{
    $vedettes = wc_get_products([
        'status' => 'publish', 'limit' => $nombre, 'category' => (array) $slugs, 'featured' => true, 'orderby' => 'menu_order', 'order' => 'ASC',
    ]);
    if (count($vedettes) < $nombre) {
        $vedettes = array_merge($vedettes, produits_rayon($slugs, $nombre - count($vedettes), array_map(fn ($p) => $p->get_id(), $vedettes)));
    }

    return amorcer_images($vedettes);
}

/** Fil d'Ariane : [[titre, url], …], la page courante en dernier (sans lien). */
function fil_ariane(): array
{
    $fil = [['Accueil', home_url('/')]];
    if (function_exists('is_product') && is_product()) {
        $infos = fiche(wc_get_product(get_the_ID()));
        if ($infos['rayon']) {
            foreach (array_reverse(get_ancestors($infos['rayon']->term_id, 'product_cat')) as $parent) {
                $terme = get_term($parent, 'product_cat');
                $fil[] = [$terme->name, get_term_link($terme)];
            }
            $fil[] = [$infos['rayon']->name, get_term_link($infos['rayon'])];
        }
        $fil[] = [get_the_title(), ''];
    } elseif (function_exists('is_product_taxonomy') && is_product_taxonomy()) {
        $terme = get_queried_object();
        if ($terme->taxonomy === 'product_cat') {
            foreach (array_reverse(get_ancestors($terme->term_id, 'product_cat')) as $parent) {
                $p = get_term($parent, 'product_cat');
                $fil[] = [$p->name, get_term_link($p)];
            }
        } else {
            $fil[] = ['Parfums', get_term_link('parfums', 'product_cat')];
        }
        $fil[] = [$terme->name, ''];
    } elseif (function_exists('is_shop') && is_shop()) {
        $fil[] = [is_search() ? 'Recherche' : (page_offres() ? texte('offres_titre') : 'Boutique'), ''];
    } elseif (is_page()) {
        $fil[] = [get_the_title(), ''];
    }

    return $fil;
}

/**
 * Moyens de paiement affichés dans le pied de page : seulement ceux qui sont activés dans WooCommerce (Stripe).
 * Une carte activée vaut Visa, Mastercard, CB et American Express ; le paiement express vaut Apple Pay et Google Pay.
 * Renvoie [[fichier de resources/images/paiement, nom], …].
 */
function moyens_de_paiement(): array
{
    static $liste = null;
    if ($liste !== null) {
        return $liste;
    }
    $liste = [];
    if (! function_exists('WC') || ! WC()->payment_gateways()) {
        return $liste;
    }
    $actifs = array_filter(WC()->payment_gateways()->payment_gateways(), fn ($passerelle) => $passerelle->enabled === 'yes');
    if (isset($actifs['stripe'])) {
        array_push($liste, ['visa', 'Visa'], ['mastercard', 'Mastercard'], ['cartes-bancaires', 'CB'], ['american-express', 'American Express']);
        if ($actifs['stripe']->get_option('express_checkout', 'no') === 'yes') {
            array_push($liste, ['apple-pay', 'Apple Pay'], ['google-pay', 'Google Pay']);
        }
    }
    foreach (['stripe_klarna' => ['klarna', 'Klarna'], 'stripe_bancontact' => ['bancontact', 'Bancontact']] as $passerelle => $moyen) {
        if (isset($actifs[$passerelle])) {
            $liste[] = $moyen;
        }
    }

    return $liste;
}
