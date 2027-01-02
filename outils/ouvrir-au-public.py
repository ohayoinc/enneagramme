#!/usr/bin/env python3
"""Ajoute « Cours » au menu de toutes les pages et la page des cours au plan du site.
À lancer le jour de l'ouverture, avec l'accord de Benjamin. Peut être relancé sans risque (nouvelles pages)."""
import pathlib, re
RACINE = pathlib.Path(__file__).resolve().parent.parent
LIEN = re.compile(r'^([ \t]*)(<a [^>]*href="(/?)calendrier\.html"[^>]*>)Calendrier</a>', re.M)

def menu(s):
    if re.search(r'href="/cours/"[^>]*>Cours</a>', s): return s
    def ajoute(m):
        if "font-headline" not in m[2]: return m[0]          # fil d'Ariane : on n'y touche pas
        cours = re.sub(r'href="/?calendrier\.html"', 'href="/cours/"', m[2]).replace(' aria-current="page"', "")
        return f"{m[1]}{cours}Cours</a>\n{m[0]}"
    return LIEN.sub(ajoute, s)

n = 0
for p in [*RACINE.glob("*.html"), RACINE / "cours/inc/entete.php"]:
    s = p.read_text(encoding="utf-8"); t = menu(s)
    if t != s: p.write_text(t, encoding="utf-8"); n += 1
p = RACINE / "sitemap.xml"; s = p.read_text(encoding="utf-8")
for u in ("https://enneagramme.co/cours/?cours=quest-ce-que-lenneagramme", "https://enneagramme.co/cours/"):
    if f"<loc>{u}</loc>" not in s:
        s = s.replace("  <url>", f"  <url>\n    <loc>{u}</loc>\n    <changefreq>weekly</changefreq>\n    <priority>0.9</priority>\n  </url>\n  <url>", 1)
p.write_text(s, encoding="utf-8")
print(f"Menu ajouté à {n} page(s).")
