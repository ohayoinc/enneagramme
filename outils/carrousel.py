#!/usr/bin/env python3
"""Carrousels Instagram, Facebook, YouTube et fiche Google à partir des articles publiés.

La trame à suivre est décrite dans contenu/carrousels/TRAME.md.

Usage :
  python3 outils/carrousel.py liste                 # articles publiés, carrousels existants
  python3 outils/carrousel.py trame <slug>          # pré-remplit contenu/carrousels/AAAA-MM-JJ-<slug>.txt
  python3 outils/carrousel.py images <slug|fichier> # génère carrousels/<slug>/ (PNG + legendes.txt)

Les images sont produites avec Chromium (Playwright pour Node : outils/carrousel/capture.js).
"""
import argparse
import html
import json
import pathlib
import re
import subprocess
import sys

ROOT = pathlib.Path(__file__).resolve().parent.parent
TRAMES = ROOT / 'contenu' / 'carrousels'
SORTIE = ROOT / 'carrousels'
GABARIT = pathlib.Path(__file__).resolve().parent / 'carrousel'
SITE = 'https://enneagramme.co'

MOIS = {m: i + 1 for i, m in enumerate(['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet',
                                         'août', 'septembre', 'octobre', 'novembre', 'décembre'])}
FORMATS = {  # dossier : (largeur, hauteur)
    'instagram-facebook': (1080, 1350),
    'youtube': (1080, 1080),
    'google': (1200, 900),
}
MOTS_CLICS = {
    'PERSONNEL': '#connaissancedesoi #développementpersonnel',
    'COUPLE': '#couple #relationdecouple',
    'COLLECTIF': '#travail #leadership #équipe',
    'TECHNIQUE': '#connaissancedesoi #psychologie',
}
MOTS_CLICS_BASE = '#ennéagramme #enneagram #montréal'


# ───────────────────────── Articles publiés ─────────────────────────

def texte(fragment):
    """HTML → texte brut."""
    t = re.sub(r'<[^>]+>', '', fragment)
    return re.sub(r'\s+', ' ', html.unescape(t)).strip()


def articles_publies():
    """Pages d'articles à la racine (bandeau illustré + temps de lecture)."""
    res = {}
    for f in sorted(ROOT.glob('*.html')):
        s = f.read_text(encoding='utf-8')
        if 'art--banner' in s and 'min de lecture' in s:
            res[f.stem] = f
    return res


def lire_article(slug):
    f = ROOT / f'{slug}.html'
    if not f.exists():
        sys.exit(f"Article introuvable : {slug}.html (voir « python3 outils/carrousel.py liste »)")
    s = f.read_text(encoding='utf-8')
    entete = re.search(r'<section[^>]*>\s*<div class="max-w-3xl">(.*?)</section>', s, re.S).group(1)
    etiquettes = [texte(x) for x in re.findall(r'<span class="font-label[^"]*"[^>]*>(.*?)</span>', entete)]
    art = re.search(r'class="art art--banner" data-style="(\w+)" data-n="(\d+)"', entete)
    a = {
        'slug': slug,
        'categorie': etiquettes[0] if etiquettes else '',
        'date': etiquettes[1] if len(etiquettes) > 1 else '',
        'titre': texte(re.search(r'<h1[^>]*>(.*?)</h1>', entete, re.S).group(1)),
        'description': texte(re.search(r'<p[^>]*italic[^>]*>(.*?)</p>', entete, re.S).group(1)),
        'art_style': art.group(1) if art else 'cercles',
        'art_n': art.group(2) if art else '1',
    }
    # Corps : la colonne principale, avant l'encadré latéral
    corps = re.search(r'<div class="md:col-span-8">(.*?)</div>\s*<aside', s, re.S).group(1)
    a['blocs'] = [(m.group(1), texte(m.group(2)))
                  for m in re.finditer(r'<(h2|h3|p|li)\b[^>]*>(.*?)</\1>', corps, re.S)]
    return a


def iso(date_fr):
    m = re.match(r'(\d{1,2}) (\S+) (\d{4})', date_fr or '')
    if not m or m.group(2) not in MOIS:
        return '0000-00-00'
    return f'{m.group(3)}-{MOIS[m.group(2)]:02d}-{int(m.group(1)):02d}'


def trame_de(slug):
    """Fichier de trame existant pour ce slug, ou None."""
    for f in sorted(TRAMES.glob(f'*{slug}.txt')):
        if re.fullmatch(r'\d{4}-\d{2}-\d{2}-' + re.escape(slug), f.stem):
            return f
    return None


# ───────────────────────── Brouillon de trame ─────────────────────────

def phrases(t):
    """Découpe en phrases, sans jamais couper à l'intérieur de « guillemets »."""
    out = []
    for p in re.split(r'(?<=[.!?…»])\s+(?=[«A-ZÀ-ÖØ-Þ])', t):
        if out and out[-1].count('«') > out[-1].count('»'):
            out[-1] += ' ' + p
        elif p.strip():
            out.append(p.strip())
    return out


def resume(t, limite=230):
    """Les premières phrases, sans dépasser la limite (au moins une phrase)."""
    out = ''
    for p in phrases(t):
        if out and len(out) + len(p) + 1 > limite:
            break
        out = (out + ' ' + p).strip()
    return out


def bloc_profil(numero, titre, paras):
    t = ' '.join(paras)
    citation = ''
    m = re.match(r'«\s*(.+?)\s*»\s*(.*)', t)
    if m:
        citation, t = m.group(1), m.group(2)
    ps = phrases(t)
    signal = next((p for p in ps if re.search(r'signal|risque|piège', p, re.I)), '')
    aide = next((p for p in ps if re.match(r'(Ce qui (l\')?aide|Le défi|La piste|Ce qui fait du bien)', p)), '')
    signal = re.sub(r'^(Premier signal|Le risque|Le piège)[^:]{0,30}:\s*', '', signal)
    aide = re.sub(r'^(Ce qui (l\')?aide|Le défi|La piste)\s*:\s*', '', aide)
    lignes = ['=== profil', f'numero: {numero}', f'titre: {titre}']
    if citation:
        lignes.append(f'citation: {citation}')
    if signal or aide:
        if signal:
            lignes.append(f'signal: {capitale(signal)}')
        if aide:
            lignes.append(f'aide: {capitale(aide)}')
    else:
        lignes.append(f'signal: {resume(t, 160)}')
    return lignes


def capitale(t):
    return t[:1].upper() + t[1:]


def brouillon(a):
    """Trame pré-remplie : couverture, constat, une diapositive par section, liste, fin."""
    blocs = a['blocs']
    # Regroupe en sections : (niveau, titre, [paragraphes], [points])
    sections, intro = [], []
    for tag, t in blocs:
        if tag in ('h2', 'h3'):
            sections.append([tag, t, [], []])
        elif not sections:
            intro.append(t) if tag == 'p' else None
        else:
            (sections[-1][3] if tag == 'li' else sections[-1][2]).append(t)
    # On s'arrête à la FAQ
    for i, s in enumerate(sections):
        if s[0] == 'h2' and re.match(r'(FAQ|Questions fréquentes)', s[1], re.I):
            sections = sections[:i]
            break

    d = []
    d += ['=== couverture', f"surtitre: {a['categorie'].capitalize()}",
          f"titre: {a['titre']}", '# À raccourcir : 9 mots au plus, une promesse ou une question, un *mot* en italique.',
          '']
    if intro:
        d += ['=== idee', 'surtitre: Le constat', f'texte: {resume(intro[0])}', '']

    for niveau, titre, paras, points in sections:
        m = re.match(r'Le profil (\d)\s*(?::\s*(.*))?$', titre)
        if niveau == 'h3' and m:
            d += bloc_profil(m.group(1), capitale(m.group(2) or f'Le profil {m.group(1)}'), paras) + ['']
            continue
        if niveau == 'h2' and not paras and not points:
            continue  # titre de groupe (ex. « Les profils 8, 9 et 1 ») : les profils suivent
        questions = [phrases(p)[0] for p in paras if phrases(p) and phrases(p)[0].endswith('?')]
        if points or len(questions) >= 2:
            items = points or questions
            d += ['=== liste', f'titre: {titre}'] + [f'- {i}' for i in items[:4]] + ['']
            continue
        if paras:
            d += ['=== idee', f'titre: {titre}', f'texte: {resume(paras[0])}', '']

    d += ['=== fin', "titre: Lire l'article *complet*",
          'texte: Sur enneagramme.co, rubrique Blog. Enregistrez ce carrousel pour y revenir.', '']

    mc = f"{MOTS_CLICS_BASE} {MOTS_CLICS.get(a['categorie'].upper(), '')}".strip()
    desc = a['description']
    d += ['=== legende-instagram', desc, '',
          'Et vous, vous reconnaissez-vous dans l\'un de ces portraits ? Dites-le en commentaire.', '',
          '→ Article complet : lien en bio', '↻ Enregistrez ce carrousel pour y revenir', '', mc, '',
          '=== legende-facebook', desc, '',
          'Et vous, vous reconnaissez-vous dans l\'un de ces portraits ?', '',
          "Lire l'article complet : {lien}", '',
          '=== legende-youtube', desc, '', "L'article complet : {lien}", '',
          '=== legende-google', desc, "L'article complet est à lire sur notre blog.", '']

    nb = sum(1 for l in d if l.startswith('=== ') and not l.startswith('=== legende'))
    tete = [f"article: {a['slug']}", '# youtube: 1, 2, 3, 4, ' + str(nb) + '   (5 diapositives au plus)',
            f'# {nb} diapositives (Instagram : 20 au plus). Trame : contenu/carrousels/TRAME.md']
    if nb > 20:
        tete.append(f'# ⚠ À réduire : {nb - 20} diapositives de trop pour Instagram (regroupez ou supprimez des blocs).')
    tete.append('')
    return '\n'.join(tete + d)


# ───────────────────────── Lecture d'une trame ─────────────────────────

def lire_trame(f):
    meta, diapos, legendes = {}, [], {}
    courant, cle = None, None
    for brut in f.read_text(encoding='utf-8').splitlines():
        ligne = brut.rstrip()
        if ligne.startswith('#') and not (courant and courant.get('_legende')):
            continue
        m = re.match(r'===\s*([\w-]+)', ligne)
        if m:
            typ = m.group(1)
            if typ.startswith('legende-'):
                courant = {'_legende': typ[8:], '_lignes': []}
                legendes[typ[8:]] = courant['_lignes']
            else:
                courant = {'type': typ, 'points': []}
                diapos.append(courant)
            cle = None
            continue
        if courant is None:
            m = re.match(r'([\w-]+)\s*:\s*(.*)', ligne)
            if m:
                meta[m.group(1)] = m.group(2).strip()
            continue
        if '_legende' in courant:
            courant['_lignes'].append(ligne)
            continue
        if not ligne.strip():
            continue
        if ligne.lstrip().startswith('- '):
            courant['points'].append(ligne.strip()[2:])
            cle = None
            continue
        m = re.match(r'([a-z-]+)\s*:\s*(.*)', ligne)
        if m and m.group(1) in ('surtitre', 'titre', 'texte', 'citation', 'numero', 'signal', 'aide',
                                'libelle-signal', 'libelle-aide'):
            cle = m.group(1)
            courant[cle] = m.group(2).strip()
        elif cle:
            courant[cle] += ' ' + ligne.strip()
        elif courant['points']:
            courant['points'][-1] += ' ' + ligne.strip()
    legendes = {k: '\n'.join(v).strip() for k, v in legendes.items()}
    return meta, diapos, legendes


# ───────────────────────── Rendu HTML ─────────────────────────

def riche(t):
    """Échappe, puis *mot* → italique serif ; guillemets français insécables."""
    t = html.escape((t or '').replace("'", '’'), quote=False)
    t = re.sub(r'\*(.+?)\*', r'<em>\1</em>', t)
    t = re.sub(r'«\s*', '«&nbsp;', t)
    t = re.sub(r'\s*»', '&nbsp;»', t)
    return re.sub(r'\s+([?!:;])', r'&nbsp;\1', t)


def html_diapo(d, i, total, a, fmt):
    typ = d['type']
    sombre = typ in ('couverture', 'fin')
    pied_droite = ''
    if total == 1:
        pied_droite = ''
    elif i == 1:
        pied_droite = '<span class="pilule">Glissez <span class="fl">→</span></span>'
    elif i < total:
        pied_droite = '<span class="fl">→</span>'
    corps = fond = ''
    if typ == 'couverture':
        fond = (f'<div class="art couv-art" data-style="{a["art_style"]}" data-n="{a["art_n"]}" '
                f'data-seed="{a["slug"]}.html" data-tone="dark"></div>')
        corps = (f'<div class="contenu fit bas">'
                 + (f'<p class="surtitre">{riche(d.get("surtitre"))}</p>' if d.get('surtitre') else '')
                 + f'<h1 class="titre-xl">{riche(d.get("titre"))}</h1>'
                 + (f'<p class="chapo">{riche(d.get("texte"))}</p>' if d.get('texte') else '')
                 + '</div>')
    elif typ == 'profil':
        corps = (f'<div class="contenu fit profil">'
                 f'<div class="profil-tete"><span class="numero">{riche(d.get("numero"))}</span>'
                 f'<div><p class="surtitre">Le profil {riche(d.get("numero"))}</p>'
                 f'<h2 class="titre">{riche(d.get("titre"))}</h2></div></div>'
                 + (f'<blockquote class="citation">«&nbsp;{riche(d["citation"])}&nbsp;»</blockquote>' if d.get('citation') else '')
                 + '<dl class="reperes">'
                 + (f'<div><dt>{riche(d.get("libelle-signal", "Premier signal"))}</dt><dd>{riche(d["signal"])}</dd></div>' if d.get('signal') else '')
                 + (f'<div><dt>{riche(d.get("libelle-aide", "Ce qui aide"))}</dt><dd>{riche(d["aide"])}</dd></div>' if d.get('aide') else '')
                 + '</dl></div>')
    elif typ == 'liste':
        corps = ('<div class="contenu fit">'
                 + (f'<p class="surtitre">{riche(d.get("surtitre"))}</p>' if d.get('surtitre') else '')
                 + f'<h2 class="titre-l">{riche(d.get("titre"))}</h2><ol class="liste">'
                 + ''.join(f'<li><span class="n">{k:02d}</span><span>{riche(p)}</span></li>'
                           for k, p in enumerate(d['points'], 1))
                 + '</ol></div>')
    elif typ == 'fin':
        corps = ('<div class="contenu fit bas">'
                 + f'<h2 class="titre-xl">{riche(d.get("titre"))}</h2>'
                 + (f'<p class="chapo">{riche(d.get("texte"))}</p>' if d.get('texte') else '')
                 + f'<p class="url">enneagramme.co</p>'
                 + '<p class="signature">Benjamin Ali Aboudou · Ennéagramme · Montréal et en ligne</p>'
                 + '</div>')
    else:  # idee
        corps = ('<div class="contenu fit">'
                 + (f'<p class="surtitre">{riche(d.get("surtitre"))}</p>' if d.get('surtitre') else '')
                 + (f'<h2 class="titre-l">{riche(d.get("titre"))}</h2>' if d.get('titre') else '')
                 + (f'<blockquote class="citation">«&nbsp;{riche(d["citation"])}&nbsp;»</blockquote>' if d.get('citation') else '')
                 + (f'<p class="texte">{riche(d.get("texte"))}</p>' if d.get('texte') else '')
                 + '</div>')
    w, h = FORMATS[fmt]
    return f'''<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Instrument+Sans:ital,wght@0,400..700;1,400..700&family=Instrument+Serif:ital@0;1&display=swap">
<link rel="stylesheet" href="{(GABARIT / 'diapo.css').as_uri()}">
<style>:root{{--w:{w}px;--h:{h}px;--u:{min(w, h) / 1080:.4f}px}}</style>
</head><body class="{'sombre' if sombre else ''} f-{fmt} t-{typ}">
{fond}<header><span class="marque">Ennéagramme</span><span class="compteur">{f'{i:02d} / {total:02d}' if total > 1 else ''}</span></header>
<main>{corps}</main>
<footer><span>{'' if typ == 'fin' else 'enneagramme.co'}</span>{pied_droite}</footer>
<script src="{(ROOT / 'dist' / 'art.js').as_uri()}"></script>
</body></html>'''


def images(cible):
    f = pathlib.Path(cible)
    if not f.exists():
        f = trame_de(cible)
        if not f:
            sys.exit(f"Pas de trame pour « {cible} ». Créez-la d'abord : python3 outils/carrousel.py trame {cible}")
    meta, diapos, legendes = lire_trame(f)
    slug = meta.get('article') or re.sub(r'^\d{4}-\d{2}-\d{2}-', '', f.stem)
    a = lire_article(slug)
    if not diapos:
        sys.exit(f'Aucune diapositive dans {f}.')
    total = len(diapos)
    if total > 20:
        print(f'Attention : {total} diapositives, Instagram en accepte 20 au plus.')

    if meta.get('youtube'):
        yt = [int(x) for x in re.findall(r'\d+', meta['youtube']) if 1 <= int(x) <= total][:5]
    else:
        yt = sorted(set([1, 2, 3, 4, total][:min(5, total)]))
    jeux = {
        'instagram-facebook': list(range(1, total + 1)),
        'youtube': yt,
        'google': [1],
    }

    dossier = SORTIE / slug
    tmp = dossier / '.html'
    tmp.mkdir(parents=True, exist_ok=True)
    taches = []
    for fmt, nums in jeux.items():
        (dossier / fmt).mkdir(exist_ok=True)
        for old in (dossier / fmt).glob('*.png'):
            old.unlink()
        for k, n in enumerate(nums, 1):
            # Le compteur suit la plateforme (YouTube : 1 / 5) ; Google : une image seule, sans compteur ni flèche
            idx, tot = (k, len(nums)) if fmt != 'google' else (1, 1)
            src = tmp / f'{fmt}-{k:02d}.html'
            src.write_text(html_diapo(diapos[n - 1], idx, tot, a, fmt), encoding='utf-8')
            nom = 'couverture.png' if fmt == 'google' else f'{k:02d}.png'
            w, h = FORMATS[fmt]
            taches.append({'html': str(src), 'png': str(dossier / fmt / nom), 'w': w, 'h': h})

    subprocess.run(['node', str(GABARIT / 'capture.js')], input=json.dumps(taches), text=True,
                   check=True, cwd=str(GABARIT))

    lien = f'{SITE}/{slug}.html'
    noms = {'instagram': 'INSTAGRAM', 'facebook': 'FACEBOOK', 'youtube': 'YOUTUBE (onglet Posts)',
            'google': 'FICHE GOOGLE (bouton « En savoir plus »)'}
    out = [f"Carrousel : {a['titre']}", f'Article : {lien}', '']
    for k, nom in noms.items():
        t = legendes.get(k, '').replace('{lien}', lien)
        out += ['═' * 60, nom, '═' * 60, t, '']
        if k == 'google':
            out += [f'Bouton : En savoir plus → {lien}', f'({len(t)} caractères ; 1 500 au plus)', '']
        if k == 'instagram':
            out += [f'({len(t)} caractères ; 2 200 au plus)', '']
    (dossier / 'legendes.txt').write_text('\n'.join(out), encoding='utf-8')
    for x in tmp.glob('*.html'):
        x.unlink()
    tmp.rmdir()
    print(f'{dossier.relative_to(ROOT)}/ : {total} diapositives Instagram/Facebook, '
          f'{len(yt)} YouTube ({", ".join(map(str, yt))}), 1 Google, legendes.txt')


# ───────────────────────── Commandes ─────────────────────────

def main():
    p = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    sp = p.add_subparsers(dest='cmd', required=True)
    sp.add_parser('liste', help='articles publiés et carrousels existants')
    t = sp.add_parser('trame', help="pré-remplit la trame d'un article publié")
    t.add_argument('slug')
    t.add_argument('--force', action='store_true', help='écrase une trame existante')
    i = sp.add_parser('images', help='génère les images et les légendes')
    i.add_argument('cible', help='slug de l\'article ou chemin de la trame')
    args = p.parse_args()

    if args.cmd == 'liste':
        lignes = []
        for slug in articles_publies():
            a = lire_article(slug)
            lignes.append((iso(a['date']), slug, '✓ trame' if trame_de(slug) else ''))
        for d, slug, ok in sorted(lignes, reverse=True):
            print(f'{d}  {ok:8} {slug}')
    elif args.cmd == 'trame':
        slug = re.sub(r'\.html$', '', args.slug)
        a = lire_article(slug)
        existante = trame_de(slug)
        if existante and not args.force:
            sys.exit(f'La trame existe déjà : {existante.relative_to(ROOT)} (--force pour la remplacer)')
        f = TRAMES / f"{iso(a['date'])}-{slug}.txt"
        TRAMES.mkdir(parents=True, exist_ok=True)
        f.write_text(brouillon(a), encoding='utf-8')
        print(f'{f.relative_to(ROOT)} : à relire et raccourcir, puis « python3 outils/carrousel.py images {slug} »')
    else:
        images(args.cible)


if __name__ == '__main__':
    main()
