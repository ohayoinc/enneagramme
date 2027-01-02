<?php
declare(strict_types=1);
const COURS = true;
require __DIR__ . '/inc/lib.php';
require __DIR__ . '/inc/fiche.php';
demarrer();

// /cours/ montre tous les cours ; /cours/?cours=… la page de vente d'un cours.
if (isset($_GET['cours'])) {
    $c = is_string($_GET['cours']) ? (catalogue()['cours'][$_GET['cours']] ?? null) : null;
    if (!$c || empty($c['idees'])) { introuvable(); }
    fiche($_GET['cours'], $c);
    exit;
}

$client = client_connecte();
$ouverts = $client ? cours_du_client((int) $client['id'], true) : [];
$panier = panier();
$univers = [];
foreach (catalogue()['cours'] as $id => $c) { $univers[$c['univers']][$c['serie']][$id] = $c; }

/** Bouton selon l'état : ajouter, déjà au panier, déjà acheté, pas encore en vente. */
$bouton = function (string $id, string $titre) use ($panier, $ouverts) {
    $acquis = ($ouverts && !array_diff(cours_du_produit($id), $ouverts)) && ((produit($id)['cours'] ?? null) !== 'tous' || in_array('*', $ouverts, true));
    if ($acquis) { ?><a class="lien" href="/cours/espace.php">Dans vos cours</a><?php return; }
    if (prix($id) === 0) { ?><span class="muet"><?= e(a_venir($id)) ?></span><?php return; }
    if (in_array($id, $panier, true)) { ?><a class="lien" href="/cours/panier.php">Dans votre panier</a><?php return; } ?>
    <form action="/cours/panier.php" method="post"><input type="hidden" name="action" value="ajouter"><input type="hidden" name="produit" value="<?= e($id) ?>">
      <button class="petit" aria-label="Ajouter au panier : <?= e($titre) ?>">Ajouter au panier</button></form><?php
};

/** Carte d'un bundle. */
$lot = function (string $id, string $classe = '') use ($bouton) {
    $p = produit($id); $cours = cours_du_produit($id); $tous = ($p['cours'] ?? null) === 'tous';
    $prets = count(array_filter($cours, 'est_pret')); ?>
    <div class="lot <?= $classe ?>"><h3><?= e($p['titre']) ?></h3><p><?= e($p['resume']) ?></p>
      <p class="compte"><?= $tous ? e(($prets ? $prets . ($prets > 1 ? ' vidéos disponibles' : ' vidéo disponible') . " aujourd'hui · " : '') . duree_totale($cours) . ' à terme') : count($cours) . ' vidéos · ' . e(duree_totale($cours)) . ' · ' . e(prix_affiche(count($cours) * catalogue()['prix_cours'])) . " à l'unité" ?></p>
      <div class="bas"><b><?= e(prix_affiche(tarif($id))) ?></b><?php $bouton($id, $p['titre']) ?></div></div><?php
};

/** Carte d'une famille de bundles, avec un menu pour choisir le profil ou le duo. */
$famille = function (string $titre, string $resume, string $compte, string $prix, string $question, array $choix) {
    $prets = array_filter($choix, fn($id) => prix($id) > 0, ARRAY_FILTER_USE_KEY); ?>
    <div class="lot"><h3><?= e($titre) ?></h3><p><?= e($resume) ?></p><p class="compte"><?= e($compte) ?></p>
      <?php if ($prets): ?><form class="choix" action="/cours/panier.php" method="post"><input type="hidden" name="action" value="ajouter">
        <select name="produit" aria-label="<?= e($question) ?>" required><option value=""><?= e($question) ?></option>
        <?php foreach ($choix as $id => $nom): ?><option value="<?= e($id) ?>"<?= isset($prets[$id]) ? '' : ' disabled' ?>><?= e($nom) ?><?= isset($prets[$id]) ? '' : ' (à venir)' ?></option><?php endforeach ?></select>
        <div class="bas"><b><?= e($prix) ?></b><button class="petit">Ajouter au panier</button></div></form>
      <?php else: ?><div class="bas"><b><?= e($prix) ?></b><span class="muet"><?= e(a_venir((string) array_key_first($choix))) ?></span></div><?php endif ?></div><?php
};
$profils = $duos = [];
for ($a = 1; $a <= 9; $a++) {
    $profils["profil-$a"] = "Profil $a";
    for ($b = $a; $b <= 9; $b++) { $duos["duo-$a-$b"] = "Profil $a et profil $b"; }
}

page('Les cours en ligne', function () use ($univers, $bouton, $lot, $famille, $profils, $duos) {
    $f = catalogue()['familles']; $unite = catalogue()['prix_cours'];
    $compte = fn(string $id) => count($c = cours_du_produit($id)) . ' vidéos · ' . duree_totale($c) . ' · ' . prix_affiche(count($c) * $unite) . " à l'unité"; ?>
<div class="wrap">
  <div class="tete"><h1 class="title-xl">Les cours <em>en ligne</em></h1>
    <p class="lede">Des vidéos complètes, à regarder ici à votre rythme. Chaque cours est à <?= e(prix_affiche($unite)) ?>, et plusieurs cours réunis coûtent moins cher.</p>
    <?php $tous = array_keys(catalogue()['cours']); $enLigne = array_sum(array_map('duree', $tous)); ?>
    <dl class="durees"><div><dt>La formation complète, à terme</dt><dd><?= e(ucfirst(duree_totale($tous))) ?></dd></div><div><dt>Nombre de cours prévus</dt><dd><?= count($tous) ?></dd></div>
      <?php if ($enLigne): ?><div><dt>Déjà en ligne</dt><dd><?= e(duree_affichee($enLigne)) ?></dd></div><?php endif ?></dl></div>
  <section class="lots"><h2 class="sr-only">Plusieurs cours réunis</h2><?php
    $lot('pack', 'lot--noir'); $lot('essentiel'); $lot('trouver-son-profil');
    $famille('Tout sur un profil', $f['profil']['resume'], $compte('profil-1'), prix_affiche(tarif('profil-1')), 'Choisir un profil', $profils);
    $famille('Notre duo', $f['duo']['resume'], $compte('duo-1-2'), prix_affiche(tarif('duo-1-2')), 'Choisir votre duo', $duos); ?>
  </section>
  <section class="serie"><h2 class="h2">Un univers <em>complet</em></h2><div class="lots lots--quatre"><?php
    foreach (['univers-theorie', 'univers-soi', 'univers-couple', 'univers-travail'] as $id) { $lot($id); } ?></div></section>
  <section class="serie"><h2 class="h2">Tous les cours, <em>un par un</em></h2>
  <?php foreach ($univers as $nom => $series): ?>
  <h3 class="univers"><?= e($nom) ?></h3>
  <?php foreach ($series as $serie => $cours): $prets = count(array_filter(array_keys($cours), 'est_pret')); ?>
  <details class="pli"<?= $prets ? ' open' : '' ?>><summary><span><?= e($serie) ?></span><small><?= count($cours) ?> cours<?= $prets ? '' : ' · ' . e(mb_strtolower(a_venir((string) array_key_last($cours)))) ?></small></summary>
  <?php if (!$prets): ?><ul class="titres"><?php foreach ($cours as $c): ?><li><?= e($c['titre']) ?></li><?php endforeach ?></ul>
  <?php else: ?><ul class="grid">
  <?php foreach ($cours as $id => $c): $n = (int) $c['numero']; ?>
    <li class="carte"><?php if (!empty($c['image'])): ?><div class="art"><img src="<?= e($c['image']) ?>" alt="" loading="lazy" width="1280" height="720"></div>
      <?php else: ?><div class="art" data-style="cercles" data-n="<?= ($n + 1) % 3 + 1 ?>" data-seed="cours<?= $n ?>" aria-hidden="true"></div><?php endif ?>
      <h4><?php if (!empty($c['idees'])): ?><a href="/cours/?cours=<?= e($id) ?>"><?= e($c['titre']) ?></a><?php else: ?><?= e($c['titre']) ?><?php endif ?></h4><?php if ($d = duree($id)): ?><p class="duree"><?= e(duree_affichee($d)) ?></p><?php endif ?>
      <div class="bas"><?php if (prix($id)): ?><b><?= e(prix_affiche(prix($id))) ?></b><?php endif; $bouton($id, $c['titre']) ?></div></li>
  <?php endforeach ?></ul><?php endif ?></details>
  <?php endforeach; endforeach ?></section>
  <p class="cap fin">Prix en dollars canadiens, taxes en sus.</p>
</div>
<?php }, true, "Des cours d'Ennéagramme en vidéo, en français, avec Benjamin Ali Aboudou, formateur certifié : les bases, les neuf profils, le couple et le travail, à votre rythme.",
    "Cours d'Ennéagramme en ligne, en vidéo");
