# Trame des carrousels

Un carrousel = un article publié du blog, condensé en 8 à 15 diapositives.
Il est décliné pour quatre plateformes à partir d'un seul fichier texte.

## 1. Formats par plateforme

| Plateforme | Format produit | Diapositives | Le lien vers l'article |
|---|---|---|---|
| Instagram | 1080 × 1350 (4:5) | toutes (20 max) | « lien en bio » |
| Facebook | 1080 × 1350 (4:5), mêmes images qu'Instagram | toutes | dans la légende |
| YouTube (onglet Posts) | 1080 × 1080 (carré) | **5 max** : celles listées dans `youtube:` | dans la légende |
| Fiche Google (Google Business Profile) | 1200 × 900 (4:3) | **1 seule** : la couverture | bouton « En savoir plus » |

La fiche Google n'accepte qu'une image par publication : on y publie la couverture
avec un court texte et le bouton « En savoir plus » vers l'article.

## 2. Déroulé type (diapositive par diapositive)

| # | Rôle | Type | Contenu | Limite |
|---|---|---|---|---|
| 1 | **Arrêter le défilement** | `couverture` | Une promesse ou une question, pas le titre SEO de l'article. Un mot clé en *italique*. | 9 mots |
| 2 | **Se reconnaître** | `idee` | Le constat : une situation concrète, vécue (« Décembre approche… »). | 35 mots |
| 3 | **Comprendre** | `idee` | Le repère : l'auteur ou le concept qui éclaire le sujet (Maslach, Bowen, Gottman…). | 40 mots |
| 4 à N | **Le cœur** | `profil` ou `idee` | Une idée par diapositive. Pour les articles « chaque profil » : numéro, citation, signal, ce qui aide. | 40 mots |
| N+1 | **Passer à l'action** | `liste` | Les questions à se poser, ou les 3 choses à retenir. | 3 à 4 points |
| N+2 | **Prolonger** | `fin` | Lire l'article complet, enregistrer le carrousel, l'envoyer à quelqu'un. | 15 mots |

Règles d'écriture :

- **Une idée par diapositive**, 40 mots au maximum. Si ça déborde, on coupe ou on scinde.
- **Vouvoiement**, ton de l'article, phrases courtes.
- Les citations entre « guillemets » sont des paroles que le lecteur pourrait dire (« Je reprends le travail des autres… »).
- On n'attribue **jamais** un profil à quelqu'un : « si vous vous reconnaissez », pas « vous êtes un 2 ».
- Sujet de santé (épuisement, anxiété…) : garder la phrase « l'Ennéagramme ne remplace pas un avis médical ».
- Profils : dans l'ordre de l'article (souvent par centres : 8-9-1, 2-3-4, 5-6-7).

## 3. Le fichier à remplir

Un fichier par carrousel dans `contenu/carrousels/`, nommé `AAAA-MM-JJ-slug.txt`
(date de l'article). `python3 outils/carrousel.py trame <slug>` le pré-remplit à partir
de l'article publié : il ne reste qu'à raccourcir et à reformuler.

```
article: epuisement-professionnel-profils-enneagramme
youtube: 1, 2, 4, 8, 14

=== couverture
surtitre: Collectif
titre: On ne s'épuise pas *tous* de la même façon
texte: Les signaux propres à chaque profil

=== idee
surtitre: Le constat
titre: Tenir « jusqu'aux fêtes »
texte: Bilans, budgets, dossiers à fermer…

=== profil
numero: 1
titre: À force de bien faire
citation: Je reprends le travail des autres. Je pars le dernier.
signal: Une irritabilité croissante.
aide: Distinguer « suffisamment bien » de « parfait ».

=== liste
titre: Trois questions *avant les fêtes*
- Qu'est-ce que je surinvestis en ce moment ?
- Quels sont mes signaux d'alerte ?

=== fin
titre: Lire l'article *complet*
texte: Sur enneagramme.co, rubrique Blog.

=== legende-instagram
(texte libre, plusieurs lignes)
```

- Les blocs commencent par `=== type`. Une ligne `clé: valeur` par champ ; une ligne
  sans clé prolonge le champ précédent ; `- ` ajoute un point à une liste.
- `*mot*` passe le mot en italique serif (l'accent du site).
- `youtube:` : les numéros des diapositives retenues pour YouTube (5 au maximum).
  Sans cette ligne : la couverture, les trois suivantes et la dernière.
- Champs facultatifs partout sauf `titre` (et `numero` pour un profil).

Types de diapositives :

| Type | Champs |
|---|---|
| `couverture` | `surtitre`, `titre`, `texte` (fond noir, illustration de l'article) |
| `idee` | `surtitre`, `titre`, `texte`, `citation` |
| `profil` | `numero`, `titre`, `citation`, `signal`, `aide` (libellés modifiables : `libelle-signal`, `libelle-aide`) |
| `liste` | `surtitre`, `titre`, des lignes `- ` |
| `fin` | `titre`, `texte` (fond noir) |

## 4. Les légendes

Quatre blocs dans le même fichier : `=== legende-instagram`, `=== legende-facebook`,
`=== legende-youtube`, `=== legende-google`. `{lien}` est remplacé par l'adresse de l'article.

| Plateforme | Structure | Longueur |
|---|---|---|
| Instagram | Accroche (1 ligne) · 2-3 lignes de valeur · question à la communauté · « Article complet : lien en bio » · « Enregistrez pour y revenir » · 5 à 8 mots-clics | 2 200 caractères max, l'essentiel avant 125 |
| Facebook | Accroche · 2-3 lignes · question · lien direct `{lien}` | court, le lien en fin |
| YouTube | Accroche · 1-2 lignes · lien `{lien}` · invitation à commenter | 5 images max |
| Fiche Google | 2-3 phrases, pas de mots-clics, pas de numéro de téléphone (refusé par Google) ; bouton « En savoir plus » vers `{lien}` | 1 500 caractères max, 300 conseillés |

Mots-clics de base : `#ennéagramme #enneagram #connaissancedesoi #développementpersonnel #montréal`,
plus 2 ou 3 propres au sujet (`#couple`, `#travail`, `#épuisementprofessionnel`…).

## 5. Produire les images

```bash
python3 outils/carrousel.py trame epuisement-professionnel-profils-enneagramme   # pré-remplit la trame
python3 outils/carrousel.py images epuisement-professionnel-profils-enneagramme  # génère les images
python3 outils/carrousel.py liste                                                # articles publiés et carrousels existants
```

Les images vont dans `carrousels/<slug>/` (non versionné, jamais mis en ligne) :
`instagram-facebook/01.png …`, `youtube/01.png …`, `google/couverture.png`, et `legendes.txt`.
