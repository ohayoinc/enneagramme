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

/** Dernier cours sorti, mis en avant en haut de page : « sortie » (2027-01-01) dans cours.json, puis le numéro. */
$dernier = null;
foreach (catalogue()['cours'] as $id => $c) {
    if (!est_pret($id) || empty($c['image']) || empty($c['idees'])) { continue; }
    $rang = [$c['sortie'] ?? '', (int) $c['numero']];
    if ($dernier === null || $rang > $dernier[0]) { $dernier = [$rang, $id]; }
}
$dernier = $dernier[1] ?? null;

/** Carte d'un bundle. */
$lot = function (string $id, string $classe = '') use ($bouton) {
    $p = produit($id); $cours = cours_du_produit($id); $tous = ($p['cours'] ?? null) === 'tous';
    $prets = count(array_filter($cours, 'est_pret')); ?>
    <div class="lot <?= $classe ?>"><h3><?= e($p['titre']) ?></h3><p><?= e($p['resume']) ?></p>
      <p class="compte"><?= $tous ? e(($prets ? $prets . ($prets > 1 ? ' vidéos disponibles' : ' vidéo disponible') . " aujourd'hui" : '')) : count($cours) . ' vidéos · ' . e(duree_totale($cours)) ?></p>
      <div class="bas"><?= prix_html($id) ?><?php $bouton($id, $p['titre']) ?></div></div><?php
};

/** Carte d'une famille de bundles, avec un menu pour choisir le profil ou le duo. */
$famille = function (string $titre, string $resume, string $compte, string $exemple, string $question, array $choix) {
    $prets = array_filter($choix, fn($id) => prix($id) > 0, ARRAY_FILTER_USE_KEY); ?>
    <div class="lot"><h3><?= e($titre) ?></h3><p><?= e($resume) ?></p><p class="compte"><?= e($compte) ?></p>
      <?php if ($prets): ?><form class="choix" action="/cours/panier.php" method="post"><input type="hidden" name="action" value="ajouter">
        <select name="produit" aria-label="<?= e($question) ?>" required><option value=""><?= e($question) ?></option>
        <?php foreach ($choix as $id => $nom): ?><option value="<?= e($id) ?>"<?= isset($prets[$id]) ? '' : ' disabled' ?>><?= e($nom) ?><?= isset($prets[$id]) ? '' : ' (à venir)' ?></option><?php endforeach ?></select>
        <div class="bas"><?= prix_html($exemple) ?><button class="petit">Ajouter au panier</button></div></form>
      <?php else: ?><div class="bas"><?= prix_html($exemple) ?><span class="muet"><?= e(a_venir((string) array_key_first($choix))) ?></span></div><?php endif ?></div><?php
};
$profils = $duos = [];
for ($a = 1; $a <= 9; $a++) {
    $profils["profil-$a"] = "Profil $a";
    for ($b = $a; $b <= 9; $b++) { $duos["duo-$a-$b"] = "Profil $a et profil $b"; }
}

page('Les cours en ligne', function () use ($univers, $dernier, $bouton, $lot, $famille, $profils, $duos) {
    $f = catalogue()['familles']; $unite = catalogue()['prix_cours'];
    $compte = fn(string $id) => count($c = cours_du_produit($id)) . ' vidéos · ' . duree_totale($c); ?>
<div class="wrap">
  <div class="tete<?= $dernier ? ' tete--deux' : '' ?>"><div><h1 class="title-xl">Les cours <em>en ligne</em></h1>
    <p class="lede intro">L'Ennéagramme pour comprendre, pas à pas, ce qui nous anime au quotidien, simplement et sans raccourcis.</p>
    <p class="lede">Ce sont des cours d'approfondissement, chacun avec un exercice à faire chez vous. Dans votre espace personnel, vous voyez votre progression et vous reprenez là où vous en étiez.</p>
    <p class="lede">Une question ? Vous pouvez m'écrire directement.</p>
    <p class="lede">Chaque cours est à <?= e(prix_affiche($unite)) ?>.</p></div>
    <?php if ($dernier): $c = catalogue()['cours'][$dernier]; $lien = '/cours/?cours=' . rawurlencode($dernier); ?>
    <section class="dernier carte" aria-labelledby="dernier"><p class="eyebrow">Le dernier cours</p>
      <a class="art" href="<?= e($lien) ?>" tabindex="-1" aria-hidden="true"><img src="<?= e($c['image']) ?>" alt="" width="1280" height="720"></a>
      <h2 id="dernier"><a href="<?= e($lien) ?>"><?= e($c['titre']) ?></a></h2><?php if ($d = duree($dernier)): ?><p class="duree"><?= e(duree_affichee($d)) ?></p><?php endif ?>
      <div class="bas"><?= prix_html($dernier) ?><?php $bouton($dernier, $c['titre']) ?></div></section>
    <?php endif ?></div>
  <section class="lots"><h2 class="sr-only">Plusieurs cours réunis</h2><?php
    $lot('pack', 'lot--noir'); $lot('essentiel'); $lot('trouver-son-profil');
    $famille('Tout sur un profil', $f['profil']['resume'], $compte('profil-1'), 'profil-1', 'Choisir un profil', $profils);
    $famille('Notre duo', $f['duo']['resume'], $compte('duo-1-2'), 'duo-1-2', 'Choisir votre duo', $duos); ?>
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
