# Cours en ligne

Vente et lecture des cours vidéo sur le site. PHP et SQLite, sans dépendance. Tant que `cours-config.php`
n'existe pas sur le serveur, toutes ces pages répondent « introuvable » : fusionner ce dossier ne change rien en ligne.

| Page | Rôle |
|---|---|
| `index.php?cours=…` | page de vente d'un cours |
| `acheter.php` | ouvre la page de paiement Stripe |
| `merci.php` | retour de Stripe, connecte l'acheteur |
| `webhook.php` | Stripe confirme un achat ou un remboursement |
| `connexion.php` | connexion par code envoyé par courriel (Brevo) |
| `espace.php`, `lecture.php` | cours du client, lecteur Bunny |

- Textes et liste des cours : `donnees/cours.json`. Un produit dont `cours` vaut `"tous"` inclut les cours ajoutés plus tard.
- Prix, clés et identifiants des vidéos : `cours-config.php`, à côté de `newsletter-config.php`, au-dessus de `public_html`.
  Modèle : `inc/cours-config.example.php`. Jamais dans le dépôt, qui est public.
- Clients et achats : `cours-donnees/cours.sqlite`, hors de `public_html`. À inclure dans les sauvegardes.
- Tests : `python3 outils/tester-cours.py` (faux Stripe et Brevo, sans réseau).

## Mise en service
1. **Bunny** : créer une bibliothèque Stream, y déposer la vidéo. Dans Security : activer MediaCage (Basic, gratuit),
   l'authentification par jeton de la vue intégrée et le blocage de l'accès direct aux fichiers, puis ajouter le domaine du
   site aux domaines autorisés, sans `https://` (et la version `www.` si elle existe).
2. **Stripe, en mode test** : copier la clé secrète. Créer un webhook vers `https://DOMAINE/cours/webhook.php` avec
   `checkout.session.completed`, `checkout.session.async_payment_succeeded` et `charge.refunded`, puis copier son secret.
3. **Hostinger** : créer `cours-config.php` d'après le modèle, avec un long mot secret dans `apercu`.
4. Ouvrir `https://DOMAINE/cours/?apercu=MOT` et acheter avec la carte de test 4242 4242 4242 4242.
5. **Ouverture** : clés Stripe réelles (et un webhook réel), `stripe_taxes` selon le comptable, `apercu` vidé. Supprimer
   avant la base des essais, pour repartir sans achats de test.

À vérifier avant l'ouverture : texte de la case de rétractation, conditions de vente, politique de confidentialité
(clients, Bunny), adresse d'expédition validée dans Brevo.
