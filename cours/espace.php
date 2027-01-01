<?php
declare(strict_types=1);
const COURS = true;
require __DIR__ . '/inc/lib.php';
demarrer();
$client = exiger_client();
$ouverts = cours_du_client((int) $client['id']);

page('Mes cours', function () use ($ouverts) {
    $tous = catalogue()['cours'];
    $prets = array_filter($tous, fn($id) => in_array($id, $ouverts, true) && est_pret($id), ARRAY_FILTER_USE_KEY);
    // Les cours à acheter d'abord, puis les prochains, sans dérouler toute la bibliothèque
    $autres = array_diff_key($tous, $prets);
    $autres = array_slice(array_filter($autres, 'est_pret', ARRAY_FILTER_USE_KEY) + $autres, 0, 9, true); ?>
<div class="wrap">
  <div class="hello"><h1 class="title-xl">Mes <em>cours</em></h1>
    <form action="/cours/deconnexion.php" method="post"><button class="out">Me déconnecter</button></form></div>
  <?php foreach ($prets as $id => $c): $lien = '/cours/lecture.php?cours=' . e($id); ?>
  <div class="feat">
    <div class="screen"><?php if (!empty($c['image'])): ?><img src="<?= e($c['image']) ?>" alt=""><?php endif ?><a class="play" href="<?= $lien ?>" aria-label="Regarder : <?= e($c['titre']) ?>"><?= ICONE_LECTURE ?></a></div>
    <div><p class="eyebrow">Cours <?= (int) $c['numero'] ?></p><h2 class="h2"><?= e($c['titre']) ?></h2><p class="lede"><?= e($c['resume'] ?? '') ?></p><a class="pill pill--ink" href="<?= $lien ?>">Regarder</a></div>
  </div>
  <?php endforeach ?>
  <section class="end"><?php if ($autres): ?><h2 class="h2">Les autres cours</h2><ul class="grid">
  <?php foreach ($autres as $id => $c): $n = (int) $c['numero']; $enVente = !in_array($id, $ouverts, true) && prix($id) > 0; ?>
    <li class="soon"><div class="art" data-style="<?= $n % 2 ? 'cercles' : 'champ' ?>" data-n="<?= ($n + 1) % 3 + 1 ?>" data-seed="cours<?= $n ?>" aria-hidden="true"></div>
      <h3><?php if ($enVente): ?><a href="<?= empty($c['idees']) ? '/cours/' : '/cours/?cours=' . e($id) ?>"><?= e($c['titre']) ?></a><?php else: ?><?= e($c['titre']) ?><?php endif ?></h3>
      <span>Cours <?= $n ?> · <?= $enVente ? 'Découvrir' : e(a_venir($id)) ?></span></li>
  <?php endforeach ?></ul><p class="buy"><a class="pill pill--ink" href="/cours/">Tous les cours</a></p><?php endif ?></section>
</div>
<?php });
