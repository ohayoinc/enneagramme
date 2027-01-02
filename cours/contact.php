<?php
declare(strict_types=1);
const COURS = true;
require __DIR__ . '/inc/lib.php';
demarrer();
$client = exiger_client();

$adresse = (string) (config('contact') ?: config('expediteur')['email']);
$cours = $_POST['cours'] ?? $_GET['cours'] ?? '';
$titre = is_string($cours) ? (catalogue()['cours'][$cours]['titre'] ?? '') : '';
$message = ''; $erreur = ''; $envoye = false;
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    exiger_post();
    $message = mb_substr(champ('message'), 0, 5000);
    if ($message === '') {
        $erreur = 'Écrivez votre message avant de l\'envoyer.';
    } elseif (!sous_limite('contact|' . $client['id'], 10, 3600)) {
        $erreur = "Vous avez envoyé plusieurs messages de suite. Réessayez dans une heure, ou écrivez à $adresse.";
    } else {
        $envoye = courriel($adresse, 'Message d\'un apprenant' . ($titre ? " : $titre" : ''),
            '<p><b>De :</b> ' . e($client['courriel']) . ($titre ? '<br><b>Cours :</b> ' . e($titre) : '') . '</p><p>' . nl2br(e($message)) . '</p><p>Répondez à ce courriel pour lui écrire.</p>', $client['courriel']);
        if (!$envoye) { $erreur = "Votre message n'est pas parti. Réessayez dans un instant, ou écrivez à $adresse."; }
    }
}

page('Une question ?', function () use ($client, $cours, $titre, $message, $erreur, $envoye) { ?>
<div class="door"><div>
<?php if ($envoye): ?>
  <div class="ok"><svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.5" aria-hidden="true"><path d="M4 12.5l5.5 5.5L20 7"/></svg></div>
  <h1>Votre message <em>est parti.</em></h1>
  <p>Je vous réponds le plus rapidement possible, à l'adresse <b><?= e($client['courriel']) ?></b>.</p>
  <a class="pill pill--ink" href="<?= $titre ? '/cours/lecture.php?cours=' . e($cours) : '/cours/espace.php' ?>"><?= $titre ? 'Retour au cours' : 'Retour à vos cours' ?></a>
<?php else: ?>
  <h1>Une question ? <em>Écrivez-moi.</em></h1>
  <p>Je vous réponds le plus rapidement possible, à l'adresse <b><?= e($client['courriel']) ?></b>.</p>
  <?php if ($erreur): ?><p class="alerte" role="alert"><?= e($erreur) ?></p><?php endif ?>
  <form method="post" action="/cours/contact.php">
    <?php if ($titre): ?><input type="hidden" name="cours" value="<?= e($cours) ?>"><p class="sujet">À propos du cours « <?= e($titre) ?> »</p><?php endif ?>
    <label for="message">Votre message</label><textarea id="message" name="message" rows="7" maxlength="5000" required><?= e($message) ?></textarea>
    <button class="pill pill--ink">Envoyer</button>
  </form>
  <?php messageries($titre ? $cours : '') ?>
  <a class="alt" href="/cours/espace.php">Retour à vos cours</a>
<?php endif ?>
</div></div>
<?php });
