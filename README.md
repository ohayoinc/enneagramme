# enneagramme.co

Site statique de Benjamin Ali Aboudou — ateliers et accompagnement Ennéagramme (Montréal, Québec et en ligne).

- Production : https://enneagramme.co (hébergé chez Hostinger)
- Pages HTML à la racine, feuille de style compilée dans `dist/styles.css`
- `sitemap.xml`, `robots.txt`, `llms.txt`, `404.html` servis à la racine
- Mesure d'audience (GA4 + bandeau de consentement) et suivi SEO : voir [`seo/README.md`](seo/README.md)

## Provenance

Ce dépôt a été initialisé le 7 novembre 2026 à partir de la version publiée en ligne
(copie des pages et ressources publiques). Les fichiers non publics éventuels de la
version locale (sources Tailwind, `tailwind.config.js`, `.htaccess`, etc.) ne sont pas inclus.

## Aperçu en local

```bash
python3 -m http.server 8000
```

Puis ouvrir http://localhost:8000.

## Design « Intemporel » (novembre 2026)

Fond blanc, encre noire, images toujours en noir et blanc, typographie éditoriale, beaucoup d'espace, mouvements lents.

- `dist/styles.css` : Tailwind compilé, palette inversée (clair). Les classes à couleur arbitraire ont été renommées
  pour rester exactes (`bg-[#ffffff]`, `text-[#767676]`, `border-[#e4e4e4]`, …). Les jetons nommés gardent leur nom :
  `text-primary` / `text-white` = encre `#111`, `bg-background` = blanc, `text-outline` = gris `#767676`.
- `dist/theme.css` : le système de design (polices Bodoni Moda + Jost, espacements, en-tête, boutons, filtre noir et blanc
  sur toutes les images, styles d'animation). Chargé après `styles.css` sur chaque page.
- `dist/motion.js` : apparitions au défilement, titres mot à mot, images en rideau, en-tête qui s'efface,
  transitions de page, curseur d'encre. Respecte `prefers-reduced-motion`.
- `landing-a` à `landing-d` sont des pistes de design autonomes et n'utilisent pas ce thème.

Pour une nouvelle page : inclure `/dist/styles.css`, `/dist/theme.css`, `/dist/motion.js` (defer) et la police Google
Fonts `Bodoni Moda` + `Jost` comme sur `index.html`.

## Infolettre (Brevo)

Formulaire d'inscription (section `#infolettre`) sur les pages principales et les articles,
envoyé en AJAX par `newsletter.js` à `api/newsletter.php`, qui appelle l'API Brevo côté serveur.

La clé API n'est **jamais** versionnée ni exposée au navigateur. Sur Hostinger, le fichier
`public_html/api/newsletter-config.php` (modèle : `api/newsletter-config.example.php`, ignoré par git,
bloqué par `api/.htaccess`) contient `api_key`, `list_id` et, optionnellement, `doi_template_id`.
Après une double confirmation, Brevo redirige vers `infolettre-confirmee.html`.

## Calendrier des ateliers

- Données : `donnees/calendrier.json` (une entrée par date : titre, page de l'atelier, date, horaires, lieu,
  tarif, places, lien de réservation, description).
- Génération : `python3 outils/calendrier.py` produit `calendrier.html`, une page `evenement-<slug>.html`
  par date (avec données structurées schema.org `Event`), un fichier `agenda/<slug>.ics` (« Ajouter à mon
  agenda ») et met à jour `sitemap.xml`. Le gabarit (menu, pied de page, infolettre) est repris de
  `atelier-introduction.html`.
- Les dates passées passent automatiquement dans « Dates passées », même sans régénérer.
- `"exemple": true` marque une date fictive : sa page n'est pas indexée et n'entre pas dans le sitemap.
- Sans lien d’inscription, le bouton « S’inscrire » mène à l’événement Facebook (champ `facebook`), ou à l’onglet Événements de la Page en attendant. Le champ `visio` (lien Google Meet) ajoute « Rejoindre la visio » et sert de lieu au fichier .ics.

## Vidéos YouTube

La chaîne https://www.youtube.com/@Enneagrammeco est reliée au site par `outils/videos.py`, à partir de `donnees/videos.json`.

- Chaque vidéo associée à une page (`page`) y est intégrée en haut de l'article, avec les autres vidéos du même sujet.
  L'ordre du fichier fixe la vidéo principale de chaque page.
- `videos.html` liste toutes les vidéos par thème, chacune reliée à son article ; pied de page : liens « Vidéos » et « YouTube ».
- Lecteur sans YouTube avant le clic (miniatures dans `images/videos/`, lecteur youtube-nocookie.com) : rien n'est
  envoyé à Google sans action du visiteur. `assets/video.js`, `assets/video.css`.
- Données structurées `VideoObject` : seulement pour les vidéos dont la `date` de publication est renseignée.

Ajouter une vidéo : l'ajouter dans `donnees/videos.json`, déposer `ID-640.webp` et `ID-1280.webp` (16:9) dans
`images/videos/`, puis `python3 outils/videos.py`. Le script est idempotent (on peut le relancer sans risque).

## Blog : publication programmée

Les articles sont rédigés dans `contenu/articles/` et publiés automatiquement à leur date
(un par lundi) par `outils/publier.py`, que la tâche GitHub « Publication programmée des articles »
lance chaque matin. Voir `contenu/articles/LISEZMOI.md`.

## Carrousels (Instagram, Facebook, YouTube, fiche Google)

Chaque article publié peut devenir un carrousel. La trame (déroulé, règles d'écriture, formats et légendes
par plateforme) est dans [`contenu/carrousels/TRAME.md`](contenu/carrousels/TRAME.md), avec un exemple complet
(`2026-11-30-epuisement-professionnel-profils-enneagramme.txt`).

```bash
python3 outils/carrousel.py liste            # articles publiés et carrousels existants
python3 outils/carrousel.py trame <slug>     # pré-remplit la trame à partir de l'article publié
python3 outils/carrousel.py images <slug>    # PNG + légendes dans carrousels/<slug>/ (non versionné)
```

Les images sont produites par Chromium via Playwright pour Node (`npm install playwright` puis
`npx playwright install chromium` sur un nouveau poste).
