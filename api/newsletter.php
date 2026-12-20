<?php
/**
 * Inscription à l'infolettre via l'API Brevo (v3).
 *
 * La clé API n'est JAMAIS versionnée ni exposée au navigateur.
 * Elle est lue, dans l'ordre :
 *   1. ../../newsletter-config.php  (hors de public_html — recommandé)
 *   2. ./newsletter-config.php      (ignoré par git, bloqué en accès direct)
 *   3. variables d'environnement BREVO_API_KEY / BREVO_LIST_ID / BREVO_DOI_TEMPLATE_ID
 * Voir api/newsletter-config.example.php.
 */

// Le script newsletter.js envoie « Accept: application/json ». Sans lui
// (script bloqué par un bloqueur de publicité, pas encore chargé, JavaScript
// désactivé), le navigateur envoie le formulaire classiquement : on répond
// alors par une page HTML lisible au lieu du JSON brut.
$wantsJson = stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false
    || stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false;

header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

function respond(int $status, array $body): void {
    global $wantsJson;
    http_response_code($status);
    if ($wantsJson) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($body, JSON_UNESCAPED_UNICODE);
        exit;
    }
    header('Content-Type: text/html; charset=utf-8');
    $ok      = !empty($body['ok']);
    $title   = $ok ? 'Merci' : 'Inscription non enregistrée';
    $message = htmlspecialchars((string) ($body['message'] ?? ''), ENT_QUOTES, 'UTF-8');
    // Retour à la page d'origine si elle est sur le site, sinon à l'accueil.
    $back = '/';
    $ref  = (string) ($_SERVER['HTTP_REFERER'] ?? '');
    $host = (string) parse_url('//' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST);
    if ($ref !== '' && $host !== '' && parse_url($ref, PHP_URL_HOST) === $host) {
        $back = $ref;
    }
    $back  = htmlspecialchars($back, ENT_QUOTES, 'UTF-8');
    $label = $ok ? 'Retour au site' : 'Revenir au formulaire';
    echo <<<HTML
<!DOCTYPE html>
<html lang="fr-CA">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{$title} | Enneagramme.co</title>
<style>
  body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#fff;color:#111;font:17px/1.6 "Helvetica Neue",Arial,sans-serif;padding:24px;box-sizing:border-box}
  main{max-width:520px;text-align:center}
  h1{font-size:clamp(28px,5vw,40px);line-height:1.1;margin:0 0 16px;letter-spacing:-.02em}
  p{margin:0 0 32px;color:#444}
  a{display:inline-block;background:#111;color:#fff;text-decoration:none;padding:14px 28px;border-radius:999px;font-size:14px;letter-spacing:.04em}
  a:hover{background:#333}
</style>
</head>
<body>
<main>
  <h1>{$title}</h1>
  <p>{$message}</p>
  <a href="{$back}">{$label}</a>
</main>
</body>
</html>
HTML;
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    respond(405, ['ok' => false, 'message' => 'Méthode non autorisée.']);
}

// Configuration
$config = [];
foreach ([dirname(__DIR__, 2) . '/newsletter-config.php', __DIR__ . '/newsletter-config.php'] as $file) {
    if (is_readable($file)) { $config = require $file; break; }
}
$apiKey      = $config['api_key']         ?? getenv('BREVO_API_KEY') ?: '';
$listId      = (int) ($config['list_id']  ?? getenv('BREVO_LIST_ID') ?: 0);
$doiTemplate = (int) ($config['doi_template_id'] ?? getenv('BREVO_DOI_TEMPLATE_ID') ?: 0);
$redirectUrl = $config['doi_redirect_url'] ?? 'https://enneagramme.co/infolettre-confirmee.html';

if ($apiKey === '' || $listId <= 0) {
    error_log('[newsletter] Configuration Brevo manquante (api_key / list_id).');
    respond(500, ['ok' => false, 'message' => 'Inscription momentanément indisponible.']);
}

// Entrée (formulaire classique ou JSON)
$input = $_POST;
if (empty($input)) {
    $raw = json_decode(file_get_contents('php://input') ?: '', true);
    if (is_array($raw)) { $input = $raw; }
}

// Pot de miel anti-robots : champ invisible qui doit rester vide
if (!empty($input['site_web'] ?? '')) {
    respond(200, ['ok' => true, 'message' => 'Merci !']);
}

$email = trim((string) ($input['email'] ?? ''));
if ($email === '' || strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    respond(422, ['ok' => false, 'message' => 'Adresse courriel invalide.']);
}
if (empty($input['consentement'] ?? '')) {
    respond(422, ['ok' => false, 'message' => 'Merci de cocher la case de consentement.']);
}

// Double opt-in si un modèle de confirmation est configuré (recommandé : LCAP / Loi 25 / RGPD)
if ($doiTemplate > 0) {
    $endpoint = 'https://api.brevo.com/v3/contacts/doubleOptinConfirmation';
    $payload  = [
        'email'          => $email,
        'includeListIds' => [$listId],
        'templateId'     => $doiTemplate,
        'redirectionUrl' => $redirectUrl,
    ];
    $successMessage = 'Merci ! Un courriel de confirmation vient de vous être envoyé.';
} else {
    $endpoint = 'https://api.brevo.com/v3/contacts';
    $payload  = [
        'email'         => $email,
        'listIds'       => [$listId],
        'updateEnabled' => true,
    ];
    $successMessage = 'Merci ! Votre inscription est confirmée.';
}

$ch = curl_init($endpoint);
curl_setopt_array($ch, [
    CURLOPT_POST           => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 10,
    CURLOPT_HTTPHEADER     => [
        'accept: application/json',
        'content-type: application/json',
        'api-key: ' . $apiKey,
    ],
    CURLOPT_POSTFIELDS     => json_encode($payload),
]);
$response = curl_exec($ch);
$status   = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
$error    = curl_error($ch);
curl_close($ch);

if ($status >= 200 && $status < 300) {
    respond(200, ['ok' => true, 'message' => $successMessage]);
}

$data = json_decode((string) $response, true);
if (($data['code'] ?? '') === 'duplicate_parameter') {
    respond(200, ['ok' => true, 'message' => 'Vous êtes déjà inscrit·e. Merci !']);
}

error_log('[newsletter] Brevo HTTP ' . $status . ' ' . $error . ' ' . substr((string) $response, 0, 500));
respond(502, ['ok' => false, 'message' => 'Une erreur est survenue. Réessayez plus tard.']);
