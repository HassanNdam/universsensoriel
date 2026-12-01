<?php

/**
 * Visuels d'en-tête des e-mails d'événement (menu Lettre) : une image par ambiance du bandeau, avec les mêmes
 * couleurs, illustrations et particules que le bandeau du site (app/bandeau.php, resources/css/bandeau.css).
 * Les messageries n'affichent pas le SVG : chaque ambiance est photographiée en PNG par Chrome sans fenêtre.
 *
 * Sortie : resources/images/mail/evenement-<ambiance>.png (1200 × 210, affichée en 600 × 105), puis `npm run build`.
 * À relancer après un changement d'illustration ou de couleur du bandeau, ou l'ajout d'une ambiance :
 *   php vendor/wp-cli/wp-cli/php/boot-fs.php eval-file scripts/lettre-visuels.php
 */

$theme = get_theme_file_path();
$manifeste = json_decode((string) file_get_contents("$theme/public/build/manifest.json"), true);
$css = $manifeste['resources/css/app.css']['file'] ?? null;
if (! $css) {
    WP_CLI::error('Feuille de style compilée introuvable : lancer npm run build dans le thème.');
}
$css = 'file:///' . str_replace('\\', '/', "$theme/public/build/$css");

$chrome = null;
foreach (['C:/Program Files/Google/Chrome/Application/chrome.exe', 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', '/usr/bin/google-chrome', '/usr/bin/chromium'] as $chemin) {
    if (is_file($chemin)) {
        $chrome = $chemin;
        break;
    }
}
if (! $chrome) {
    WP_CLI::error('Chrome ou Edge introuvable.');
}

$dossier = get_temp_dir() . 'lettre-visuels';
wp_mkdir_p($dossier);
wp_mkdir_p("$theme/resources/images/mail");

foreach (array_keys(App\AMBIANCES) as $ambiance) {
    [$gauche, $droite] = App\illustrations($ambiance);
    $html = '<!doctype html><html><head><meta charset="utf-8"><link rel="stylesheet" href="' . $css . '"><style>
        html, body { margin: 0; padding: 0; background: transparent; overflow: hidden; }
        .evenement { display: block; width: 600px; height: 105px; min-height: 0; padding: 0; box-sizing: border-box; }
        /* Les règles « téléphone » du bandeau (fenêtre de 600 px) masquent les illustrations : on les rétablit. */
        .evenement .evenement-ill { display: block !important; height: 92px !important; top: 0 !important; }
        .evenement .evenement-ill-gauche { left: 8px !important; }
        .evenement .evenement-ill-droite { right: 8px !important; left: auto !important; }
        /* Particules à l\'arrêt : à leur place dans le cadre, et non au départ de leur chute (au-dessus). */
        .evenement .evenement-particules i { top: var(--y) !important; bottom: auto !important; }
        *, *::before, *::after { animation: none !important; transition: none !important; }
    </style></head><body>'
        . '<div class="evenement evenement--' . $ambiance . '">'
        . '<span class="evenement-particules" aria-hidden="true">' . App\particules(34) . '</span>'
        . '<svg class="evenement-ill evenement-ill-gauche" viewBox="0 0 170 56">' . $gauche . '</svg>'
        . '<svg class="evenement-ill evenement-ill-droite" viewBox="0 0 170 56">' . $droite . '</svg>'
        . '</div></body></html>';
    file_put_contents("$dossier/$ambiance.html", $html);

    $sortie = "$theme/resources/images/mail/evenement-$ambiance.png";
    $commande = sprintf(
        '"%s" --headless=new --disable-gpu --hide-scrollbars --force-device-scale-factor=2 --window-size=600,105 --screenshot=%s %s 2>&1',
        $chrome, escapeshellarg($sortie), escapeshellarg('file:///' . str_replace('\\', '/', "$dossier/$ambiance.html"))
    );
    exec($commande, $journal, $code);
    if ($code !== 0 || ! is_file($sortie)) {
        WP_CLI::warning("$ambiance : " . implode("\n", $journal));

        continue;
    }
    [$l, $h] = getimagesize($sortie);
    WP_CLI::log("  $ambiance : {$l} × {$h}, " . round(filesize($sortie) / 1024) . ' Ko');
}

WP_CLI::success('Visuels prêts dans resources/images/mail/. Lancer npm run build dans le thème.');
