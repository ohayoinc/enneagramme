<?php
defined('COURS') || exit;

/** Page de vente d'un cours : /cours/?cours=quest-ce-que-lenneagramme */
function fiche(string $id, array $c): void {
// Offres : ce cours seul, puis chaque bundle en vente qui le contient
$offres = [$id => prix($id)];
foreach ([...array_map(fn($n) => "profil-$n", count($c['profils'] ?? []) === 1 ? $c['profils'] : []), ...array_keys(catalogue()['produits'])] as $p) { if (in_array($id, cours_du_produit($p), true)) { $offres[$p] = prix($p); } }
$offres = array_filter($offres);
$client = client_connecte();
$possede = $client && in_array($id, cours_du_client((int) $client['id']), true);

// Description du cours pour Google (schema.org)
$adresse = 'https://enneagramme.co/cours/?cours=' . rawurlencode($id);
$donnees = ['@type' => 'Course', 'name' => $c['titre'], 'description' => $c['accroche'], 'url' => $adresse, 'inLanguage' => 'fr',
    'image' => 'https://enneagramme.co' . $c['image'],
    'provider' => ['@type' => 'Organization', 'name' => 'Enneagramme.co', 'url' => 'https://enneagramme.co/'],
    'hasCourseInstance' => ['@type' => 'CourseInstance', 'courseMode' => 'Online', 'instructor' => ['@type' => 'Person', 'name' => 'Benjamin Ali Aboudou', 'url' => 'https://enneagramme.co/a-propos.html']]
        + (duree($id) ? ['courseWorkload' => 'PT' . (int) round(duree($id) / 60) . 'M'] : [])]
    + (prix($id) ? ['offers' => ['@type' => 'Offer', 'category' => 'Paid', 'price' => number_format(prix($id) / 100, 2, '.', ''), 'priceCurrency' => 'CAD', 'availability' => 'https://schema.org/InStock', 'url' => $adresse]] : []);

page($c['titre'], function () use ($c, $id, $offres, $possede) { ?>
<section class="wrap lhero">
  <div>
    <p class="eyebrow">Cours en ligne · <?= e($c['serie'] ?? '') ?><?= duree($id) ? ' · ' . e(duree_affichee(duree($id))) : '' ?></p>
    <h1 class="title-xl"><?= titre_cours($c) ?></h1>
    <p class="lede"><?= e($c['accroche']) ?></p>
    <?php if ($possede): ?>
    <div class="buy"><a class="pill pill--ink" href="/cours/espace.php">Retrouver vos cours</a></div>
    <?php elseif (!$offres): ?>
    <p class="price buy"><b><?= e(a_venir($id)) ?></b></p>
    <?php else: ?>
    <form class="achat" id="acheter" action="/cours/panier.php" method="post">
      <input type="hidden" name="action" value="ajouter">
      <fieldset class="offres"><legend class="sr-only">Votre choix</legend>
      <?php foreach ($offres as $p => $prix): ?>
      <label><input type="radio" name="produit" value="<?= e((string) $p) ?>"<?= $p === array_key_first($offres) ? ' checked' : '' ?>>
        <span><b><?= $p === $id ? 'Ce cours' : e(produit($p)['titre']) ?></b><small><?= $p === $id ? 'La vidéo complète' . (duree($id) ? ', ' . e(duree_affichee(duree($id))) : '') : e(note_bibliotheque((string) $p) ?: produit($p)['resume']) ?></small></span>
        <?= prix_html((string) $p) ?></label>
      <?php endforeach ?></fieldset>
      <div class="buy"><button class="pill pill--ink">Ajouter au panier</button>
        <p class="price"><span>Prix en dollars canadiens, taxes en sus</span></p></div>
    </form>
    <?php endif ?>
  </div>
  <div>
    <div class="screen"><img src="<?= e($c['image']) ?>" alt="" width="1280" height="720">
      <?php if (!empty($c['extrait_youtube'])): ?><a class="play" href="https://www.youtube.com/watch?v=<?= e(rawurlencode($c['extrait_youtube'])) ?>" target="_blank" rel="noopener" aria-label="Regarder un extrait sur YouTube"><?= ICONE_LECTURE ?></a><?php endif ?></div>
    <?php if (!empty($c['extrait_youtube'])): ?><p class="cap">Regarder un extrait du cours</p><?php endif ?>
  </div>
</section>
<section class="wrap sec two">
  <div><h2 class="h2">Dans ce cours</h2><p class="lede">Une vidéo complète, pour partir de zéro. Aucune connaissance de l'Ennéagramme n'est nécessaire.</p></div>
  <ol class="prog"><?php foreach ($c['idees'] as $i => [$t, $d]): ?><li><span class="n"><?= $i + 1 ?></span><div><h3><?= e($t) ?></h3><p><?= e($d) ?></p></div></li><?php endforeach ?></ol>
</section>
<section class="wrap sec">
  <h2 class="h2">Comment <em>ça se passe</em></h2>
  <div class="how">
    <div><b>Vous achetez le cours</b><p>Le paiement par carte est sécurisé par Stripe.</p></div>
    <div><b>Votre espace s'ouvre</b><p>Il est créé avec votre courriel. Vous n'avez pas de mot de passe à retenir.</p></div>
    <div><b>Vous regardez la vidéo</b><p>Ici, sur le site, à votre rythme, sur ordinateur, tablette ou téléphone.</p></div>
  </div>
</section>
<section class="wrap sec prof">
  <img src="/images/photos/portrait-benjamin.webp" alt="Portrait de Benjamin Ali Aboudou" width="640" height="800" loading="lazy">
  <div><h2 class="h2">Benjamin <em>Ali Aboudou</em></h2>
  <p>Formateur certifié en Ennéagramme et coach A.C.C. (ICF), à Trois-Rivières.</p>
  <p>En formation comme en accompagnement, je laisse à chacun le soin de reconnaître son propre profil. Mon rôle est de donner des repères clairs, de poser les bonnes questions et d'accompagner la réflexion.</p></div>
</section>
<section class="wrap end">
  <div class="end__cta">
    <div class="end__art" data-style="hero" data-centres="0.8,0.55,26,13;0.93,0.25,26,13" aria-hidden="true"></div>
    <div><h2>Commencer par <em>le pourquoi.</em></h2><p class="end__lede"><?= e($c['titre']) ?> Le cours complet, en vidéo.</p></div>
    <?php if ($offres && !$possede): ?><div class="end__actions"><a class="pill pill--ink" href="#acheter">Acheter</a></div><?php endif ?>
  </div>
</section>
<?php }, true, $c['accroche'], $c['titre'] . ' Cours en vidéo', $donnees);
}
