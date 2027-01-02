#!/usr/bin/env python3
"""Teste le parcours d'achat de /cours/ avec de faux Stripe et Brevo, sans réseau ni vraie clé.
Usage : python3 outils/tester-cours.py   (il faut PHP avec pdo_sqlite)"""
import hashlib, hmac, http.cookiejar, json, os, re, shutil, subprocess, tempfile, threading, time
import urllib.error, urllib.parse as up, urllib.request as ur
from http.server import BaseHTTPRequestHandler, HTTPServer

RACINE = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
SITE, FAUX = "http://127.0.0.1:8190", "http://127.0.0.1:8191"
COURS, SECRET = "quest-ce-que-lenneagramme", "whsec_test"
sessions, courriels, taux, versions = {}, [], [], set()

class Faux(BaseHTTPRequestHandler):
    def log_message(self, *a): pass
    def rep(self, o, code=200):
        self.send_response(code); self.end_headers(); self.wfile.write(json.dumps(o).encode())
    def do_GET(self):
        versions.add(self.headers["Stripe-Version"])
        s = sessions.get(self.path.rsplit("/", 1)[-1]); self.rep(s or {"error": {"message": "inconnue"}}, 200 if s else 404)
    def do_POST(self):
        corps = self.rfile.read(int(self.headers["Content-Length"])).decode()
        if "smtp" in self.path: courriels.append(json.loads(corps)); return self.rep({"messageId": "1"}, 201)
        p = dict(up.parse_qsl(corps)); versions.add(self.headers["Stripe-Version"])
        if "tax_rates" in self.path: taux.append(p); return self.rep({"id": f"txr_{len(taux)}"} if p["inclusive"] == "false" else {})
        i = f"cs_test_{len(sessions) + 1:06d}"
        sessions[i] = {"id": i, "url": f"{FAUX}/payer/{i}", "payment_status": "unpaid", "payment_intent": "pi_" + i, "params": p,
            "amount_total": sum(int(v) for k, v in p.items() if k.endswith("[unit_amount]")), "client_reference_id": p["client_reference_id"],
            "metadata": {k[9:-1]: v for k, v in p.items() if k.startswith("metadata[")}, "customer_details": {"email": None}}
        self.rep(sessions[i])

class SansRedirection(ur.HTTPRedirectHandler):
    def redirect_request(self, *a): return None

class Navigateur:
    def __init__(self):
        self.o = ur.build_opener(ur.ProxyHandler({}), SansRedirection, ur.HTTPCookieProcessor(http.cookiejar.CookieJar()))
    def va(self, chemin, donnees=None, entetes={}):
        d = donnees if donnees is None or isinstance(donnees, bytes) else up.urlencode(donnees).encode()
        try: r = self.o.open(ur.Request(SITE + chemin, d, entetes))
        except urllib.error.HTTPError as err: r = err
        return r.status, r.headers.get("Location", ""), r.read().decode()

def signe(evt, secret=SECRET, age=0):
    c = json.dumps(evt).encode(); t = int(time.time()) - age
    return c, {"Stripe-Signature": f"t={t},v1=" + hmac.new(secret.encode(), f"{t}.".encode() + c, hashlib.sha256).hexdigest(), "Content-Type": "application/json"}

ok = 0
def verifie(nom, cond):
    global ok
    if not cond: raise SystemExit(f"ÉCHEC : {nom}")
    ok += 1; print("✓", nom)

def config(dossier, **plus):
    c = {"url": SITE, "apercu": "", "donnees": dossier + "/donnees", "stripe_cle": "sk_test", "stripe_webhook": SECRET, "stripe_api": FAUX, "brevo_api": FAUX,
         "brevo_cle": "x", "whatsapp": "+1 555 0100", "expediteur": {"name": "T", "email": "t@exemple.test"}, "bunny_bibliotheque": "42", "bunny_cle_jeton": "cle",
         "prix": {"pack": 0}, "videos_essai": {COURS: "video-1"}} | plus
    with open(dossier + "/config.php", "w") as f: f.write("<?php return json_decode(<<<'J'\n" + json.dumps(c) + "\nJ, true);")

def ajoute(nav, produit=COURS, action="ajouter", **k): return nav.va("/cours/panier.php", {"action": action, "produit": produit}, **k)

def achete(nav, adresse, *produits):
    for p in produits or (COURS,): ajoute(nav, p)
    _, lien, _ = nav.va("/cours/acheter.php", {"conditions": "1", "lieu": "QC"})
    s = sessions[lien.rsplit("/", 1)[-1]]; s["payment_status"] = "paid"; s["customer_details"]["email"] = adresse
    return s

def dates():
    """Textes « à venir » avec des dates d'essai, sans toucher à cours.json."""
    code = """const COURS = true; require $argv[1] . '/cours/inc/lib.php'; $c = json_decode(file_get_contents($argv[1] . '/donnees/cours.json'), true);
        $a = date('Y') + 1; $c['parutions'] = ['Les fondations' => "$a-02", "La carte d'ensemble" => "$a-03", 'Les neuf profils' => "$a-08", 'Les duos' => '2020-01'];
        $d = sys_get_temp_dir() . '/cours-dates-' . getmypid(); mkdir("$d/cours/inc", 0700, true); mkdir("$d/donnees"); copy($argv[1] . '/cours/inc/lib.php', "$d/cours/inc/lib.php");
        file_put_contents("$d/donnees/cours.json", json_encode($c)); echo $d;"""
    d = subprocess.run(["php", "-r", code, RACINE], capture_output=True, text=True, check=True).stdout
    voir = "const COURS = true; require $argv[1] . '/cours/inc/lib.php'; echo json_encode(array_map('a_venir', ['le-symbole', 'essentiel', 'le-duo-1-1', 'univers-soi']), JSON_UNESCAPED_UNICODE);"
    try: r = json.loads(subprocess.run(["php", "-r", voir, d], capture_output=True, text=True, check=True).stdout)
    finally: shutil.rmtree(d)
    an = time.localtime().tm_year + 1
    verifie("dates annoncées : mois du cours, dernier mois du bundle, rien si passé ou absent",
        r == [f"À venir en février {an}", f"À venir en août {an}", "À venir", "À venir"])

def parcours(d):
    visiteur = Navigateur()
    liste = visiteur.va("/cours/")[2]
    verifie("page de tous les cours", liste.count('class="carte"') == 6 and len(re.findall(r"<li[ >]", liste)) == 272 and liste.count("Ajouter au panier</button>") == 2)
    verifie("dernier cours en avant, avec son bouton d'achat", 'class="dernier carte"' in liste and liste.index('class="dernier carte"') < liste.index("Ajouter au panier</button>") < liste.index('class="lot'))
    verifie("cercles réguliers seulement", 'data-style="champ"' not in liste and 'data-style="cercles"' in liste)
    verifie("page de vente avec son prix", "0,99\u00a0$" in visiteur.va("/cours/?cours=" + COURS)[2])
    vente = visiteur.va("/cours/?cours=" + COURS)[2]; fiche = json.loads(re.search(r'<script type="application/ld\+json">(.*?)</script>', vente, re.S)[1])
    verifie("pour Google : adresse officielle, titre et cours décrit", f'<link rel="canonical" href="https://enneagramme.co/cours/?cours={COURS}">' in vente and '<link rel="canonical" href="https://enneagramme.co/cours/">' in liste
        and "<title>Cours d&#039;Ennéagramme en ligne" in liste and fiche["@type"] == "Course" and fiche["offers"]["price"] == "0.99" and "canonical" not in visiteur.va("/cours/panier.php")[2])
    verifie("espace fermé sans connexion", visiteur.va("/cours/espace.php")[1].endswith("connexion.php"))
    verifie("vidéo fermée sans connexion", visiteur.va("/cours/lecture.php?cours=" + COURS)[1].endswith("connexion.php"))
    verifie("conditions obligatoires", "info=conditions" in (ajoute(visiteur), visiteur.va("/cours/acheter.php", {"x": "1"}))[1][1])
    verifie("lieu obligatoire, et connu", all("info=lieu" in visiteur.va("/cours/acheter.php", {"conditions": "1"} | l)[1] for l in ({}, {"lieu": "ZZ"})))
    verifie("taxes affichées : 0,05 $ et 0,10 $ au Québec", re.search(r'value="QC" data-taxes="0,15\s\$" data-total="1,14\s\$"', visiteur.va("/cours/panier.php")[2]) is not None)
    verifie("France : aucune taxe", not any("tax_rates" in k for k in (visiteur.va("/cours/acheter.php", {"conditions": "1", "lieu": "FR"}), list(sessions.values())[-1])[1]["params"]) and not taux)
    verifie("produit sans prix refusé", ajoute(visiteur, "pack")[0] == 404 and ajoute(visiteur, "le-symbole")[0] == 404)
    verifie("panier vide : pas de paiement", Navigateur().va("/cours/acheter.php", {"conditions": "1"})[1].endswith("panier.php"))
    verifie("formulaire venu d'un autre site refusé", visiteur.va("/cours/acheter.php", {"conditions": "1"}, {"Origin": "https://ailleurs.test"})[0] == 405)
    chez = lambda o: Navigateur().va("/cours/panier.php", {"action": "ajouter", "produit": COURS}, {"Host": "www.enneagramme.co", "Origin": o})
    verifie("adresse du visiteur suivie, autre site toujours refusé", chez("https://www.enneagramme.co")[1].startswith("https://www.enneagramme.co/cours/panier.php") and chez("https://ailleurs.test")[0] == 405)
    a = Navigateur(); s = achete(a, "Anne@Exemple.test")
    verifie("montant et devise envoyés à Stripe", s["amount_total"] == 99 and s["params"]["line_items[0][price_data][currency]"] == "cad" and s["params"]["payment_method_types[0]"] == "card")
    verifie("marque du site posée sur ce paiement seulement", s["params"].get("branding_settings[display_name]") == "Enneagramme.co" and s["params"].get("payment_intent_data[statement_descriptor_suffix]") == "ENNEAGRAMME")
    c, h = signe({"type": "checkout.session.completed", "data": {"object": {"id": "cs_autre", "payment_status": "paid", "metadata": {"commande": "12"}, "customer_details": {"email": "autre@exemple.test"}}}})
    n = len(courriels); verifie("autre vente du même compte Stripe ignorée", visiteur.va("/cours/webhook.php", c, h)[0] == 200 and len(courriels) == n)
    verifie("Québec : TPS 5 % et TVQ 9,975 %, créées une seule fois", [(t["display_name"], t["percentage"]) for t in taux] == [("TPS", "5"), ("TVQ", "9.975")]
        and [s["params"].get(f"line_items[0][tax_rates][{i}]") for i in (0, 1)] == ["txr_1", "txr_2"] and (achete(Navigateur(), "x@exemple.test"), len(taux))[1] == 2)
    s["payment_status"] = "unpaid"; s["amount_total"] = 114; s["total_details"] = {"amount_tax": 15}
    verifie("paiement non confirmé : pas d'accès", "achat=attente" in a.va("/cours/merci.php?session_id=" + s["id"])[1])
    s["payment_status"] = "paid"
    verifie("lien de retour volé : pas de connexion", "achat=ok" in Navigateur().va("/cours/merci.php?session_id=" + s["id"])[1])
    verifie("retour de l'acheteur : connecté", a.va("/cours/merci.php?session_id=" + s["id"])[1] == SITE + "/cours/merci.php")
    r = [m for m in courriels if m["subject"] == "Votre espace est ouvert"][-1]["htmlContent"].replace("\u00a0", " ")
    verifie("reçu dans le courriel d'achat", all(x in r for x in ("Les Services Ohayo Inc.", "TPS", "0,05 $ CA", "TVQ", "0,10 $ CA", "1,14 $ CA")))
    verifie("page merci avec le bon courriel", "anne@exemple.test" in a.va("/cours/merci.php")[2])
    verifie("durées : réelle pour ce cours, « environ » pour ce qui est prévu", all(x in liste.replace("\u00a0", " ") for x in ("25 min</p>", "23 vidéos · environ 4 h</p>")))
    prix = re.sub(r"<[^>]+>", "", liste.replace("\u00a0", " "))
    verifie("prix normal barré sur les bundles", all(x in prix for x in ("19,99 $ au lieu de 22,77 $", "12,99 $ au lieu de 14,85 $",
        "17,99 $ au lieu de 20,79 $", "14,99 $ au lieu de 16,83 $", "69,99 $ au lieu de 95,04 $")))
    verifie("ni total à terme ni prix à l'unité sur la page des cours", not any(x in liste for x in ("à terme", "à l'unité", "moins cher", "prévus")))
    verifie("panier vidé après l'achat, cours déjà acheté refusé", "Panier (" not in a.va("/cours/")[2] and ajoute(a)[1].endswith("info=deja"))
    c, h = signe({"type": "checkout.session.completed", "data": {"object": s}})
    verifie("webhook répété : un seul courriel", visiteur.va("/cours/webhook.php", c, h)[2] == "ok" and len(courriels) == 1)
    page = a.va("/cours/lecture.php?cours=" + COURS)[2]
    m = re.search(r"/embed/42/video-1\?token=([0-9a-f]{64})&amp;expires=(\d+)", page)
    verifie("lien vidéo signé", m and m[1] == hashlib.sha256(f"clevideo-1{m[2]}".encode()).hexdigest() and int(m[2]) > time.time())
    vu = lambda nav=a, **k: nav.va("/cours/avancee.php", {"cours": COURS, "js": "1", **k})
    verifie("avancée fermée sans connexion ni achat", vu(visiteur, action="vu", tranches=1)[0] == 401 and vu(action="vu", tranches=1, cours="le-symbole")[0] == 403)
    verifie("part regardée cumulée", json.loads(vu(action="vu", tranches=0b11, position=30)[2])["pourcent"] == 10 and json.loads(vu(action="vu", tranches=0b110, position=95)[2])["pourcent"] == 15)
    verifie("avancée affichée, reprise au bon endroit", "15 % vu" in a.va("/cours/espace.php")[2] and "Reprendre" in a.va("/cours/espace.php")[2] and 'data-position="95"' in a.va("/cours/lecture.php?cours=" + COURS)[2])
    verifie("valeurs fantaisistes bornées", json.loads(vu(action="vu", tranches=1 << 40, position=-5)[2])["pourcent"] == 15)
    verifie("terminé à 90 %", json.loads(vu(action="vu", tranches=2**18 - 1)[2]) == {"pourcent": 100, "termine": True} and "1 cours terminé sur 1" in a.va("/cours/espace.php")[2])
    verifie("reste terminé quand la lecture continue", json.loads(vu(action="vu", tranches=2**18 - 1)[2])["termine"])
    verifie("à revoir, et cela reste", not json.loads(vu(action="termine", valeur=0)[2])["termine"] and not json.loads(vu(action="vu", tranches=2**19 - 1)[2])["termine"])
    vu(action="note", texte="Mes <b>mots</b>"); lecture = a.va("/cours/lecture.php?cours=" + COURS)[2]
    verifie("exercice et notes", "Une scène au ralenti" in lecture and "Mes &lt;b&gt;mots&lt;/b&gt;</textarea>" in lecture)
    n = len(courriels); a.va("/cours/contact.php", {"message": "Bonjour <i>", "cours": COURS}); m = courriels[-1]
    verifie("message à Benjamin, réponse vers l'apprenant", len(courriels) == n + 1 and m["replyTo"]["email"] == "anne@exemple.test" and m["to"][0]["email"] == "t@exemple.test" and "&lt;i&gt;" in m["htmlContent"])
    verifie("message vide ou sans connexion refusé", "Écrivez votre message" in a.va("/cours/contact.php", {"message": " "})[2] and visiteur.va("/cours/contact.php")[1].endswith("connexion.php") and len(courriels) == n + 1)
    courriels.pop()
    contact = a.va("/cours/contact.php?cours=" + COURS)[2]
    verifie("messageries : seulement celles renseignées", "https://wa.me/15550100?text=Bonjour%20Benjamin" in contact and "l%27Enn%C3%A9agramme" in contact and "//t.me" not in contact and "https://m.me/1480261718497294" in contact)
    verifie("numéro jamais montré au public", "wa.me" not in visiteur.va("/cours/?cours=" + COURS)[2] + visiteur.va("/cours/contact.php")[2])
    verifie("cours non acheté refusé", a.va("/cours/lecture.php?cours=le-symbole")[1].endswith("espace.php"))

    b = Navigateur(); connexion = lambda **k: b.va("/cours/connexion.php", {"courriel": "anne@exemple.test", **k})
    inconnu = b.va("/cours/connexion.php", {"courriel": "inconnu@exemple.test"})[2]
    verifie("courriel inconnu : rien d'envoyé", len(courriels) == 1 and "un code vient" in inconnu)
    connexion(); code = courriels[-1]["subject"][:6]; faux = f"{(int(code) + 1) % 10**6:06d}"
    verifie("mauvais code refusé", "pas valable" in connexion(code=faux)[2])
    verifie("bon code accepté", connexion(code=code)[1].endswith("espace.php"))
    verifie("code utilisable une seule fois", "pas valable" in connexion(code=code)[2])
    connexion(); code = courriels[-1]["subject"][:6]; faux = f"{(int(code) + 1) % 10**6:06d}"
    for _ in range(5): connexion(code=faux)
    verifie("code bloqué après 5 erreurs", "pas valable" in connexion(code=code)[2])
    n = len(courriels)
    for _ in range(4): connexion()
    verifie("envois de codes limités", len(courriels) == n + 1)
    b.va("/cours/deconnexion.php", {"x": "1"})
    verifie("déconnexion", b.va("/cours/espace.php")[1].endswith("connexion.php"))

    for nom, args in (("fausse signature", {"secret": "autre"}), ("ancienne signature", {"age": 900})):
        c, h = signe({"type": "checkout.session.completed", "data": {"object": s}}, **args)
        verifie(f"webhook refusé : {nom}", visiteur.va("/cours/webhook.php", c, h)[0] == 400)
    for complet in (False, True):
        c, h = signe({"type": "charge.refunded", "data": {"object": {"refunded": complet, "payment_intent": s["payment_intent"]}}}); visiteur.va("/cours/webhook.php", c, h)
        verifie("remboursement " + ("complet : accès fermé" if complet else "partiel : accès gardé"), ("<iframe" in a.va("/cours/lecture.php?cours=" + COURS)[2]) != complet)
    visiteur.va("/cours/merci.php?session_id=" + s["id"])
    vide = a.va("/cours/espace.php")[2]; verifie("espace vide : une phrase et un lien", "pas encore de cours" in vide and "Voir les cours" in vide)
    verifie("un remboursement ne se rouvre pas", a.va("/cours/lecture.php?cours=" + COURS)[1].endswith("espace.php"))

    tous = {c: "v-" + c for c in json.load(open(RACINE + "/donnees/cours.json"))["cours"]}
    deux = {COURS: "video-1", "les-ailes": "video-11"}
    note = "1 cours disponible aujourd&#039;hui. Les prochains s&#039;ajoutent"
    config(d, prix={}); m = Navigateur(); s = achete(m, "marc@exemple.test"); m.va("/cours/merci.php?session_id=" + s["id"])
    verifie("bibliothèque proposée à qui a déjà le cours 1", ajoute(m, "pack")[1].endswith("panier.php") and all(note in m.va(u)[2] for u in ("/cours/", "/cours/panier.php")))
    s = achete(m, "marc@exemple.test", "pack"); m.va("/cours/merci.php?session_id=" + s["id"])
    verifie("bibliothèque vendue à 74,99 $, ce qui est disponible dit à Stripe et dans le courriel", s["metadata"]["p1"] == "pack" and "1 cours disponible" in str(s["params"])
        and note in [x for x in courriels if x["subject"] == "Votre espace est ouvert"][-1]["htmlContent"] and "7499" in str(s["params"]))
    config(d, prix={}, videos_essai={COURS: "video-1", "ce-que-lenneagramme-nest-pas": "video-2"})
    verifie("bibliothèque : le cours 2 s'ouvre sans repayer, déjà achetée refusée", "video-2" in m.va("/cours/lecture.php?cours=ce-que-lenneagramme-nest-pas")[2] and ajoute(m, "pack")[1].endswith("info=deja"))
    config(d, prix={"essentiel": 1900, "pack": 2900}, videos_essai=deux); p = Navigateur()
    page = p.va("/cours/")[2]
    verifie("bundle incomplet pas en vente, bibliothèque oui", "29\u00a0$" in page and ajoute(p, "essentiel")[0] == 404)
    s = achete(p, "lea@exemple.test", COURS, "les-ailes")
    verifie("deux cours dans un seul paiement", s["amount_total"] == 198 and s["metadata"]["p2"] and "line_items[1][price_data][unit_amount]" in s["params"])
    n = len(courriels); p.va("/cours/merci.php?session_id=" + s["id"])
    verifie("les deux cours ouverts, un seul courriel", all("<iframe" in p.va("/cours/lecture.php?cours=" + c)[2] for c in deux) and len(courriels) == n + 1)
    c, h = signe({"type": "charge.refunded", "data": {"object": {"refunded": True, "payment_intent": s["payment_intent"]}}}); visiteur.va("/cours/webhook.php", c, h)
    verifie("remboursement du panier : tout se ferme", all("<iframe" not in p.va("/cours/lecture.php?cours=" + c)[2] for c in deux))

    p = Navigateur(); ajoute(p); ajoute(p, "les-ailes")
    verifie("nombre d'articles affiché", "Panier (2)" in p.va("/cours/")[2])
    ajoute(p, "les-ailes", "retirer"); verifie("article retiré", "Panier (1)" in p.va("/cours/panier.php")[2])
    verifie("bibliothèque : cours compris retiré du panier", ajoute(p, "pack")[1].endswith("info=compris") and "Panier (1)" in p.va("/cours/panier.php")[2])
    verifie("cours compris dans le panier refusé", ajoute(p)[1].endswith("info=deja"))
    s = achete(p, "paul@exemple.test", "pack"); p.va("/cours/merci.php?session_id=" + s["id"])
    verifie("pack payé une seule fois au bon prix", s["amount_total"] == 2900)
    verifie("pack : cours 4 pas encore prêt", p.va("/cours/lecture.php?cours=le-symbole")[1].endswith("espace.php"))
    config(d, prix={"essentiel": 1900, "pack": 2900}, videos_essai=tous)
    verifie("pack : nouveau cours ouvert sans repayer", "v-le-symbole" in p.va("/cours/lecture.php?cours=le-symbole")[2])
    q = Navigateur(); s = achete(q, "zoe@exemple.test", "essentiel"); q.va("/cours/merci.php?session_id=" + s["id"])
    verifie("bundle complet : ses cours sont ouverts", s["amount_total"] == 1900 and "v-le-profil-9" in q.va("/cours/lecture.php?cours=le-profil-9")[2])
    verifie("bundle déjà acheté refusé, bibliothèque encore possible", ajoute(q, "essentiel")[1].endswith("info=deja") and ajoute(q, "pack")[1].endswith("panier.php"))

    cat = lambda *prefixes: {c: "v" for c in tous if c.startswith(prefixes)}
    config(d, prix={}, videos_essai=cat("le-duo-2-7") | {c: "v" for c, x in json.load(open(RACINE + "/donnees/cours.json"))["cours"].items()
        if x["univers"] == "Couple" and x.get("profils") in (None, [2], [7])})
    q = Navigateur(); page = q.va("/cours/")[2]
    verifie("menu des duos : seul le duo prêt se choisit", 'value="duo-2-7">' in page and 'value="duo-2-8" disabled' in page and ajoute(q, "duo-2-8")[0] == 404 and ajoute(q, "duo-7-2")[0] == 404)
    s = achete(q, "duo@exemple.test", "duo-2-7"); q.va("/cours/merci.php?session_id=" + s["id"])
    espace = q.va("/cours/espace.php")[2]
    verifie("duo : 17 cours ouverts à 14,99 $", s["amount_total"] == 1499 and len(set(re.findall(r"lecture\.php\?cours=([\w-]+)", espace))) == 17)
    config(d, prix={}, videos_essai=tous); q = Navigateur()
    verifie("prix normal barré sur la bibliothèque", "74,99 $ au lieu de 269,28 $" in re.sub(r"<[^>]+>", "", q.va("/cours/")[2].replace("\u00a0", " ")))
    attendus = {"pack": 7499, "essentiel": 1999, "trouver-son-profil": 1299, "profil-3": 1799, "duo-1-2": 1499, "duo-4-4": 999,
        "univers-theorie": 4499, "univers-soi": 3999, "univers-couple": 6999, "univers-travail": 4299, COURS: 99}
    verifie("prix de chaque bundle", all(achete(Navigateur(), "x@exemple.test", i)["amount_total"] == v for i, v in attendus.items()))
    verifie("nombre de vidéos par bundle", all(x in q.va("/cours/")[2] for x in ("23 vidéos", "15 vidéos", "21 vidéos", "17 vidéos", "62 vidéos", "55 vidéos", "96 vidéos", "59 vidéos", "272 cours disponibles")))

    verifie("version de Stripe fixée à chaque appel", versions == {"2025-09-30.clover"})
    config(d, stripe_cle="rk_live_x")
    verifie("clé réelle : les essais n'ouvrent rien", p.va("/cours/espace.php")[1].endswith("connexion.php") and os.path.exists(d + "/donnees/cours-reel.sqlite"))
    config(d, stripe_api="")
    verifie("clé de test sans mot secret : pages fermées au public", visiteur.va("/cours/")[0] == 404)
    config(d, apercu="secret")
    verifie("aperçu : invisible du public", visiteur.va("/cours/")[0] == 404 and visiteur.va("/cours/connexion.php")[0] == 404)
    verifie("aperçu : visible avec le mot secret", visiteur.va("/cours/?apercu=secret")[0] == 200 and visiteur.va("/cours/")[0] == 200)
    os.remove(d + "/config.php")
    verifie("sans configuration : pages introuvables", visiteur.va("/cours/")[0] == 404 and visiteur.va("/cours/webhook.php", b"{}")[0] == 404)

with tempfile.TemporaryDirectory() as d:
    config(d)
    faux = HTTPServer(("127.0.0.1", 8191), Faux); threading.Thread(target=faux.serve_forever, daemon=True).start()
    env = {k: v for k, v in os.environ.items() if "proxy" not in k.lower()} | {"COURS_CONFIG": d + "/config.php", "PHP_CLI_SERVER_WORKERS": "3"}
    journal = open(d + "/journal", "w")
    php = subprocess.Popen(["php", "-d", "opcache.enable=0", "-S", "127.0.0.1:8190", "-t", RACINE], env=env, stdout=journal, stderr=journal, start_new_session=True)
    try:
        dates(); time.sleep(1); parcours(d)
        defauts = [l for l in open(d + "/journal") if re.search(r"Warning|Fatal|Deprecated|Notice", l)]
        verifie("aucune erreur PHP", not defauts)
        print(f"\n{ok} vérifications réussies.")
    except BaseException:
        print(*[l for l in open(d + "/journal") if "PHP" in l or "[cours]" in l][-8:]); raise
    finally:
        os.killpg(php.pid, 15)
