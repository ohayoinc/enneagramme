<?php
declare(strict_types=1);
const COURS = true;
require __DIR__ . '/inc/lib.php';
demarrer();

// Page de vente d'un cours : /cours/?cours=quest-ce-que-lenneagramme
$id = $_GET['cours'] ?? array_key_first(catalogue()['cours']);
$c = is_string($id) ? (catalogue()['cours'][$id] ?? null) : null;
if (!$c || empty($c['idees'])) { introuvable(); }
// Produits proposés : le cours seul, le pack, ou les deux, selon les prix de la configuration
$offres = array_filter([$id => prix($id), 'pack' => prix('pack')]);
$client = client_connecte();
$possede = $client && in_array($id, cours_du_client((int) $client['id']), true);
$erreur = $_GET['erreur'] ?? '';
$message = $erreur === 'conditions' ? 'Cochez la case pour continuer vers le paiement.'
    : ($erreur !== '' ? "Le paiement n'a pas pu s'ouvrir. Réessayez dans un instant, ou écrivez à benjamin@enneagramme.co." : '');

page($c['titre'], function () use ($c, $id, $offres, $possede, $message) { ?>
<section class="wrap lhero">
  <div>
    <p class="eyebrow">Cours en ligne · <?= e($c['serie'] ?? '') ?></p>
    <h1 class="title-xl"><?= titre_cours($c) ?></h1>
    <p class="lede"><?= e($c['accroche']) ?></p>
    <?php if ($possede): ?>
    <div class="buy"><a class="pill pill--ink" href="/cours/espace.php">Retrouver mes cours</a></div>
    <?php elseif (!$offres): ?>
    <p class="price buy"><b>Bientôt disponible</b></p>
    <?php else: ?>
    <form class="achat" id="acheter" action="/cours/acheter.php" method="post">
      <input type="hidden" name="cours" value="<?= e($id) ?>">
      <fieldset class="offres"><legend class="sr-only">Votre choix</legend>
      <?php foreach ($offres as $p => $prix): ?>
      <label><input type="radio" name="produit" value="<?= e((string) $p) ?>"<?= $p === array_key_first($offres) ? ' checked' : '' ?>>
        <span><b><?= $p === 'pack' ? 'Toute la bibliothèque' : 'Ce cours' ?></b><small><?= $p === 'pack' ? 'Toutes les prochaines vidéos sont incluses' : 'La vidéo complète' ?></small></span>
        <b><?= e(prix_affiche($prix)) ?></b></label>
      <?php endforeach ?></fieldset>
      <label class="accord"><input type="checkbox" name="conditions" value="1" required>
        <span>J'accepte les <a href="/cgv.html" target="_blank" rel="noopener">conditions de vente</a>. Je demande l'accès immédiat à la vidéo et je renonce à mon droit de rétractation dès que j'y ai accès.</span></label>
      <?php if ($message): ?><p class="alerte" role="alert"><?= e($message) ?></p><?php endif ?>
      <div class="buy"><button class="pill pill--ink">Acheter</button>
        <p class="price"><span>Prix en dollars canadiens, taxes en sus</span></p></div>
    </form>
    <?php endif ?>
  </div>
  <div>
    <div class="screen"><img src="<?= e($c['image']) ?>" alt="Image tirée du cours" width="1280" height="720">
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
  <p>Formateur certifié en Ennéagramme et coach A.C.C. (ICF), à Montréal.</p>
  <p>Personne ne décide de notre profil : ni un test, ni un formateur, ni un conjoint. L'Ennéagramme sert à comprendre, jamais à étiqueter.</p></div>
</section>
<section class="wrap end">
  <div class="end__cta">
    <div class="end__art" data-style="hero" data-centres="0.8,0.55,26,13;0.93,0.25,26,13" aria-hidden="true"></div>
    <div><h2>Commencer par <em>le pourquoi.</em></h2><p class="end__lede"><?= e($c['titre']) ?> Le cours complet, en vidéo.</p></div>
    <?php if ($offres && !$possede): ?><div class="end__actions"><a class="pill pill--ink" href="#acheter">Acheter</a></div><?php endif ?>
  </div>
</section>
<?php }, true, $c['accroche']);
