#!/usr/bin/env python3
"""Teste le parcours d'achat de /cours/ avec de faux Stripe et Brevo, sans réseau ni vraie clé.
Usage : python3 outils/tester-cours.py   (il faut PHP avec pdo_sqlite)"""
import hashlib, hmac, http.cookiejar, json, os, re, subprocess, tempfile, threading, time
import urllib.error, urllib.parse as up, urllib.request as ur
from http.server import BaseHTTPRequestHandler, HTTPServer

RACINE = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
SITE, FAUX = "http://127.0.0.1:8190", "http://127.0.0.1:8191"
COURS, SECRET = "quest-ce-que-lenneagramme", "whsec_test"
sessions, courriels = {}, []

class Faux(BaseHTTPRequestHandler):
    def log_message(self, *a): pass
    def rep(self, o, code=200):
        self.send_response(code); self.end_headers(); self.wfile.write(json.dumps(o).encode())
    def do_GET(self):
        s = sessions.get(self.path.rsplit("/", 1)[-1]); self.rep(s or {"error": {"message": "inconnue"}}, 200 if s else 404)
    def do_POST(self):
        corps = self.rfile.read(int(self.headers["Content-Length"])).decode()
        if "smtp" in self.path: courriels.append(json.loads(corps)); return self.rep({"messageId": "1"}, 201)
        p = dict(up.parse_qsl(corps)); i = f"cs_test_{len(sessions) + 1:06d}"
        sessions[i] = {"id": i, "url": f"{FAUX}/payer/{i}", "payment_status": "unpaid", "payment_intent": "pi_" + i, "params": p,
            "amount_total": int(p["line_items[0][price_data][unit_amount]"]), "client_reference_id": p["client_reference_id"],
            "metadata": {"produit": p["metadata[produit]"], "conditions": p["metadata[conditions]"]}, "customer_details": {"email": None}}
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
         "brevo_cle": "x", "expediteur": {"name": "T", "email": "t@exemple.test"}, "bunny_bibliotheque": "42", "bunny_cle_jeton": "cle",
         "prix": {COURS: 99}, "videos": {COURS: "video-1"}} | plus
    with open(dossier + "/config.php", "w") as f: f.write("<?php return json_decode(<<<'J'\n" + json.dumps(c) + "\nJ, true);")

def achete(nav, adresse, produit=COURS):
    _, lien, _ = nav.va("/cours/acheter.php", {"produit": produit, "cours": COURS, "conditions": "1"})
    s = sessions[lien.rsplit("/", 1)[-1]]; s["payment_status"] = "paid"; s["customer_details"]["email"] = adresse
    return s

def parcours(d):
    visiteur = Navigateur()
    verifie("page de vente avec son prix", "0,99\u00a0$" in visiteur.va("/cours/")[2])
    verifie("espace fermé sans connexion", visiteur.va("/cours/espace.php")[1].endswith("connexion.php"))
    verifie("vidéo fermée sans connexion", visiteur.va("/cours/lecture.php?cours=" + COURS)[1].endswith("connexion.php"))
    verifie("conditions obligatoires", "erreur=conditions" in visiteur.va("/cours/acheter.php", {"produit": COURS, "cours": COURS})[1])
    verifie("produit sans prix refusé", visiteur.va("/cours/acheter.php", {"produit": "pack", "conditions": "1"})[0] == 404)
    verifie("formulaire venu d'un autre site refusé", visiteur.va("/cours/acheter.php", {"produit": COURS, "conditions": "1"}, {"Origin": "https://ailleurs.test"})[0] == 405)
    a = Navigateur(); s = achete(a, "Anne@Exemple.test")
    verifie("montant et devise envoyés à Stripe", s["amount_total"] == 99 and s["params"]["line_items[0][price_data][currency]"] == "cad")
    s["payment_status"] = "unpaid"
    verifie("paiement non confirmé : pas d'accès", "achat=attente" in a.va("/cours/merci.php?session_id=" + s["id"])[1])
    s["payment_status"] = "paid"
    verifie("lien de retour volé : pas de connexion", "achat=ok" in Navigateur().va("/cours/merci.php?session_id=" + s["id"])[1])
    verifie("retour de l'acheteur : connecté", a.va("/cours/merci.php?session_id=" + s["id"])[1] == SITE + "/cours/merci.php")
    verifie("page merci avec le bon courriel", "anne@exemple.test" in a.va("/cours/merci.php")[2])
    c, h = signe({"type": "checkout.session.completed", "data": {"object": s}})
    verifie("webhook répété : un seul courriel", visiteur.va("/cours/webhook.php", c, h)[2] == "ok" and len(courriels) == 1)
    page = a.va("/cours/lecture.php?cours=" + COURS)[2]
    m = re.search(r"/embed/42/video-1\?token=([0-9a-f]{64})&amp;expires=(\d+)", page)
    verifie("lien vidéo signé", m and m[1] == hashlib.sha256(f"clevideo-1{m[2]}".encode()).hexdigest() and int(m[2]) > time.time())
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
    verifie("un remboursement ne se rouvre pas", a.va("/cours/lecture.php?cours=" + COURS)[1].endswith("espace.php"))

    config(d, prix={COURS: 99, "pack": 2900}); p = Navigateur()
    verifie("cours seul et pack proposés ensemble", all(x in p.va("/cours/")[2] for x in ("0,99\u00a0$", "29\u00a0$", "prochaines vidéos sont incluses")))
    s = achete(p, "paul@exemple.test", "pack"); p.va("/cours/merci.php?session_id=" + s["id"])
    verifie("pack : cours 4 pas encore prêt", p.va("/cours/lecture.php?cours=le-symbole")[1].endswith("espace.php"))
    config(d, prix={COURS: 99, "pack": 2900}, videos={COURS: "video-1", "le-symbole": "video-4"})
    verifie("pack : nouveau cours ouvert sans repayer", "video-4" in p.va("/cours/lecture.php?cours=le-symbole")[2])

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
    php = subprocess.Popen(["php", "-d", "opcache.enable_cli=0", "-S", "127.0.0.1:8190", "-t", RACINE], env=env, stdout=journal, stderr=journal, start_new_session=True)
    try:
        time.sleep(1); parcours(d)
        defauts = [l for l in open(d + "/journal") if re.search(r"Warning|Fatal|Deprecated|Notice", l)]
        verifie("aucune erreur PHP", not defauts)
        print(f"\n{ok} vérifications réussies.")
    except BaseException:
        print(*[l for l in open(d + "/journal") if "PHP" in l or "[cours]" in l][-8:]); raise
    finally:
        os.killpg(php.pid, 15)
