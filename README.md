# Univers Sensoriel

**Univers Sensoriel by K.Elle**, boutique en ligne de parfums, soins, bien-être et art de vivre, avec une boutique à Metz.

- **Socle** : WordPress en [Bedrock](https://roots.io/bedrock/), thème sur mesure basé sur [Sage 11](https://roots.io/sage/) (Acorn, Blade, Tailwind CSS 4, Vite), développé sous Laragon.
- **Boutique** : WooCommerce, 375 fiches produit, filtres par famille olfactive, paiement Stripe, commande et compte client redessinés sans copier les gabarits de WooCommerce.
- **Langues et pays** : français et anglais (TranslatePress) ; néerlandais, allemand, espagnol, italien et portugais en traduction automatique ; prix et paiement en EUR, CHF, FCFA ou CDF selon le pays, avec des taux mis à jour chaque jour.
- **Administration** : textes, coordonnées, accueil et page d'attente modifiables dans WordPress (Secure Custom Fields), pages en blocs Gutenberg.
- **Le reste** : e-mails à la charte, formulaires Forminator, lettre d'information envoyée depuis le site, bandeau de cookies Complianz, référencement Yoast.
- **Reproductible** : `composer seed` remet en place réglages, catalogue, pages, traductions et référencement. Les mises à jour des extensions ne défont rien.

## Organisation

| Dossier | Rôle |
| --- | --- |
| `config/`, `.env` | Configuration WordPress (Bedrock) |
| `web/app/themes/univers-sensoriel/` | Thème Sage |
| `web/app/mu-plugins/` | Extensions obligatoires (dont `smtp.php` : e-mails via le SMTP du `.env` ; `cache-pages.php` : cache de pages) |
| `web/app/advanced-cache.php` | Cache de pages servi avant WordPress, une copie par adresse et par pays (`US_CACHE=false` dans le `.env` pour le couper) |

## Installation locale (Laragon)

1. `composer install` à la racine, puis dans `web/app/themes/univers-sensoriel/`.
2. Copier `.env.example` en `.env` et renseigner la base de données et les clés (https://roots.io/salts.html).
3. Vhost Apache : `univers-sensoriel.localhost` → `web/` (fichier `C:/laragon/etc/apache2/sites-enabled/univers-sensoriel.localhost.conf`).
4. Thème : `npm install`, puis `npm run dev` (rechargement à chaud) ou `npm run build`.

URL utiles :

- Site : http://univers-sensoriel.localhost
- Administration : http://univers-sensoriel.localhost/wp/wp-admin
- phpMyAdmin : http://localhost/phpmyadmin
- E-mails de test (Mailpit) : http://localhost:8025

> Si `npm run dev` est interrompu brutalement, supprimer `web/app/themes/univers-sensoriel/public/hot`. Sinon le site continue de charger ses assets depuis un serveur Vite arrêté.

## WP-CLI

```bash
php vendor/wp-cli/wp-cli/php/boot-fs.php <commande>   # Git Bash
vendor\bin\wp.bat <commande>                           # PowerShell
```

Sous Git Bash, préfixer par `MSYS_NO_PATHCONV=1` les commandes dont un argument commence par `/` (ex. `wp rewrite structure '/%postname%/'`).

## Contenus de départ

```bash
composer seed
```

Relançable sans doublon. Le seed active WooCommerce et Yoast SEO, règle la boutique (euros, France, livraison offerte dès 49 €, retrait à Metz), crée les rayons et les attributs, importe le catalogue, les pages et le référencement. Une fiche n'est retraitée que si ses données ont changé ; `US_SEED_FORCE=1` réécrit tout, y compris les pages.

| Fichier | Rôle |
| --- | --- |
| `scripts/seed.php` | Réglages, rayons, catalogue, livraison, pages |
| `scripts/seo.json`, `scripts/seo.php` | Titres, descriptions, requêtes cibles et images de partage (Yoast) des pages, des rayons et des articles. `composer seo` les réapplique seuls |
| `scripts/seo-fiches.json` | Titre, description et requête cible de chaque fiche produit, fabriqués par `python scripts/catalogue/seo_fiches.py` (règles par rayon + `catalogue/seo-manuel.json` pour les fiches rédigées à la main) |
| `scripts/seo-scores.json` | Notes SEO et lisibilité de Yoast, relevées par `scripts/seo-export.php` puis `scripts/seo-scores.js` (mode d'emploi en tête du script) |
| `docs/03-images-site/partage/` | Images de partage 1200 × 630 des pages et des rayons. Celles des fiches sont fabriquées par le thème dans `uploads/partage/` |
| `scripts/pages/*.html` | Texte des pages |
| `scripts/journal.php`, `scripts/blog/` | Articles du journal (un fichier HTML par article, `articles.json` pour le reste) |
| `scripts/avis.json` | Avis clients repris de l'ancienne boutique (voir `docs/00-projet/avis-ancienne-boutique.md`) |
| `scripts/catalogue/catalogue.json` | Les 375 fiches, nettoyées |
| `scripts/catalogue/rayons.json` | Univers, rayons et leurs textes |
| `scripts/catalogue/selection.json` | Produits vedettes (accueil, tête de rayon) |

### Refaire le catalogue depuis l'export de l'ancienne boutique

```bash
cd scripts/catalogue
python preparer.py <dossier scrape>            # données seules
python preparer.py <dossier scrape> --images   # + détourage et WebP (Pillow, NumPy, rembg)
python visuels_site.py <dossier scrape>        # visuels du thème (accueil, univers)
```

Règles appliquées (audit de novembre 2026) : aucune marque tierce dans les fiches, pas de « Chogan » dans les titres, entretien de la maison et compléments alimentaires réécrits à la main (`reecritures.json`, sans allégation de santé). Les images écartées à la main sont dans `exclusions.txt`, les recadrages dans `recadrages.json`, les visuels à ne pas détourer dans `sans-detourage.txt`.

## Charte

`docs/00-projet/Audit-et-charte-Univers-Sensoriel.pdf` (page 3). Les couleurs et les polices sont déclarées dans `resources/css/charte.css` : sapin, ivoire, lin, or (jamais pour du texte sur fond clair), bronze. Titres en Marcellus, texte en Jost, hébergées dans le thème.

## Administration des textes (menu « Univers Sensoriel »)

Textes, coordonnées, boutiques, photos de l'accueil et page d'attente se modifient dans l'administration, menu **Univers Sensoriel** (extension Secure Custom Fields) : Coordonnées, Accueil, Textes du site, Page d'attente.

- Une seule description : `App\REGLAGES` (`app/reglages.php`). Elle fabrique les écrans et donne à chaque réglage sa valeur d'origine. Ajouter un champ = ajouter une ligne, puis le lire dans le gabarit avec `App\texte('cle')`, `App\reglage('cle')`, `App\lignes('cle')` (liste) ou `App\media()` (image).
- Valeur lue : jamais enregistrée → valeur d'origine ; texte vidé → rien ; image vide → image du thème.
- `composer reglages` (rejoué par `composer seed`) recopie les valeurs d'origine dans l'administration tant qu'elles n'y sont pas ; un réglage enregistré n'est jamais écrasé.
- Repères dans un texte : `{seuil}` (livraison offerte), `{annee}`, `{numero}` (commande). Dans un titre, les `*mots*` entre étoiles sont en or.
- Coordonnées dans le texte d'une page : codes courts `[us_contact champ="courriel"]`, `[us_contact champ="telephone"]`, `[us_whatsapp message="…"]Texte[/us_whatsapp]`, `[us_boutiques]`, `[us_editeur]`, `[us_hebergeur]` (`app/coordonnees.php`). Un numéro n'est écrit qu'à un seul endroit.
- L'adresse e-mail des coordonnées reçoit les messages du formulaire de contact : la changer met à jour les formulaires Forminator.
- Page d'attente : « Automatique » suit `WP_ENV` et `US_MAINTENANCE` du `.env` ; « Affichée » et « Masquée » passent avant.
- Restent dans le code : libellés d'interface (boutons du panier, filtres, tri, pagination), menus et liens du pied de page, logos.
- Le menu « SCF » n'apparaît qu'en développement.
- Photos de l'arche (accueil et page d'attente) : liste `ouverture_images` (Univers Sensoriel › Accueil › Ouverture), lue par `App\diapos()`. Elles se relaient en fondu, 7 s chacune, quel que soit leur nombre (`partials/diapos.blade.php` calcule le rythme). Poussière d'or : `partials/poussiere.blade.php`. Animations communes : `resources/css/scene.css`.

### Outils et services

Univers Sensoriel › **Outils et services** : identifiants et clés des outils extérieurs. À l'enregistrement, `app/outils.php` recopie chaque valeur dans l'extension qui fait marcher l'outil. Une valeur changée directement dans l'extension serait remplacée au prochain enregistrement.

| Champ | Recopié dans | Effet |
|---|---|---|
| Google Analytics (`G-…`) | Complianz (`ua_code`) | Mesure chargée seulement après accord du visiteur (mode de consentement de Google) ; citée dans la politique de cookies. |
| Google Search Console, Bing Webmaster Tools | Yoast (`googleverify`, `msverify`) | Balise `<meta>` de vérification sur l'accueil. La balise collée entière est ramenée à son code. |
| Anti-robots : service, clé du site, clé secrète | Forminator (clés du service choisi) | Champ de vérification ajouté aux formulaires Contact et Lettre. Sans les deux clés, le champ est retiré et aucun script n'est chargé. |

- Service conseillé : Cloudflare Turnstile (gratuit, sans cookie). reCAPTCHA v3 dépose des cookies Google.
- Clés d'essai de Cloudflare, en local seulement : clé du site `1x00000000000000000000AA`, clé secrète `1x0000000000000000000000000000000AA` (toujours accepté) ou `2x0000000000000000000000000000000AA` (toujours refusé).
- Un outil de plus : une ligne dans la page `us-outils` de `App\REGLAGES`, puis son branchement dans `synchroniser_outils()`.
- `composer seed` rejoue la recopie ; `scripts/cookies.php` et `scripts/formulaires.php` lisent les mêmes réglages.

### Pages et articles en blocs (Gutenberg)

- Pages de texte et articles du journal sont en blocs : paragraphes, titres, listes, boutons, questions (bloc « Détails »). L'éditeur reprend polices, couleurs et mise en page du site (`resources/css/editor.css`, règles du texte en `:is(.prose, .is-root-container)`).
- Blocs du thème, catégorie « Univers Sensoriel » (`resources/blocks/<nom>/block.json`, rendus par `App
endu_bloc()` dans `app/blocs.php`) : Nos boutiques, Coordonnées, Bouton WhatsApp, Éditeur du site, Hébergeur. Leur contenu est lu dans Univers Sensoriel › Coordonnées.
- Dans un paragraphe : `[us_seuil]` et `[us_forfait]` (montants de livraison lus dans WooCommerce › Expédition), `[us_contact champ="courriel"]`, `[us_contact champ="telephone"]`.
- Blocs proposés : seulement ceux qui ont un style dans le thème (`App\BLOCS_AUTORISES`) ; ni couleur, ni police, ni taille libres (`theme.json`, Tailwind désactivé dans `vite.config.js`).
- Questions fréquentes : chaque bloc « Détails » d'une page devient une question des données Google (FAQPage).
- `composer blocs` passe en blocs un contenu encore en HTML (fichiers de `scripts/pages`, `scripts/blog` et contenus du site) ; un contenu déjà en blocs n'est pas touché.
- Le seed ne réécrit jamais une page modifiée dans l'éditeur depuis le dernier passage (empreinte `_us_contenu_seed`), même avec `US_SEED_FORCE=1`.

## Boutique

- Filtres : `?genre[]=femme&famille[]=floral&format[]=…&gamme[]=…&prix=20-40` (`app/woocommerce.php`).
- Familles olfactives : archives publiques `/famille-olfactive/<famille>/`.
- Seuil de livraison offerte : lu dans WooCommerce › Réglages › Expédition (`App\seuil_livraison()`), jamais écrit ailleurs. Dans un texte réglable, `{seuil}` le reprend.
- Commande reçue et compte client : la table `App\PONTS` (`app/commande.php`) remplace quatre gabarits de WooCommerce (`checkout/thankyou`, `myaccount/orders`, `myaccount/view-order`, `myaccount/my-address`) par des vues du thème (`resources/views/woocommerce/`), via les ponts de `app/ponts/`. Données préparées dans `app/commande.php` et `app/compte.php`, styles dans `commande.css` et `compte.css`. Aucun fichier de WooCommerce n'est copié : une mise à jour de l'extension ne défait rien.
- Compte client d'essai en local : identifiant `client-test`, mot de passe dans le `.env` (`US_CLIENT_TEST_PASSWORD`).

## Lettre d'information (menu « Lettre »)

Contacts et campagnes gérés dans l'administration, envoi depuis le site par le SMTP du `.env`, sans service extérieur (`app/lettre.php`, écrans dans `app/lettre-admin.php`). Réservé aux droits `manage_woocommerce` (administratrice, gérante).

- **Contacts** : table `{préfixe}lettre_contacts`, créée d'elle-même. Statuts : abonné·e, à vérifier (exclu des envois), désinscrit·e. Groupes libres ; trois de base : Anciens clients Shopify, Inscrits à la lettre, Clients du site. Recherche, filtres, modification, actions groupées, export CSV.
- **Arrivées** : import (Lettre › Importer : adresses collées ou CSV Shopify / Mailchimp avec prénom, nom et consentement) ; formulaire newsletter de Forminator (crochet `forminator_custom_form_submit_before_set_fields`) ; case « Recevoir la lettre » du bloc Paiement, décochée par défaut (champ additionnel `univers-sensoriel/lettre`) ; ajout à la main.
- **Import** : doublons ignorés ; une adresse déjà présente garde son statut (une personne désinscrite le reste) ; adresses douteuses « à vérifier » avec la raison (test Shopify, robot, faux compte « prénom.nom1234 », domaine sans messagerie, refus du marketing dans le CSV). La liste source reste hors de Git (`docs/Newsletter/`).
- **Campagnes** : objet, texte (éditeur classique), grand titre, texte d'aperçu, bouton, tous les abonnés ou certains groupes. `{prenom}` est remplacé par le prénom. Aperçu, essai, puis envoi par paquets de `App\LETTRE_LOT` (30) par minute avec Action Scheduler. Bilan : envoyés, échecs, désinscriptions ; « Dupliquer » pour réutiliser une campagne envoyée. Envoi immédiat ou programmé (date et heure, action `us_lettre_programmee` d'Action Scheduler : part à la première visite du site après l'heure dite).
- **Événements** (Lettre › Événements, `app/lettre-evenements.php`) : la liste est celle du bandeau (Univers Sensoriel › Bandeau et événements), il n'y en a pas d'autre. Un événement ajouté au bandeau apparaît ici ; « Ajouter un événement » ici l'écrit dans le bandeau. « Préparer l'e-mail » crée une campagne en brouillon déjà rédigée (textes par ambiance dans `App\LETTRE_TEXTES_EVENEMENTS`, objet, bouton et lien repris de l'événement, envoi proposé le premier jour à 9 h). La campagne reste liée à son événement par l'ambiance et le premier jour, à 45 jours près (dates retouchées dans le bandeau).
- **Visuel d'ambiance** : bande illustrée sous le logo (champ « Visuel d'en-tête » de chaque campagne), mêmes couleurs, illustrations et particules que le bandeau. PNG `resources/images/mail/evenement-<ambiance>.png` photographiés par Chrome sans fenêtre : `php vendor/wp-cli/wp-cli/php/boot-fs.php eval-file scripts/lettre-visuels.php`, puis `npm run build`. À relancer après un changement d'ambiance du bandeau.
- **Désinscription** : lien personnel en bas de chaque e-mail (`/?lettre=desinscription&j=…`, page `resources/views/lettre.blade.php`, ouverte même quand la page d'attente est active) et en-têtes `List-Unsubscribe` + `List-Unsubscribe-Post` (désinscription en un clic dans Gmail, Yahoo, Outlook).
- **En ligne** : la mise à jour `lettre-2026-12` (`app/mises-a-jour.php`) reprend les inscriptions déjà reçues par Forminator et corrige l'e-mail de bienvenue. Pas de mesure d'ouverture (pixel) : la CNIL demande un consentement pour ce suivi.

## Langues et pays

Un seul sélecteur « Langue et pays » : bouton `FR · EUR` dans l'en-tête (ordinateur), entrée du menu mobile, bouton du pied de page. Vue `resources/views/partials/langue-pays.blade.php`, styles `langues.css`, script `langues.js`.

### Langues

- Français par défaut, anglais sous `/en/` : TranslatePress (gratuit, une seule langue en plus). Vraies pages, indexées par Google (balises `hreflang` posées par l'extension).
- Corriger ou compléter l'anglais : barre d'administration › « Traduire le site », sur la page concernée. Un nouveau produit apparaît en français sur `/en/` tant que ses textes ne sont pas traduits.
- Traductions de départ : `scripts/traductions/en_GB.json` (texte français → anglais), versées par `composer langues` (rejoué par `composer seed`). Une traduction saisie dans l'éditeur n'est jamais écrasée, sauf avec `US_SEED_FORCE=1`.
- Le thème traduit aussi, avec le même dictionnaire, ce que la version gratuite laisse en français : textes alternatifs des images, titres et descriptions Yoast, modes de livraison et de paiement du panier (`app/langues.php`).
- Néerlandais, allemand, espagnol, italien, portugais (`App\LANGUES_AUTO`) : traduction automatique de Google dans le navigateur du visiteur, chargée seulement s'il choisit l'une d'elles (cookie `us_langue`). Rien à saisir, pages non indexées. Le panier et la commande (blocs React que Google casserait) s'ouvrent alors en anglais.
- Passer une de ces langues en vraie langue : extension payante « Multiple Languages » de TranslatePress, puis ajouter la langue dans Réglages › TranslatePress. Elle quitte d'elle-même la traduction automatique.

### Pays et devises

- Price Based on Country (gratuit). Pays proposés : les pays de vente de WooCommerce › Réglages › Général (ceux de l'ancienne boutique). Devise de chaque pays : WooCommerce › Réglages › Zones tarifaires (Suisse en CHF, Afrique centrale en FCFA XAF, Afrique de l'Ouest en FCFA XOF, RD Congo en CDF), l'euro pour les autres.
- Pays deviné par l'adresse IP à la première visite, modifiable dans le sélecteur : base gratuite DB-IP (licence CC BY 4.0, d'où la mention dans le sélecteur), téléchargée chaque mois par le thème dans `uploads/woocommerce_uploads/`. Une clé MaxMind (WooCommerce › Réglages › Intégration) ou l'en-tête pays de Cloudflare passent avant. Le client paie dans la devise affichée ; Stripe verse en euros.
- Taux de change : mis à jour chaque jour par le thème (`app/devises.php`, source open.er-api.com) ; francs CFA à leur parité fixe (655,957). Un taux saisi à la main dans une zone est remplacé le lendemain.
- Francs CFA et franc congolais sans centimes.
- Livraison : seule la zone France a des tarifs. Un client d'un autre pays voit ses prix mais ne peut pas commander tant qu'une zone de livraison n'existe pas pour lui (WooCommerce › Réglages › Expédition).
- Réglages : `scripts/langues.php`, rejoué par `composer seed`.

## E-mails

Tous les e-mails du site partent dans le même habillage, à la charte : en-tête sapin au logo, titre en Marcellus, bouton sapin, pied avec WhatsApp, e-mail et téléphone des Coordonnées.

- Code : `app/mails.php`, ponts `app/ponts/mail-*.php`, vues `resources/views/mails/`, styles `resources/css/mail.css` (lu tel quel, pas compilé : pas de variables CSS). Aucun gabarit de WooCommerce n'est copié.
- Commandes et compte (WooCommerce) : l'habillage, le détail de commande et les adresses remplacent les gabarits partagés (`App\PONTS_MAILS`), donc tout e-mail WooCommerce les reçoit, y compris ceux de Stripe. Le texte des quatorze e-mails courants est écrit dans `App\mail_message()` (`App\MAILS_REDIGES`).
- Formulaires et notifications de WordPress : enveloppés à l'envoi (filtre `wp_mail`). Un `<h1>` en tête du message devient le titre ; sinon c'est l'objet.
- Objet, titre et contenu additionnel de chaque e-mail : WooCommerce › Réglages › E-mails (aperçu compris). Valeurs d'origine dans `scripts/mails.php`, rejoué par `composer seed`.
- Destinataire des e-mails pour la boutique (nouvelle commande, annulée, paiement échoué) : l'adresse e-mail d'Univers Sensoriel › Coordonnées, sauf si le champ « Destinataire(s) » de l'e-mail est rempli dans WooCommerce.
- Expéditeur : `MAIL_FROM_ADDRESS` et `MAIL_FROM_NAME` du `.env`, pour WooCommerce comme pour le reste (`web/app/mu-plugins/smtp.php`).
- Relire tous les e-mails dans Mailpit : `php vendor/wp-cli/wp-cli/php/boot-fs.php eval-file scripts/mails-essai.php [n° de commande] --user=admin`.
- Logo : `resources/images/mail/` en PNG (Outlook n'affiche pas le WebP). Les photos des produits restent en WebP : Outlook pour Windows ne les montre pas.

## Paiement (Stripe)

- Extension : passerelle Stripe officielle de WooCommerce. Les moyens de paiement proposés se choisissent dans le tableau de bord Stripe.
- Clés : `STRIPE_PUBLISHABLE_KEY` et `STRIPE_SECRET_KEY` dans le `.env`, jamais en base ni dans Git (`web/app/mu-plugins/stripe.php`). Une clé `sk_test_…` met la boutique en mode test.
- Réglages : `scripts/paiement.php`, rejoué par `composer seed`.
- Carte de test : `4242 4242 4242 4242`, date future, trois chiffres au choix.
- Webhooks en local : lancer `scripts/stripe-ecoute.ps1` et le laisser tourner pendant les essais (il lit la clé dans le `.env` et transmet les événements à `/?wc-api=wc_stripe`). Le `whsec_…` qu'il affiche va dans `STRIPE_WEBHOOK_SECRET` ; il ne change pas d'un lancement à l'autre.
- En ligne : créer le webhook dans le tableau de bord Stripe vers `https://<domaine>/?wc-api=wc_stripe` et mettre les clés `live` dans le `.env` du serveur.
- TVA : taxes WooCommerce désactivées tant que le statut de l'entreprise n'est pas fixé. Stripe Tax (`stripe-tax-for-woocommerce`) ne sert que si la boutique collecte la TVA.

## Branches et versions

Le dépôt suit Git flow (`main`, `develop`, `feature/*`, `release/*`, `hotfix/*`) : voir [CONTRIBUTING.md](CONTRIBUTING.md). Les versions sont décrites dans [CHANGELOG.md](CHANGELOG.md).

## Avis clients

1. À la commande, un compte est créé pour l'acheteur. Quand la commande passe à « Terminée », l'e-mail l'invite à donner son avis, avec un lien vers chaque fiche.
2. Sur la fiche, le formulaire n'apparaît qu'aux personnes connectées qui ont acheté le produit.
3. L'avis arrive en attente dans **Produits › Avis** ; la boutique reçoit un e-mail. On l'approuve ou on le met à la corbeille, sans jamais modifier son texte.
4. Approuvé, il s'affiche sur la fiche du produit et en tête de la page « Avis clients », avec la mention « Achat vérifié ».
5. Pour l'accueil, c'est un choix : colonne **Accueil** de Produits › Avis (ou la case « Page d'accueil » dans l'avis). L'accueil montre les six avis choisis les plus récents (`App\AVIS_ACCUEIL`).

Le code est dans `app/avis.php` (affichage) et `app/avis-gestion.php` (admin, e-mail).
