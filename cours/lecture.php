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
$video = (string) (config('videos')[$id] ?? '');
if ($video === '') { aller('/cours/espace.php'); }

page($c['titre'], function () use ($c, $video) { ?>
<div class="wrap watch">
  <a class="out" href="/cours/espace.php">Retour à mes cours</a>
  <div class="screen"><iframe src="<?= e(lien_video($video)) ?>" title="<?= e($c['titre']) ?>" allow="encrypted-media; picture-in-picture; fullscreen" allowfullscreen></iframe></div>
  <div class="under">
    <div><p class="eyebrow">Cours <?= (int) $c['numero'] ?><?= empty($c['serie']) ? '' : ' · ' . e($c['serie']) ?></p><h1><?= titre_cours($c) ?></h1>
      <?php if (!empty($c['a_retenir'])): ?><p class="lede"><?= e($c['a_retenir']) ?></p><?php endif ?>
      <?php if (!empty($c['lectures'])): ?><p class="read"><b>Pour aller plus loin</b><?= e($c['lectures']) ?></p><?php endif ?></div>
    <?php if (!empty($c['idees'])): ?><aside class="side"><h2>Dans cette vidéo</h2><ol><?php foreach ($c['idees'] as $i => [$t]): ?><li><span><?= $i + 1 ?></span><?= e($t) ?></li><?php endforeach ?></ol></aside><?php endif ?>
  </div>
</div>
<?php });
