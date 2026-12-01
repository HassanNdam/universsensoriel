"""Photos d'essai du maquillage (01/12/2026) : le produit porté (lèvres, visage, yeux) ou appliqué (bras, texture).

Demande de la promotrice : au survol d'une carte, la photo du produit laisse place à une photo d'essai ; ces photos
s'ajoutent aussi à la galerie de la fiche. Source : les pages produits du fabricant (l'ancienne boutique ne vendait
pas de maquillage). Les avant/après restent écartés (règle de l'audit). Pas de photo d'essai chez le fabricant pour
Lollilip (avant/après seulement), Gloss repulpant, Spicy Gloss et Lip Balm (flacons seulement).

Exception à la règle « pas de personnes » de l'audit, voulue par la promotrice : pour le maquillage, le produit porté.

Sortie : scripts/catalogue/essais/essais.json (lu par App\\importer_essais) et les photos dans
docs/02-images-produits/nouveautes/ (une photo déjà dans la galerie garde son nom et n'est pas importée deux fois).

    python scripts/catalogue/essais.py
"""
import json
import os
import sys

ICI = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, ICI)
import nouveautes as lot1  # noqa: E402

# Fiche (nom affiché, pour le slug) => [(photo du fabricant, rang sur la page source ou None)].
# La première est la photo au survol de la carte. Rang : la photo porte déjà ce nom dans la galerie (« <slug>-<rang> »).
ESSAIS = {
    'MyLip Secret': [('PR178524995002_MM070_applicazione-e-risultato-finale.png', None), ('PR178524998004_MM070_combo-labbra-make-up.jpg', None),
                     ('PR178525000705_SHADE-PEEL-OFF-copy-4.png', None)],
    'Juicy Oil': [('PR178530921604.jpg', 4)],
    'Extra-LipStay': [('PR177028234002_Applicazione_MM035.jpg', None), ('PR177028235504_Applicazione_MM035.jpg', None), ('PR17706376250LIP_braccia.jpg', None)],
    'Extra-EyeStay': [('PR177019037102_Applicazione_MM018.jpg', None), ('PR17706370820EYE_Braccia.jpg', 3)],
    'Solar Defence': [('PR17713271860PR17498050380braccia.jpg', None)],
    'Blush & Kiss': [('PR1758610256040-dopo.jpg', None), ('PR17600007720braccia-stick-blush.jpg', 4)],
    'Sculpt & Lift': [('PR1758290631039-dopo.jpg', None), ('PR17600007240braccia-stick_contour.jpg', 4)],
    'Light & Go': [('PR17587091610dopo-44.jpg', None), ('PR17600018230braccia-stick-illuminante.jpg', 4)],
    'Supreme Lip Treatment': [('PR17413568410MM004_LIP-LAMPONE.jpg', None), ('PR17413568520OK-SITO-chogan_0-412.jpg', 4)],
    'Mascara Extra Volume': [('PR179256532304_MM075.jpg', None)],
    'Mascara High Definition': [('PR179256522504_MM074.jpg', None)],
    'Mascara Super Intense': [('PR179239920204_MM073.jpg', None)],
    'Mascara Waterproof': [('PR179239914704_MM072.jpg', None)],
    'Mascara Curly Lashes': [('PR179239904404_MM071.jpg', None)],
    'Lipstick Glossy': [('PR17800487550GLOSSY-MKRS07-AZALEA-COLOR.jpg', 2), ('PR17800487620GLOSSY.jpg', 3)],
    'Lipstick Matte': [('17769284060.jpg', 2), ('17769284140.jpg', 3)],
    'Rouge à lèvres liquide mat': [('16262463141.jpg', None)],
}
SORTIE = os.path.join(ICI, 'essais', 'essais.json')


def construire():
    liste = []
    for nom, photos in ESSAIS.items():
        base = lot1.slug(nom)
        fichiers = []
        for k, (brute, rang) in enumerate(photos, 1):
            # Une photo d'essai n'est jamais détourée : rang None = nouvelle photo « <slug>-essai-<k> ».
            sortie = f'{base}-{rang}' if rang else f'{base}-essai-{k}'
            fichiers.append(lot1.photo(brute, sortie)[0])
        liste.append({'slug': base, 'survol': fichiers[0], 'galerie': fichiers})
        print(f'{nom} : {len(fichiers)} photo(s), survol {fichiers[0]}')
    os.makedirs(os.path.dirname(SORTIE), exist_ok=True)
    json.dump(liste, open(SORTIE, 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
    print(len(liste), 'fiches ->', SORTIE)


if __name__ == '__main__':
    construire()
