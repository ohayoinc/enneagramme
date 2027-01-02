# Cours en ligne

Vente et lecture des cours vidéo sur le site. PHP et SQLite, sans dépendance. Tant que `cours-config.php`
n'existe pas sur le serveur, toutes ces pages répondent « introuvable » : fusionner ce dossier ne change rien en ligne.

| Page | Rôle |
|---|---|
| `index.php` | tous les cours et les bundles |
| `index.php?cours=…` | page de vente d'un cours (adresse à mettre sous les vidéos YouTube) |
| `panier.php` | panier, conditions de vente |
| `acheter.php` | ouvre la page de paiement Stripe pour le panier |
| `merci.php` | retour de Stripe, connecte l'acheteur |
| `webhook.php` | Stripe confirme un achat ou un remboursement |
| `connexion.php` | connexion par code envoyé par courriel (Brevo) |
| `espace.php`, `lecture.php` | cours du client, lecteur Bunny, avancée, exercice et notes |
| `avancee.php` | enregistre la part regardée, les cours terminés et les notes |
| `contact.php` | message d'un apprenant, envoyé par Brevo avec son adresse en réponse |

- Cours, bundles et prix (en cents, hors taxes) : `donnees/cours.json`. Chaque cours se vend seul, sous son identifiant.
  Un bundle de `produits` prend `"cours": "tous"` (cours futurs inclus), une liste, des `series` ou un `univers`.
  `familles` décrit « Tout sur le profil N » et « Notre duo », calculés d'après les `profils` de chaque cours.
- Un bundle ne se vend que lorsque toutes ses vidéos sont prêtes, sauf la bibliothèque.
- Dates annoncées : `"parutions": { "Les fondations": "2027-01" }` dans `cours.json`, par série et par mois. Un bundle affiche
  le mois de sa dernière vidéo manquante. Sans date, ou si elle est passée, la page dit seulement « À venir ».
- Taxes : `taxes` dans `cours.json`, par lieu choisi dans le panier. Une liste vide = aucune taxe. Les taux se créent
  tout seuls chez Stripe. Le lieu, l'adresse de facturation et les taxes de chaque achat sont gardés dans la base.
- Le panier retire de lui-même ce qui est déjà acheté ou compris dans un autre article.
- Vidéo d'un cours : son identifiant Bunny, `"video": "…"` dans `cours.json`. Absent, le cours est « À venir ».
- Sortie : `"sortie": "2027-01-12"` ; le cours à la date la plus récente (avec image et idées) est mis en avant en haut de /cours/.
- Durée : `"duree": 1517` (secondes) à côté de « video ». Les cours à venir comptent pour `minutes_prevues` (le bas de la fourchette) et le
  total est alors annoncé « environ ». Totaux et bundles se calculent tout seuls.
- Clés : `cours-config.php`, à côté de `newsletter-config.php`, au-dessus de `public_html`.
  Modèle : `inc/cours-config.example.php`. Jamais dans le dépôt, qui est public.
- Clients et achats : `cours-donnees/cours-reel.sqlite` (et `cours.sqlite` pour les essais, avec une clé de test), hors de `public_html`. À inclure dans les sauvegardes.
- Tests : `python3 outils/tester-cours.py` (faux Stripe et Brevo, sans réseau).

## Mise en service
1. **Bunny** : créer une bibliothèque Stream, y déposer la vidéo. Dans Security : activer MediaCage (Basic, gratuit),
   l'authentification par jeton de la vue intégrée et le blocage de l'accès direct aux fichiers, puis ajouter le domaine du
   site aux domaines autorisés, sans `https://` (et la version `www.` si elle existe).
2. **Stripe, en mode test** : copier la clé secrète. Créer un webhook vers `https://DOMAINE/cours/webhook.php` avec
   `checkout.session.completed`, `checkout.session.async_payment_succeeded` et `charge.refunded`, puis copier son secret.
3. **Hostinger** : créer `cours-config.php` d'après le modèle, avec un long mot secret dans `apercu`.
4. Ouvrir `https://DOMAINE/cours/?apercu=MOT` et acheter avec la carte de test 4242 4242 4242 4242.
5. **Ouverture** : clés Stripe réelles (et un webhook réel), `stripe_taxes` selon le comptable, puis `apercu` vidé en
   dernier. Avec une clé de test, les pages restent fermées si `apercu` est vide. Lien du menu : `outils/ouvrir-au-public.py`.

À vérifier avant l'ouverture : texte de la case de rétractation, conditions de vente, politique de confidentialité
(clients, Bunny), adresse d'expédition validée dans Brevo.
