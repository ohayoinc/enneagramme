<?php
declare(strict_types=1);
const COURS = true;
require __DIR__ . '/inc/lib.php';
demarrer();
$client = exiger_client();
$id = $_GET['cours'] ?? '';
// Le droit de regarder est vérifié ici, à chaque ouverture de la page.
if (!is_string($id) || !in_array($id, cours_du_client((int) $client['id']), true)) { aller('/cours/espace.php'); }
$c = catalogue()['cours'][$id];
$video = video($id);
if ($video === '') { aller('/cours/espace.php'); }

$qui = (int) $client['id'];
$avancee = avancees($qui)[$id] ?? null;
$note = (string) requete('SELECT texte FROM notes WHERE client = ? AND cours = ?', [$qui, $id])->fetchColumn();
// Le prochain cours prêt de ce client, dans l'ordre du programme
$miens = array_values(array_filter(array_keys(catalogue()['cours']), fn($x) => est_pret($x) && in_array($x, cours_du_client($qui), true)));
$suivant = $miens[array_search($id, $miens, true) + 1] ?? null;

page($c['titre'], function () use ($id, $c, $video, $avancee, $note, $suivant) {
    $pct = pourcent($avancee); $fini = (bool) ($avancee['termine'] ?? false); $lien = lien_video($video); ?>
<div class="wrap watch" data-cours="<?= e($id) ?>" data-tranches="<?= (int) ($avancee['tranches'] ?? 0) ?>" data-position="<?= $fini ? 0 : (int) ($avancee['position'] ?? 0) ?>">
  <a class="out" href="/cours/espace.php">Retour à vos cours</a>
  <div class="screen screen--video"><iframe id="lecteur" data-src="<?= e($lien) ?>" title="<?= e($c['titre']) ?>" allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>
    <noscript><iframe src="<?= e($lien) ?>" title="<?= e($c['titre']) ?>" allowfullscreen></iframe></noscript>
    <?php if (!empty($c['image'])): ?><button class="depart" id="depart" type="button" hidden><img src="<?= e($c['image']) ?>" alt="" width="1280" height="720"><span class="lancer"><?= ICONE_LECTURE ?>Lancer la vidéo</span></button><?php endif ?></div>
  <div class="suivi"><?php barre($pct, 'Part du cours regardée') ?>
    <p id="etat" aria-live="polite"><?= $fini ? 'Terminé' : "$pct % vu" ?></p>
    <form action="/cours/avancee.php" method="post"><input type="hidden" name="cours" value="<?= e($id) ?>"><input type="hidden" name="action" value="termine"><input type="hidden" name="valeur" value="<?= $fini ? 0 : 1 ?>">
      <button class="petit"><?= $fini ? 'Marquer à revoir' : 'Marquer comme terminé' ?></button></form>
    <?php if ($suivant): ?><a class="lien" href="/cours/lecture.php?cours=<?= e($suivant) ?>">Cours suivant</a><?php endif ?></div>
  <div class="under">
    <div><p class="eyebrow">Cours <?= (int) $c['numero'] ?><?= empty($c['serie']) ? '' : ' · ' . e($c['serie']) ?><?= duree($id) ? ' · ' . e(duree_affichee(duree($id))) : '' ?></p><h1><?= titre_cours($c) ?></h1>
      <?php if (!empty($c['a_retenir'])): ?><p class="lede"><?= e($c['a_retenir']) ?></p><?php endif ?>
      <?php if (!empty($c['exercice'])): $x = $c['exercice']; ?>
      <section class="exo"><p class="eyebrow">Exercice</p><h2><?= e($x['titre']) ?></h2><p><?= e($x['idee']) ?></p>
        <ol><?php foreach ($x['etapes'] as $etape): ?><li><?= e($etape) ?></li><?php endforeach ?></ol></section>
      <?php endif ?>
      <form class="notes" id="notes" action="/cours/avancee.php" method="post"><input type="hidden" name="cours" value="<?= e($id) ?>"><input type="hidden" name="action" value="note">
        <label for="texte">Vos notes</label><textarea id="texte" name="texte" rows="6" maxlength="10000" placeholder="Quelques mots, sans juger"><?= e($note) ?></textarea>
        <div><button class="petit">Enregistrer</button><span id="note-etat" aria-live="polite">Vos notes restent dans votre espace.</span></div></form>
      <?php if (!empty($c['lectures'])): ?><p class="read"><b>Pour aller plus loin</b><?= e($c['lectures']) ?></p><?php endif ?></div>
    <?php if (!empty($c['idees'])): ?><aside class="side"><h2>Dans cette vidéo</h2><ol><?php foreach ($c['idees'] as $i => [$t]): ?><li><span><?= $i + 1 ?></span><?= e($t) ?></li><?php endforeach ?></ol></aside><?php endif ?>
  </div>
  <?php bloc_contact($id) ?>
</div>
<script src="/assets/playerjs.min.js"></script>
<script src="/assets/cours-lecture.js?v=2"></script>
<?php });
