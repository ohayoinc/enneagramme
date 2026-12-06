# Carrousel hebdomadaire : procédure automatique

Chaque lundi, après la publication automatique de l'article du jour (tâche GitHub
« Publication programmée des articles », vers 5 h 15 heure de Montréal), une tâche
programmée Claude prépare le carrousel de cet article et le programme **en brouillon**
dans Metricool. Benjamin relit et valide ; rien ne part sans lui.

## Étapes

1. **Trouver l'article.** `python3 outils/carrousel.py liste` sur la branche `main` à jour.
   L'article à traiter : le plus récent publié (date ≤ aujourd'hui) qui n'a pas encore de
   trame dans `contenu/carrousels/`. S'il n'y en a pas : s'arrêter et le dire.
2. **Rédiger la trame.** `python3 outils/carrousel.py trame <slug>`, puis réécrire le fichier
   en suivant `TRAME.md` et l'exemple `2026-11-23-jalousie-couple-enneagramme.txt` :
   couverture de 9 mots au plus avec un mot en `*italique*`, une idée par diapositive,
   40 mots au plus, 20 diapositives au plus, vouvoiement, fidèle à l'article (ne rien
   inventer : signaler toute formulation qui n'est pas dans l'article), jamais de profil
   attribué à quelqu'un, mention « ne remplace pas un avis médical » si sujet de santé.
   Quatre légendes (Instagram, Facebook, YouTube, Google).
3. **Générer les images.** `python3 outils/carrousel.py images <slug>`, puis vérifier
   visuellement chaque diapositive (texte lisible, rien ne déborde).
4. **Convertir en JPEG** (Instagram n'accepte que le JPEG) : qualité 92, dans
   `carrousels/<slug>/jpg/` (`01.jpg` … et `google-couverture.jpg`).
5. **Google Drive.** Dans le dossier « Carrousels Ennéagramme » (id
   `16GDzwmfHlsyovDLbHVQc8Z3vthQgDGvs`), créer un sous-dossier `AAAA-MM-JJ Titre court`,
   y déposer les JPEG, puis partager **ce sous-dossier seulement** en « Tous les
   utilisateurs disposant du lien », en lecture (Metricool l'exige).
6. **Horaire.** Outil Metricool `getBestTimeToPostByNetwork` (marque Enneagramme,
   `blogId` 8622968, fuseau `America/Toronto`) pour Instagram et Facebook, du mardi au
   dimanche de la semaine. Prendre le créneau au score le plus élevé (Instagram s'il a des
   données, sinon Facebook), au moins 24 h après la préparation pour laisser le temps de
   valider. Le même créneau pour les trois publications.
7. **Metricool, en brouillon** (`draft: true`, `autoPublish: true`), marque **Enneagramme
   uniquement** (jamais les autres marques du compte) :
   - Instagram : toutes les images dans l'ordre, légende Instagram, `instagramData.type` POST ;
   - Facebook : les mêmes images (réutiliser les adresses `static.metricool.com` renvoyées
     par la publication Instagram), légende Facebook avec le lien de l'article ;
   - fiche Google (`gmb`, type `publication`) : `google-couverture.jpg`, légende Google +
     « Lire l'article : <lien> ».
   YouTube : rien (Metricool n'y publie que des vidéos).
8. **Enregistrer la trame** sur une branche `claude/carrousel-<slug>`, la pousser et ouvrir
   une demande de fusion vers `main`.
9. **Compte rendu** : article traité, créneau choisi et pourquoi, liens `plannerUrl` des trois
   brouillons, formulations à vérifier, lien de la demande de fusion.

## Limites connues

- Offre gratuite Metricool : 20 publications programmées par mois (3 par carrousel).
- Instagram : 19 images acceptées par Metricool en programmation ; si une publication à
  19 images échoue, passer à une version de 10 diapositives.
