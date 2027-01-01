<?php
/** Cours en ligne : configuration, base de données, Stripe, Brevo, Bunny, sessions. */
declare(strict_types=1);
defined('COURS') || exit;

const DUREE_SESSION = 90 * 86400;   // connexion gardée 90 jours
const DUREE_CODE    = 15 * 60;      // code valable 15 minutes
const ESSAIS_CODE   = 5;
const APPAREILS_MAX = 5;            // connexions simultanées par client
const DUREE_VIDEO   = 6 * 3600;     // lien de lecture valable 6 heures

function e(?string $s): string { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }

function config(?string $cle = null) {
    static $c = null;
    if ($c === null) {
        $fichier = getenv('COURS_CONFIG') ?: dirname(__DIR__, 3) . '/cours-config.php';
        $c = is_readable($fichier) ? require $fichier : [];
    }
    return $cle === null ? $c : ($c[$cle] ?? null);
}

function catalogue(): array {
    static $c = null;
    return $c ??= json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/donnees/cours.json'), true, 32, JSON_THROW_ON_ERROR);
}

function introuvable(): never {
    http_response_code(404);
    $page = dirname(__DIR__, 2) . '/404.html';
    if (is_readable($page)) { readfile($page); } else { echo 'Page introuvable'; }
    exit;
}

/** À appeler en tête de chaque page : site configuré, aperçu protégé, en-têtes. */
function demarrer(): void {
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    if (!config('url') || !config('donnees')) { introuvable(); }
    $mot = (string) config('apercu');
    if ($mot !== '') {
        header('X-Robots-Tag: noindex, nofollow');
        $attendu = hash('sha256', 'apercu' . $mot);
        $donne = $_GET['apercu'] ?? null;
        if (is_string($donne) && hash_equals($mot, $donne)) { poser_cookie('cours_apercu', $attendu, 30 * 86400); }
        elseif (!hash_equals($attendu, cookie('cours_apercu'))) { introuvable(); }
    }
}

function cookie(string $nom): string { $v = $_COOKIE[$nom] ?? ''; return is_string($v) ? $v : ''; }

function poser_cookie(string $nom, string $valeur, int $duree): void {
    setcookie($nom, $valeur, [
        'expires' => $duree > 0 ? time() + $duree : 1, 'path' => '/', 'httponly' => true,
        'samesite' => 'Lax', 'secure' => str_starts_with((string) config('url'), 'https://'),
    ]);
}

function aller(string $chemin): never { header('Location: ' . config('url') . $chemin, true, 303); exit; }

/** Formulaires : POST envoyé depuis notre propre site seulement. */
function exiger_post(): void {
    $origine = $_SERVER['HTTP_ORIGIN'] ?? '';
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || ($origine !== '' && $origine !== config('url'))) {
        http_response_code(405); exit('Requête refusée.');
    }
}

function champ(string $nom): string { $v = $_POST[$nom] ?? ''; return is_string($v) ? trim($v) : ''; }

/* ───────── Base de données (SQLite, hors de public_html) ───────── */
function bd(): PDO {
    static $bd = null;
    if ($bd) { return $bd; }
    $dossier = (string) config('donnees');
    if (!is_dir($dossier)) { mkdir($dossier, 0700, true); }
    if (!is_file("$dossier/.htaccess")) { file_put_contents("$dossier/.htaccess", "Require all denied\n"); }
    $bd = new PDO("sqlite:$dossier/cours.sqlite", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $bd->exec('PRAGMA busy_timeout = 5000; PRAGMA foreign_keys = ON;');
    $bd->exec('
        CREATE TABLE IF NOT EXISTS clients (id INTEGER PRIMARY KEY, courriel TEXT NOT NULL UNIQUE, cree INTEGER NOT NULL);
        CREATE TABLE IF NOT EXISTS achats (id INTEGER PRIMARY KEY, client INTEGER NOT NULL REFERENCES clients(id), produit TEXT NOT NULL,
            stripe_session TEXT NOT NULL UNIQUE, stripe_paiement TEXT, montant INTEGER, conditions TEXT, actif INTEGER NOT NULL DEFAULT 1, cree INTEGER NOT NULL);
        CREATE TABLE IF NOT EXISTS codes (courriel TEXT PRIMARY KEY, empreinte TEXT NOT NULL, expire INTEGER NOT NULL, essais INTEGER NOT NULL DEFAULT 0);
        CREATE TABLE IF NOT EXISTS sessions (empreinte TEXT PRIMARY KEY, client INTEGER NOT NULL REFERENCES clients(id), expire INTEGER NOT NULL, cree INTEGER NOT NULL);
        CREATE TABLE IF NOT EXISTS limites (cle TEXT NOT NULL, quand INTEGER NOT NULL);');
    return $bd;
}

function requete(string $sql, array $p = []): PDOStatement { $r = bd()->prepare($sql); $r->execute($p); return $r; }

/** Vrai tant que $cle n'a pas dépassé $max passages sur $duree secondes. */
function sous_limite(string $cle, int $max, int $duree): bool {
    $cle = hash('sha256', $cle);
    requete('DELETE FROM limites WHERE quand < ?', [time() - 86400]);
    if ((int) requete('SELECT COUNT(*) FROM limites WHERE cle = ? AND quand > ?', [$cle, time() - $duree])->fetchColumn() >= $max) { return false; }
    requete('INSERT INTO limites VALUES (?, ?)', [$cle, time()]);
    return true;
}

/* ───────── Appels aux services ───────── */
function appel(string $url, array $entetes, ?string $corps): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => $entetes]
        + ($corps === null ? [] : [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $corps]));
    $rep = curl_exec($ch);
    $statut = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $erreur = curl_error($ch);
    curl_close($ch);
    $donnees = json_decode((string) $rep, true);
    if ($statut < 200 || $statut >= 300) {
        // Message d'erreur seulement : le corps entier peut contenir des données de clients.
        $detail = is_array($donnees) ? ($donnees['error']['message'] ?? $donnees['message'] ?? '') : '';
        error_log('[cours] ' . parse_url($url, PHP_URL_HOST) . " HTTP $statut $erreur " . (is_string($detail) ? $detail : ''));
        return [];
    }
    return is_array($donnees) ? $donnees : ['ok' => true];
}

function stripe(string $chemin, ?array $params = null): array {
    return appel((config('stripe_api') ?: 'https://api.stripe.com') . '/v1/' . $chemin,
        ['Authorization: Bearer ' . config('stripe_cle')], $params === null ? null : http_build_query($params));
}

function courriel(string $a, string $sujet, string $html): bool {
    $cle = (string) config('brevo_cle');
    $infolettre = dirname(__DIR__, 3) . '/newsletter-config.php';
    if ($cle === '' && is_readable($infolettre)) { $cle = (string) ((require $infolettre)['api_key'] ?? ''); }
    return appel((config('brevo_api') ?: 'https://api.brevo.com') . '/v3/smtp/email',
        ['accept: application/json', 'content-type: application/json', 'api-key: ' . $cle],
        json_encode(['sender' => config('expediteur'), 'to' => [['email' => $a]], 'subject' => $sujet,
            'htmlContent' => '<div style="font:16px/1.6 Arial,sans-serif;color:#111;max-width:520px">' . $html . '<p>Benjamin Ali Aboudou<br>enneagramme.co</p></div>'], JSON_UNESCAPED_UNICODE)) !== [];
}

/** Lien de lecture signé, valable quelques heures (Bunny « Embed view token authentication »). */
function lien_video(string $video): string {
    $fin = time() + DUREE_VIDEO;
    return (config('bunny_api') ?: 'https://player.mediadelivery.net') . '/embed/' . rawurlencode((string) config('bunny_bibliotheque')) . '/' . rawurlencode($video)
        . '?token=' . hash('sha256', config('bunny_cle_jeton') . $video . $fin) . '&expires=' . $fin . '&autoplay=false&preload=false';
}

/* ───────── Achats et droits ───────── */
function prix(string $produit): int { return isset(catalogue()['produits'][$produit]) ? (int) (config('prix')[$produit] ?? 0) : 0; }

function prix_affiche(int $cents): string { return str_replace(',00', '', number_format($cents / 100, 2, ',', ' ')) . "\u{a0}$"; }

/** Ouvre l'accès pour une session Stripe payée. Peut être rappelée sans risque. Renvoie l'id du client, ou null. */
function enregistrer_achat(array $s): ?int {
    $produit = $s['metadata']['produit'] ?? '';
    $adresse = mb_strtolower(trim((string) ($s['customer_details']['email'] ?? '')));
    if (($s['payment_status'] ?? '') !== 'paid' || !isset(catalogue()['produits'][$produit]) || !filter_var($adresse, FILTER_VALIDATE_EMAIL)) { return null; }
    requete('INSERT OR IGNORE INTO clients (courriel, cree) VALUES (?, ?)', [$adresse, time()]);
    $client = (int) requete('SELECT id FROM clients WHERE courriel = ?', [$adresse])->fetchColumn();
    $nouveau = requete('INSERT OR IGNORE INTO achats (client, produit, stripe_session, stripe_paiement, montant, conditions, cree) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$client, $produit, $s['id'], $s['payment_intent'] ?? null, $s['amount_total'] ?? null, $s['metadata']['conditions'] ?? null, time()])->rowCount() > 0;
    if ($nouveau) {
        courriel($adresse, 'Votre cours est prêt', '<p>Bonjour,</p><p>Merci pour votre achat : <b>' . e(catalogue()['produits'][$produit]['titre'])
            . '</b>.</p><p>Votre espace est ouvert. Pour y revenir, entrez cette adresse courriel ici et vous recevrez un code de connexion :</p><p><a href="'
            . e(config('url')) . '/cours/connexion.php">Retrouver mes cours</a></p>');
    }
    return $client;
}

/** Cours ouverts à ce client. Un produit « tous » inclut aussi les cours ajoutés plus tard. */
function cours_du_client(int $client): array {
    $ouverts = [];
    foreach (requete('SELECT DISTINCT produit FROM achats WHERE client = ? AND actif = 1', [$client]) as $a) {
        $inclus = catalogue()['produits'][$a['produit']]['cours'] ?? [];
        $ouverts = array_merge($ouverts, $inclus === 'tous' ? array_keys(catalogue()['cours']) : $inclus);
    }
    return array_values(array_unique($ouverts));
}

/* ───────── Connexion ───────── */
function connecter(int $client): void {
    $jeton = bin2hex(random_bytes(32));
    requete('DELETE FROM sessions WHERE expire < ?', [time()]);
    requete('INSERT INTO sessions VALUES (?, ?, ?, ?)', [hash('sha256', $jeton), $client, time() + DUREE_SESSION, time()]);
    requete('DELETE FROM sessions WHERE client = ? AND rowid NOT IN (SELECT rowid FROM sessions WHERE client = ? ORDER BY cree DESC, rowid DESC LIMIT ' . APPAREILS_MAX . ')', [$client, $client]);
    poser_cookie('cours_session', $jeton, DUREE_SESSION);
}

function client_connecte(): ?array {
    $jeton = cookie('cours_session');
    if ($jeton === '') { return null; }
    return requete('SELECT c.id, c.courriel FROM sessions s JOIN clients c ON c.id = s.client WHERE s.empreinte = ? AND s.expire > ?', [hash('sha256', $jeton), time()])->fetch() ?: null;
}

function exiger_client(): array { return client_connecte() ?? aller('/cours/connexion.php'); }

function empreinte_code(string $adresse, string $code): string { return hash_hmac('sha256', "$adresse|$code", (string) config('stripe_cle')); }

/* ───────── Mise en page (en-tête et pied de page du site) ───────── */
const ICONE_LECTURE = '<i><svg viewBox="0 0 24 24" fill="#fff" aria-hidden="true"><path d="M5 3l16 9-16 9z"/></svg></i>';

/** Titre avec sa fin en italique, comme sur le reste du site. */
function titre_cours(array $c): string {
    $fin = $c['titre_accent'] ?? '';
    return $fin !== '' && str_ends_with($c['titre'], $fin) ? e(substr($c['titre'], 0, -strlen($fin))) . '<em>' . e($fin) . '</em>' : e($c['titre']);
}

function page(string $titre, callable $contenu, bool $publique = false, string $description = ''): void {
    $lienEspace = client_connecte() ? '/cours/espace.php' : '/cours/connexion.php';
    header('Content-Type: text/html; charset=utf-8');
    ?><!DOCTYPE html>
<html lang="fr-CA">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($titre) ?> | Enneagramme.co</title>
<?php if ($description): ?><meta name="description" content="<?= e($description) ?>">
<?php endif; if (!$publique || config('apercu')): ?><meta name="robots" content="noindex, nofollow">
<?php endif ?>
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Instrument+Sans:ital,wght@0,400..700;1,400..700&family=Instrument+Serif:ital@0;1&display=swap">
<link rel="stylesheet" href="/dist/styles.css?v=202611091120">
<link rel="stylesheet" href="/dist/theme.css?v=202611091120">
<link rel="stylesheet" href="/assets/cours.css?v=1">
<script src="/dist/art.js?v=202612061500" defer></script>
<?php if ($publique): ?><script src="/assets/analytics.js" defer></script>
<?php endif ?>
</head>
<body class="font-body bg-background text-primary">
<?php require __DIR__ . '/entete.php'; ?>
<main class="cours">
<?php $contenu(); ?>
</main>
<?php require __DIR__ . '/pied.php'; ?>
</body>
</html>
<?php
}
