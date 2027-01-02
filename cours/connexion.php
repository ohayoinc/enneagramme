<?php
declare(strict_types=1);
const COURS = true;
require __DIR__ . '/inc/lib.php';
demarrer();

$etape = 'courriel'; $adresse = ''; $erreur = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    exiger_post();
    $adresse = mb_strtolower(champ('courriel'));
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if (strlen($adresse) > 254 || !filter_var($adresse, FILTER_VALIDATE_EMAIL)) {
        $erreur = 'Vérifiez votre adresse courriel.';
    } elseif (isset($_POST['code'])) {
        $etape = 'code';
        $code = preg_replace('/\D/', '', champ('code'));
        $essai = sous_limite("essai|$ip", 30, 3600)
            && requete('UPDATE codes SET essais = essais + 1 WHERE courriel = ? AND expire > ? AND essais < ' . ESSAIS_CODE, [$adresse, time()])->rowCount() === 1;
        $empreinte = $essai ? (string) requete('SELECT empreinte FROM codes WHERE courriel = ?', [$adresse])->fetchColumn() : '';
        if ($empreinte !== '' && hash_equals($empreinte, empreinte_code($adresse, $code))) {
            requete('DELETE FROM codes WHERE courriel = ?', [$adresse]);
            connecter((int) requete('SELECT id FROM clients WHERE courriel = ?', [$adresse])->fetchColumn());
            aller('/cours/espace.php');
        }
        $erreur = "Ce code n'est pas valable ou a expiré. Vous pouvez en demander un autre.";
    } else {
        $etape = 'code';
        // Même réponse que l'adresse soit connue ou non : la page ne révèle pas qui est client.
        if (sous_limite("code-ip|$ip", 15, 3600) && sous_limite("code|$adresse", 3, DUREE_CODE)
            && requete('SELECT 1 FROM clients WHERE courriel = ?', [$adresse])->fetchColumn()) {
            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            requete('REPLACE INTO codes (courriel, empreinte, expire, essais) VALUES (?, ?, ?, 0)', [$adresse, empreinte_code($adresse, $code), time() + DUREE_CODE]);
            courriel($adresse, "$code est votre code de connexion", "<p>Bonjour,</p><p>Voici votre code pour retrouver vos cours :</p><p style=\"font-size:30px;letter-spacing:6px\"><b>$code</b></p><p>Il est valable 15 minutes. Si vous n'avez rien demandé, ignorez ce message.</p>");
        }
    }
} elseif (client_connecte()) { aller('/cours/espace.php'); }

$achat = $_GET['achat'] ?? '';
page('Retrouver mes cours', function () use ($etape, $adresse, $erreur, $achat) { ?>
<div class="door"><div>
  <h1>Retrouver <em>mes cours</em></h1>
  <?php if ($etape === 'code'): ?>
  <p>Si un achat a été fait avec <b><?= e($adresse) ?></b>, un code vient d'y être envoyé. Regardez aussi dans vos courriels indésirables.</p>
  <?php elseif ($achat === 'ok'): ?>
  <p>Merci, votre achat est enregistré. Entrez le courriel utilisé pour le paiement : vous recevrez un code pour ouvrir votre espace.</p>
  <?php elseif ($achat === 'attente'): ?>
  <p>Votre paiement n'est pas encore confirmé. Dès qu'il le sera, vous recevrez un courriel et vous pourrez vous connecter ici.</p>
  <?php else: ?>
  <p>Entrez le courriel utilisé lors de votre achat. Vous recevrez un code à six chiffres.</p>
  <?php endif ?>
  <?php if ($erreur): ?><p class="alerte" role="alert"><?= e($erreur) ?></p><?php endif ?>
  <form method="post" action="/cours/connexion.php">
  <?php if ($etape === 'code'): ?>
    <input type="hidden" name="courriel" value="<?= e($adresse) ?>">
    <label for="code">Votre code</label><input id="code" name="code" inputmode="numeric" maxlength="7" autocomplete="one-time-code" required autofocus>
    <button class="pill pill--ink">Ouvrir mon espace</button>
  <?php else: ?>
    <label for="courriel">Votre courriel</label><input id="courriel" name="courriel" type="email" autocomplete="email" required value="<?= e($adresse) ?>">
    <button class="pill pill--ink">Recevoir mon code</button>
  <?php endif ?>
  </form>
  <?php if ($etape === 'code'): ?><a class="alt" href="/cours/connexion.php">Demander un autre code</a><?php endif ?>
</div></div>
<?php });
