<?php

/**
 * Photos d'essai : le produit porté ou appliqué (lèvres, visage, yeux, bras, texture).
 *
 * - Carte produit : au survol, la photo du produit laisse place à la photo d'essai (champ « Photo au survol » de la
 *   fiche, colonne de droite dans l'administration). Sans photo choisie, la carte ne change pas.
 * - Fiche : les photos d'essai sont dans sa galerie, comme les autres.
 *
 * Premier remplissage (maquillage, 01/12/2026) : importer_essais() reprend scripts/catalogue/essais/essais.json
 * (préparé par scripts/catalogue/essais.py) ; en local par le seed, en ligne par app/mises-a-jour.php.
 */

namespace App;

add_action('acf/init', function () {
    if (! function_exists('acf_add_local_field_group')) {
        return;
    }
    acf_add_local_field_group([
        'key' => 'group_us_photo_survol',
        'title' => 'Photo au survol',
        'position' => 'side',
        'location' => [[['param' => 'post_type', 'operator' => '==', 'value' => 'product']]],
        'fields' => [[
            'key' => 'field_us_survol_essai', 'name' => 'survol_essai', 'label' => 'Photo au survol', 'type' => 'image',
            'return_format' => 'id', 'preview_size' => 'thumbnail', 'library' => 'all',
            'instructions' => 'Affichée sur la carte du produit au passage de la souris : le produit porté ou appliqué. Vide : la carte garde sa photo.',
        ]],
    ]);
});

/** Photo au survol d'un produit (d'une déclinaison : celle de son produit), 0 sans photo. */
function image_survol(\WC_Product $produit): int
{
    $id = (int) get_post_meta($produit->get_parent_id() ?: $produit->get_id(), 'survol_essai', true);

    return $id && wp_attachment_is_image($id) ? $id : 0;
}

/**
 * Ajoute les photos d'essai de $liste ([{slug, survol, galerie}], fichiers relatifs à $dossier) : galerie complétée
 * (sans doublon, après les photos déjà là), photo au survol posée si la fiche n'en a pas encore. Une fiche absente
 * est passée. $secondes > 0 : s'arrête après ce délai. Renvoie le nombre de fiches restant à traiter.
 */
function importer_essais(array $liste, string $dossier, int $secondes = 0): int
{
    $debut = microtime(true);
    foreach (array_values($liste) as $rang => $essai) {
        if ($secondes > 0 && microtime(true) - $debut > $secondes) {
            return count($liste) - $rang;
        }
        $page = get_page_by_path($essai['slug'], OBJECT, 'product');
        $produit = $page ? wc_get_product($page->ID) : null;
        if (! $produit) {
            continue;
        }
        $alt = $produit->get_name() . ', photo d\'essai | Univers Sensoriel';
        $galerie = array_map('intval', $produit->get_gallery_image_ids());
        $ajouts = [];
        foreach ($essai['galerie'] as $fichier) {
            $id = import_media($dossier, $fichier, $alt);
            if ($id && $id !== (int) $produit->get_image_id() && ! in_array($id, $galerie, true)) {
                $galerie[] = $ajouts[] = $id;
            }
        }
        if ($ajouts) {
            $produit->set_gallery_image_ids($galerie);
            $produit->save();
        }
        $survol = import_media($dossier, $essai['survol'], $alt);
        if ($survol && ! get_post_meta($page->ID, 'survol_essai', true)) {
            update_post_meta($page->ID, 'survol_essai', $survol);
            update_post_meta($page->ID, '_survol_essai', 'field_us_survol_essai');
        }
    }

    return 0;
}
