<?php
declare(strict_types=1);
const COURS = true;
require __DIR__ . '/inc/lib.php';
demarrer();
$client = exiger_client();
$ouverts = cours_du_client((int) $client['id']);
$avancees = avancees((int) $client['id']);

page('Vos cours', function () use ($ouverts, $avancees) {
    $tous = catalogue()['cours'];
    $prets = array_filter($tous, fn($id) => in_array($id, $ouverts, true) && est_pret($id), ARRAY_FILTER_USE_KEY);
    // Les cours à acheter d'abord, puis les prochains, sans dérouler toute la bibliothèque
    $autres = array_diff_key($tous, $prets);
    $autres = array_slice(array_filter($autres, 'est_pret', ARRAY_FILTER_USE_KEY) + $autres, 0, 9, true); ?>
<div class="wrap">
  <div class="hello"><h1 class="title-xl">Vos <em>cours</em></h1>
    <form action="/cours/deconnexion.php" method="post"><a class="out" href="/cours/contact.php">Une question ?</a> <button class="out">Se déconnecter</button></form></div>
  <?php
  $pct = array_map(fn($id) => pourcent($avancees[$id] ?? null), array_combine(array_keys($prets), array_keys($prets)));
  $finis = count(array_filter($pct, fn($p) => $p === 100));
  if ($prets): $total = intdiv(array_sum($pct), count($pct)); ?>
  <div class="total-vu"><p><b><?= $total ?> %</b> <span>de vos cours <?= count($prets) > 1 ? 'regardés' : 'regardé' ?></span></p><?php barre($total, 'Avancée sur tous vos cours') ?>
    <p class="cap"><?= $finis ?> cours <?= $finis > 1 ? 'terminés' : 'terminé' ?> sur <?= count($prets) ?><?php if ($d = array_sum(array_map('duree', array_keys($prets)))): ?> · <?= e(duree_affichee($d)) ?> de vidéo<?php endif ?></p></div>
  <?php else: ?>
  <div class="vide"><p class="lede">Vous n'avez pas encore de cours dans votre espace.</p><a class="pill pill--ink" href="/cours/">Voir les cours</a></div>
  <?php endif ?>
  <?php
  // En grand : le cours commencé le plus récemment, sinon le premier pas encore vu. Les autres en vignettes, par série.
  $enCours = array_filter($prets, fn($id) => $pct[$id] < 100 && !empty($avancees[$id]['vu']), ARRAY_FILTER_USE_KEY);
  uksort($enCours, fn($a, $b) => $avancees[$b]['vu'] <=> $avancees[$a]['vu']);
  $une = array_slice($enCours + array_filter($prets, fn($id) => $pct[$id] < 100, ARRAY_FILTER_USE_KEY) + $prets, 0, 1, true);
  $series = [];
  foreach (array_diff_key($prets, $une) as $id => $c) { $series[$c['serie']][$id] = $c; }
  foreach ($une as $id => $c): $lien = '/cours/lecture.php?cours=' . e($id); $n = (int) $c['numero']; ?>
  <div class="feat">
    <div class="screen"><?php if (!empty($c['image'])): ?><img src="<?= e($c['image']) ?>" alt=""><?php else: ?><div class="art" data-style="cercles" data-n="<?= ($n + 1) % 3 + 1 ?>" data-seed="cours<?= $n ?>" aria-hidden="true"></div><?php endif ?><a class="play<?= empty($c['image']) ? ' play--centre' : '' ?>" href="<?= $lien ?>" aria-label="Regarder : <?= e($c['titre']) ?>"><?= ICONE_LECTURE ?></a></div>
    <div><p class="eyebrow">Cours <?= $n ?><?= duree($id) ? ' · ' . e(duree_affichee(duree($id))) : '' ?></p><h2 class="h2"><?= e($c['titre']) ?></h2><p class="lede"><?= e($c['resume'] ?? '') ?></p>
      <?php if ($pct[$id]): barre($pct[$id], 'Part du cours regardée') ?><p class="cap"><?= $pct[$id] === 100 ? 'Terminé' : $pct[$id] . ' % vu' ?></p><?php endif ?>
      <a class="pill pill--ink" href="<?= $lien ?>"><?= $pct[$id] === 100 ? 'Revoir' : ($enCours ? 'Reprendre' : 'Regarder') ?></a></div>
  </div>
  <?php endforeach; foreach ($series as $serie => $cours): ?>
  <?php $deLaSerie = array_filter($prets, fn($c) => $c['serie'] === $serie); $finisSerie = count(array_filter(array_intersect_key($pct, $deLaSerie), fn($p) => $p === 100)); ?>
  <section class="mes"><h2><?= e($serie) ?> <small><?= $finisSerie ?> sur <?= count($deLaSerie) ?></small></h2><ul class="grid">
  <?php foreach ($cours as $id => $c): $n = (int) $c['numero']; ?>
    <li class="carte"><a href="/cours/lecture.php?cours=<?= e($id) ?>"><?php if (!empty($c['image'])): ?><span class="art"><img src="<?= e($c['image']) ?>" alt="" loading="lazy"></span>
      <?php else: ?><span class="art" data-style="cercles" data-n="<?= ($n + 1) % 3 + 1 ?>" data-seed="cours<?= $n ?>" aria-hidden="true"></span><?php endif ?><?= ICONE_LECTURE ?>
      <h3><?= e($c['titre']) ?></h3><small>Cours <?= $n ?><?= duree($id) ? ' · ' . e(duree_affichee(duree($id))) : '' ?><?= $pct[$id] ? ' · ' . ($pct[$id] === 100 ? 'Terminé' : $pct[$id] . ' % vu') : '' ?></small><?php if ($pct[$id]) { barre($pct[$id], 'Part du cours regardée'); } ?></a></li>
  <?php endforeach ?></ul></section>
  <?php endforeach ?>
  <?php bloc_contact() ?>
  <section class="end"><?php if ($autres): ?><h2 class="h2"><?= $prets ? 'Les autres cours' : 'Les cours' ?></h2><ul class="grid">
  <?php foreach ($autres as $id => $c): $n = (int) $c['numero']; $enVente = !in_array($id, $ouverts, true) && prix($id) > 0; ?>
    <li class="soon"><?php if (!empty($c['image'])): ?><div class="art"><img src="<?= e($c['image']) ?>" alt="" loading="lazy"></div>
      <?php else: ?><div class="art" data-style="cercles" data-n="<?= ($n + 1) % 3 + 1 ?>" data-seed="cours<?= $n ?>" aria-hidden="true"></div><?php endif ?>
      <h3><?php if ($enVente): ?><a href="<?= empty($c['idees']) ? '/cours/' : '/cours/?cours=' . e($id) ?>"><?= e($c['titre']) ?></a><?php else: ?><?= e($c['titre']) ?><?php endif ?></h3>
      <span>Cours <?= $n ?> · <?= $enVente ? 'Découvrir' : e(a_venir($id)) ?></span></li>
  <?php endforeach ?></ul><p class="buy"><a class="pill pill--ink" href="/cours/">Tous les cours</a></p><?php endif ?></section>
</div>
<?php });
