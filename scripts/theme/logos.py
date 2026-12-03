"""Logos du thème à la taille d'affichage (performances mobiles) : versions 480 et 720 px du logo compact (en-tête,
223 px affichés sur mobile, 177 px sur ordinateur) et 600 px du logo complet (pied de page, 272 px affichés).
Les originaux (1452 px) restent la source.

    python scripts/theme/logos.py
"""
import os

from PIL import Image

ICI = os.path.dirname(os.path.abspath(__file__))
IMAGES = os.path.join(ICI, '..', '..', 'web', 'app', 'themes', 'univers-sensoriel', 'resources', 'images')

for nom, largeurs in [('logo-univers-sensoriel-compact-clair', [480, 720]), ('logo-univers-sensoriel-clair', [600])]:
    source = Image.open(os.path.join(IMAGES, nom + '.webp')).convert('RGBA')
    for largeur in largeurs:
        im = source.resize((largeur, round(source.height * largeur / source.width)), Image.LANCZOS)
        cible = os.path.join(IMAGES, f'{nom}-{largeur}.webp')
        im.save(cible, 'WEBP', quality=80, method=6, alpha_quality=70)
        print(os.path.basename(cible), im.size, os.path.getsize(cible) // 1024, 'Ko')
