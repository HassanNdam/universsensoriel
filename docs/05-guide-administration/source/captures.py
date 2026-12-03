"""Captures de l'admin Univers Sensoriel (local) pour le guide.
Usage : python -I captures.py <dossier_sortie> [noms...]"""
import json, sys, pathlib
from urllib.parse import quote
from playwright.sync_api import sync_playwright

ICI = pathlib.Path(__file__).parent
SORTIE = pathlib.Path(sys.argv[1]); SORTIE.mkdir(parents=True, exist_ok=True)
CHOIX = set(sys.argv[2:])
BASE = "http://univers-sensoriel.localhost"
ADMIN = BASE + "/wp/wp-admin/"
c = json.loads((ICI / "cookie.json").read_text())

# Adresses fictives à la place des vraies (données des clientes).
MASQUE = r"""
(() => {
  const faux = ['claire.martin@gmail.com','sophie.durand@orange.fr','amelie.petit@yahoo.fr','nadia.bernard@gmail.com','julie.moreau@hotmail.fr','ines.laurent@gmail.com','sarah.roux@free.fr','lea.fournier@gmail.com','emma.girard@laposte.net','chloe.bonnet@gmail.com','manon.lambert@sfr.fr','laura.fontaine@gmail.com','camille.rousseau@outlook.fr','marie.vincent@gmail.com','anais.muller@orange.fr','zoe.leroy@gmail.com','lina.faure@yahoo.fr','eva.andre@gmail.com','alice.mercier@free.fr','jade.blanc@gmail.com'];
  const prenoms = ['Claire','Sophie','Amélie','Nadia','Julie','Inès','Sarah','Léa','Emma','Chloé','Manon','Laura','Camille','Marie','Anaïs','Zoé','Lina','Éva','Alice','Jade'];
  let i = 0, j = 0; const vus = new Map();
  const re = /[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/g;
  const garde = /universsensoriel|hassan|pixim|example/;
  const w = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
  let n; while ((n = w.nextNode())) {
    n.nodeValue = n.nodeValue.replace(re, m => garde.test(m) ? m : (vus.get(m) || (vus.set(m, faux[i++ % faux.length]), vus.get(m))));
  }
  const noms = [[/Hassan\s+NDAM\s+NJOYA/gi,'Claire Martin'],[/NDAM\s+NJOYA/gi,'Martin'],[/Hassan(?!-)/g,'Claire'],[/3 rue fourrier/gi,'12 rue des Jardins'],[/Résidence le Fenet/gi,'Bâtiment B'],[/49400 SAUMUR/gi,'57000 METZ'],[/Saumur/gi,'Metz'],[/\+?33\s?7\s?83\s?58\s?79\s?28/g,'+33 6 12 34 56 78'],[/07\s?83\s?58\s?79\s?28/g,'06 12 34 56 78']];
  const w2 = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
  while ((n = w2.nextNode())) { let v = n.nodeValue; for (const [r, t] of noms) v = v.replace(r, t); if (v !== n.nodeValue) n.nodeValue = v; }
  document.querySelectorAll('a[href^="tel:"]').forEach(a => a.href = 'tel:+33612345678');
  document.querySelectorAll('input[type=email],input[name*=mail]').forEach(e => { if (e.value && !garde.test(e.value)) e.value = 'contact@universsensoriel.com'; });
  document.querySelectorAll('.wp-list-table td.column-prenom, .wp-list-table td.prenom').forEach(td => { if (td.textContent.trim()) td.textContent = prenoms[j++ % prenoms.length]; });
})();
"""
CALME = """
document.querySelectorAll('.notice:not(.us-garde), .update-nag, #wpfooter, .fs-notice, .complianz-notice').forEach(e => e.remove());
document.querySelector('#wp-admin-bar-updates')?.remove();
document.querySelector('#wp-admin-bar-comments')?.remove();
"""


STYLE = """
.notice, div.error, div.updated, .update-nag, #welcome-panel, #wpfooter, .fs-notice { display:none !important; }
#wp-admin-bar-updates, #wp-admin-bar-comments, #wp-admin-bar-new-content, #wp-admin-bar-wpseo-menu { display:none !important; }
.us-repere { position:absolute; z-index:99999; width:26px; height:26px; border-radius:50%; background:#AA742C; color:#fff;
  font:600 14px/26px Arial, sans-serif; text-align:center; box-shadow:0 0 0 3px #fff, 0 2px 6px rgba(0,0,0,.35); }
.us-cadre { position:absolute; z-index:99998; border:2px solid #AA742C; border-radius:4px; pointer-events:none; }
"""
REPERE = """([sel, n, dx, dy, cadre]) => {
  const e = document.querySelector(sel); if (!e) return 'absent ' + sel;
  const r = e.getBoundingClientRect(), X = r.left + scrollX, Y = r.top + scrollY;
  if (cadre) { const c = document.createElement('div'); c.className = 'us-cadre';
    Object.assign(c.style, {left: X-4+'px', top: Y-4+'px', width: r.width+8+'px', height: r.height+8+'px'}); document.body.append(c); }
  const d = document.createElement('div'); d.className = 'us-repere'; d.textContent = n;
  Object.assign(d.style, {left: (X + (dx ?? -14)) + 'px', top: (Y + (dy ?? -14)) + 'px'}); document.body.append(d); return 'ok';
}"""

def onglet(page, texte):
    page.locator('.acf-tab-wrap a', has_text=texte).first.click()
    page.wait_for_timeout(300)

CAMPAGNE = """() => {
  document.getElementById('title').value = 'Noël chez Univers Sensoriel';
  document.getElementById('title-prompt-text')?.classList.add('screen-reader-text');
  const t = '<p>Bonjour {prenom},</p><p>Nos coffrets de Noël sont arrivés : parfums, soins et bougies, prêts à offrir.</p><p>Retrait gratuit à Metz, sous 24 h.</p>';
  if (window.tinymce && tinymce.get('content')) tinymce.get('content').setContent(t);
  document.getElementById('us-ambiance').value = 'noel';
  document.getElementById('us-titre').value = 'Les coffrets de Noël sont arrivés';
  document.getElementById('us-apercu').value = 'Parfums, soins et bougies à offrir';
  document.getElementById('us-bouton-texte').value = 'Voir les coffrets';
  document.querySelector('[name=us_bouton_lien]').value = 'https://universsensoriel.com/collection/beaute/rituels-et-coffrets/';
}"""

def veut(nom):
    return not CHOIX or nom in CHOIX

with sync_playwright() as p:
    nav = p.chromium.launch(channel="chrome")
    if veut("connexion"):
        ctx0 = nav.new_context(viewport={"width": 1000, "height": 720}, device_scale_factor=2)
        pg = ctx0.new_page(); pg.goto(BASE + "/wp/wp-login.php"); pg.wait_for_load_state("load"); pg.wait_for_timeout(1500)
        b = pg.locator('#login').bounding_box()
        pg.screenshot(path=str(SORTIE / "connexion.png"), clip={"x": b["x"]-40, "y": max(0, b["y"]-20), "width": b["width"]+80, "height": b["height"]+30})
        print("ok connexion"); ctx0.close()

    ctx = nav.new_context(viewport={"width": 1280, "height": 820}, device_scale_factor=2)
    ctx.add_cookies([
        {"name": c["auth"], "value": c["v"], "domain": "univers-sensoriel.localhost", "path": c["path"]},
        {"name": c["li"], "value": c["liv"], "domain": "univers-sensoriel.localhost", "path": "/"},
    ])
    pg = ctx.new_page()

    def ouvre(url):
        if callable(url): url = url()
        pg.goto(url if url.startswith("http") else ADMIN + url); pg.wait_for_load_state("load"); pg.wait_for_timeout(1500)
        pg.add_style_tag(content=STYLE); pg.evaluate(MASQUE)

    def bas(sel):
        b = pg.locator(sel).first.bounding_box(); return b["y"] + b["height"] + pg.evaluate("scrollY")

    # nom, url, prépa, repères [(sélecteur, n, dx, dy, cadre)], hauteur (px CSS depuis y=32) ou sélecteur de fin
    ECRANS = [
        ("menu", "admin.php?page=univers-sensoriel", None, [("#toplevel_page_univers-sensoriel > a", "1", 168, 4, False), ("#toplevel_page_us-lettre > a", "2", 168, 4, False)], "menu"),
        ("coordonnees", "admin.php?page=univers-sensoriel", lambda: onglet(pg, "Contact"),
            [(".acf-tab-wrap ul", "1", -12, -12, False), ("#publishing-action input, #publish", "2", -36, 8, False)], 560),
        ("accueil", "admin.php?page=us-accueil", lambda: onglet(pg, "Ouverture"), [], 560),
        ("textes", "admin.php?page=us-textes", lambda: onglet(pg, "Garanties"), [(".acf-tab-wrap ul", "1", -12, -12, False)], 620),
        ("bandeau-evenements", "admin.php?page=us-bandeau", lambda: onglet(pg, "Événements"), [], 700),
        ("documentation", "admin.php?page=us-documents", lambda: onglet(pg, "Documents"), [], 640),
        ("contacts", "admin.php?page=us-lettre", None,
            [("a.page-title-action[href*='ajouter']", "1", -10, -14, False), ("a.page-title-action[href*='import']", "2", -10, -14, False), (".subsubsub", "3", -16, -16, False)], 520),
        ("contact-ajout", "admin.php?page=us-lettre&ajouter=1", None, [], 560),
        ("import", "admin.php?page=us-lettre-import", None, [], 620),
        ("campagne", "post-new.php?post_type=us_campagne", lambda: (pg.evaluate(CAMPAGNE), pg.wait_for_timeout(1500)),
            [("#titlediv #title", "1", -14, -14, False), ("#wp-content-wrap", "2", -14, 50, False), ("#us_reglages", "3", -14, -14, False),
             ("#us-essai", "4", -36, 6, False), ("#us-envoyer", "5", -36, 6, False), ("#us-programme", "6", -36, 6, False), ("#us_cible", "7", -14, -14, False)], 1060),
        ("evenements", "admin.php?page=us-lettre-evenements", None, [], 600),
        ("campagnes", "edit.php?post_type=us_campagne", None, [], 420),
    ]
    def lien(liste, sel="#the-list tr a.row-title"):
        def f():
            pg.goto(ADMIN + liste); pg.wait_for_load_state("load"); pg.wait_for_timeout(1500)
            return pg.locator(sel).first.get_attribute("href")
        return f
    def lien_page(titre):
        def f():
            pg.goto(ADMIN + "edit.php?post_type=page&s=" + quote(titre)); pg.wait_for_load_state("load"); pg.wait_for_timeout(1500)
            return pg.locator("#the-list tr a.row-title", has_text=titre).first.get_attribute("href")
        return f
    def gutenberg():
        pg.wait_for_timeout(2500)
        pg.evaluate("""() => { try { wp.data.dispatch('core/preferences').set('core/edit-post','welcomeGuide',false); } catch(e){} 
          document.querySelectorAll('.components-modal__screen-overlay').forEach(e=>e.remove()); }""")
        pg.wait_for_timeout(800)
        pg.add_style_tag(content=".edit-post-meta-boxes-main, .edit-post-layout__metaboxes { display:none !important; }")
        pg.wait_for_timeout(600)
    ECRANS += [
        ("produits", "edit.php?post_type=product", None, [("a.page-title-action", "1", -10, -14, False)], 560),
        ("produit", lien("edit.php?post_type=product&product_cat=parfums-femme&product_type=simple"), None,
            [("#titlediv #title", "1", -14, -14, False), ("#wp-content-wrap", "2", -14, 50, False), ("#publish", "3", -36, 10, False)], 760),
        ("produit-donnees", None, None, [("#_regular_price", "1", -36, 4, False), ("#_sale_price", "2", -36, 4, False)], "el:#woocommerce-product-data"),
        ("produit-images", None, None, [("#postimagediv", "1", -16, -14, False), ("#woocommerce-product-images", "2", -16, -14, False)], "union:#postimagediv,#woocommerce-product-images"),
        ("produit-court", None, None, [], "el:#postexcerpt"),
        ("produit-seo", None, None, [], "seo"),
        ("commandes", "admin.php?page=wc-orders", None, [], 560),
        ("commande", lien("admin.php?page=wc-orders", "#the-list tr a.order-view"), None, [("#order_status", "1", -36, 10, False), ("button.save_order", "2", -36, 10, False)], 640),
        ("pages", "edit.php?post_type=page", None, [], 560),
        ("page-edition", lien_page("Livraison et retours"), gutenberg, [], (0, 1280, 520)),
    ]
    for nom, url, prepa, reperes, hauteur in ECRANS:
        if not veut(nom):
            continue
        if url is not None: ouvre(url)
        else: pg.evaluate("window.scrollTo(0,0)")
        if prepa: prepa()
        for r in reperes:
            res = pg.evaluate(REPERE, list(r))
            if res != 'ok': print('  ', res)
        if isinstance(hauteur, str) and hauteur.startswith("el:"):
            b = pg.locator(hauteur[3:]).first.bounding_box(); sy = pg.evaluate("scrollY")
            clip = {"x": max(0, b["x"]-22), "y": b["y"]+sy-22, "width": b["width"]+44, "height": b["height"]+40}
        elif isinstance(hauteur, str) and hauteur.startswith("union:"):
            bs = [pg.locator(x).first.bounding_box() for x in hauteur[6:].split(",")]; sy = pg.evaluate("scrollY")
            x0 = min(b["x"] for b in bs); y0 = min(b["y"] for b in bs); x1 = max(b["x"]+b["width"] for b in bs); y1 = max(b["y"]+b["height"] for b in bs)
            clip = {"x": x0-22, "y": y0+sy-22, "width": x1-x0+44, "height": y1-y0+40}
        elif hauteur == "seo":
            z = pg.evaluate("""() => { const t = [...document.querySelectorAll('#wpseo_meta *')];
              const h = t.find(e => e.children.length === 0 && e.textContent.trim() === 'Apparence sur les moteurs de recherche');
              const d = document.querySelector('#yoast-google-preview-description-metabox') || t.find(e => e.children.length === 0 && /^Méta description/.test(e.textContent.trim()));
              const box = document.querySelector('#wpseo_meta').getBoundingClientRect();
              const a = h.getBoundingClientRect(), b = d.closest('div').parentElement.getBoundingClientRect();
              return {x: box.left, y: a.top + scrollY - 16, w: box.width, h: 720}; }""")
            clip = {"x": z["x"], "y": z["y"], "width": z["w"], "height": z["h"]}
        elif isinstance(hauteur, tuple):
            clip = {"x": hauteur[0], "y": 32, "width": hauteur[1], "height": hauteur[2]}
        elif hauteur == "menu":
            clip = {"x": 0, "y": 32, "width": 204, "height": bas("#toplevel_page_us-lettre") - 32 + 12}
        else:
            clip = {"x": 160, "y": 32, "width": 1120, "height": hauteur}
        pg.screenshot(path=str(SORTIE / f"{nom}.png"), clip=clip, full_page=True)
        print("ok", nom)
    nav.close()
