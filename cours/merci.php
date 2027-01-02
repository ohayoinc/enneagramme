<?php
declare(strict_types=1);
const COURS = true;
require __DIR__ . '/inc/lib.php';
demarrer();

// Retour de Stripe. L'achat est vérifié auprès de Stripe, jamais d'après l'adresse de la page.
$id = $_GET['session_id'] ?? '';
if (is_string($id) && preg_match('/^cs_[A-Za-z0-9_]{5,200}$/', $id)) {
    $s = stripe('checkout/sessions/' . $id);
    $client = $s ? enregistrer_achat($s) : null;
    $jeton = cookie('cours_achat');
    if ($client && $jeton !== '' && hash_equals((string) ($s['client_reference_id'] ?? ''), hash('sha256', $jeton))) {
        poser_cookie('cours_achat', '', 0);
        garder_panier([]);
        connecter($client);
        aller('/cours/merci.php');   // adresse propre, sans l'identifiant Stripe
    }
    aller($client ? '/cours/connexion.php?achat=ok' : '/cours/connexion.php?achat=attente');
}
$client = exiger_client();
$prets = array_values(array_filter(cours_du_client((int) $client['id']), 'est_pret'));

page('Merci', function () use ($client, $prets) { ?>
<div class="door"><div>
  <div class="ok"><svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.5" aria-hidden="true"><path d="M4 12.5l5.5 5.5L20 7"/></svg></div>
  <h1>Merci, votre espace <em>est ouvert.</em></h1>
  <p>Il est lié à l'adresse <b><?= e($client['courriel']) ?></b>. Elle vous servira à revenir. Une erreur dans l'adresse ? Écrivez à benjamin@enneagramme.co.</p>
  <a class="pill pill--ink" href="<?= count($prets) === 1 ? '/cours/lecture.php?cours=' . e($prets[0]) : '/cours/espace.php' ?>"><?= count($prets) === 1 ? 'Regarder le cours' : 'Voir mon espace' ?></a>
</div></div>
<?php });
