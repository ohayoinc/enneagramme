<?php
/** Cours en ligne : configuration, base de données, Stripe, Brevo, Bunny, sessions. */
declare(strict_types=1);
defined('COURS') || exit;

const DUREE_SESSION = 90 * 86400;   // connexion gardée 90 jours
const DUREE_CODE    = 15 * 60;      // code valable 15 minutes
const ESSAIS_CODE   = 5;
const APPAREILS_MAX = 5;            // connexions simultanées par client
const DUREE_VIDEO   = 6 * 3600;     // lien de lecture valable 6 heures

/** Échappe un texte, avec une espace insécable devant « ? », « ! », « : » et « » ». */
function e(?string $s): string { return preg_replace('/ (?=[?!:»])|(?<=«) /u', "\u{a0}", htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8')) ?? ''; }

function config(?string $cle = null) {
    static $c = null;
    if ($c === null) {
        $fichier = getenv('COURS_CONFIG') ?: dirname(__DIR__, 3) . '/cours-config.php';
        $c = is_readable($fichier) ? require $fichier : [];
    }
    return $cle === null ? $c : ($c[$cle] ?? null);
}

/** Adresse du site : celle par laquelle le visiteur est venu si c'est une des nôtres, sinon celle des réglages. */
function adresse_site(): string {
    $hote = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    return in_array($hote, ['enneagramme.co', 'www.enneagramme.co', 'staging.enneagramme.co'], true) ? "https://$hote" : rtrim((string) config('url'), '/');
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

/** Clé Stripe de test (ou absente) : aucun argent réel. */
function en_essai(): bool { return !preg_match('/^(sk|rk)_live_/', (string) config('stripe_cle')); }

/** À appeler en tête de chaque page : site configuré, aperçu protégé, en-têtes. */
function demarrer(): void {
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    if (!adresse_site() || !config('donnees')) { introuvable(); }
    $mot = (string) config('apercu');
    // Jamais de vente ouverte au public avec une clé de test : n'importe qui aurait les cours avec une fausse carte.
    if ($mot === '' && en_essai() && !config('stripe_api')) { introuvable(); }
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
        'samesite' => 'Lax', 'secure' => str_starts_with((string) adresse_site(), 'https://'),
    ]);
}

function aller(string $chemin): never { header('Location: ' . adresse_site() . $chemin, true, 303); exit; }

/** Formulaires : POST envoyé depuis notre propre site seulement. */
function exiger_post(): void {
    $origine = $_SERVER['HTTP_ORIGIN'] ?? '';
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || ($origine !== '' && $origine !== adresse_site())) {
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
    // Vrais achats et achats d'essai ne se mélangent jamais : chaque mode de Stripe a son fichier.
    $bd = new PDO("sqlite:$dossier/" . (en_essai() ? 'cours' : 'cours-reel') . '.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $bd->exec('PRAGMA busy_timeout = 5000; PRAGMA foreign_keys = ON;');
    $bd->exec('
        CREATE TABLE IF NOT EXISTS clients (id INTEGER PRIMARY KEY, courriel TEXT NOT NULL UNIQUE, cree INTEGER NOT NULL);
        CREATE TABLE IF NOT EXISTS achats (id INTEGER PRIMARY KEY, client INTEGER NOT NULL REFERENCES clients(id), produit TEXT NOT NULL,
            stripe_session TEXT NOT NULL, stripe_paiement TEXT, montant INTEGER, taxes INTEGER, lieu TEXT, conditions TEXT, actif INTEGER NOT NULL DEFAULT 1, cree INTEGER NOT NULL,
            UNIQUE (stripe_session, produit));
        CREATE TABLE IF NOT EXISTS codes (courriel TEXT PRIMARY KEY, empreinte TEXT NOT NULL, expire INTEGER NOT NULL, essais INTEGER NOT NULL DEFAULT 0);
        CREATE TABLE IF NOT EXISTS sessions (empreinte TEXT PRIMARY KEY, client INTEGER NOT NULL REFERENCES clients(id), expire INTEGER NOT NULL, cree INTEGER NOT NULL);
        CREATE TABLE IF NOT EXISTS avancees (client INTEGER NOT NULL REFERENCES clients(id), cours TEXT NOT NULL, tranches INTEGER NOT NULL DEFAULT 0,
            position INTEGER NOT NULL DEFAULT 0, termine INTEGER NOT NULL DEFAULT 0, vu INTEGER NOT NULL DEFAULT 0, PRIMARY KEY (client, cours));
        CREATE TABLE IF NOT EXISTS notes (client INTEGER NOT NULL REFERENCES clients(id), cours TEXT NOT NULL, texte TEXT NOT NULL, PRIMARY KEY (client, cours));
        CREATE TABLE IF NOT EXISTS taux_stripe (cle TEXT PRIMARY KEY, id TEXT NOT NULL);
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

/** Version fixée à chaque appel : le compte de l'entreprise garde une version par défaut ancienne, dont ses autres ventes dépendent. */
const VERSION_STRIPE = '2025-09-30.clover';

function stripe(string $chemin, ?array $params = null): array {
    return appel((config('stripe_api') ?: 'https://api.stripe.com') . '/v1/' . $chemin,
        ['Authorization: Bearer ' . config('stripe_cle'), 'Stripe-Version: ' . VERSION_STRIPE], $params === null ? null : http_build_query($params));
}

/** $repondreA : adresse du client, pour les messages envoyés à Benjamin. Sans elle, le courriel part signé au client. */
function courriel(string $a, string $sujet, string $html, string $repondreA = ''): bool {
    $cle = (string) config('brevo_cle');
    $infolettre = dirname(__DIR__, 3) . '/newsletter-config.php';
    if ($cle === '' && is_readable($infolettre)) { $cle = (string) ((require $infolettre)['api_key'] ?? ''); }
    return appel((config('brevo_api') ?: 'https://api.brevo.com') . '/v3/smtp/email',
        ['accept: application/json', 'content-type: application/json', 'api-key: ' . $cle],
        json_encode(($repondreA ? ['replyTo' => ['email' => $repondreA]] : []) + ['sender' => config('expediteur'), 'to' => [['email' => $a]], 'subject' => $sujet,
            'htmlContent' => '<div style="font:16px/1.6 Arial,sans-serif;color:#111;max-width:520px">' . $html . ($repondreA ? '' : '<p>Benjamin Ali Aboudou<br>enneagramme.co</p>') . '</div>'], JSON_UNESCAPED_UNICODE)) !== [];
}

/** Lien de lecture signé, valable quelques heures (Bunny « Embed view token authentication »). */
function lien_video(string $video): string {
    $fin = time() + DUREE_VIDEO;
    return (config('bunny_api') ?: 'https://player.mediadelivery.net') . '/embed/' . rawurlencode((string) config('bunny_bibliotheque')) . '/' . rawurlencode($video)
        . '?token=' . hash('sha256', config('bunny_cle_jeton') . $video . $fin) . '&expires=' . $fin . '&autoplay=false&preload=false';
}

/* ───────── Achats et droits ───────── */
/** Un produit est un cours seul (même identifiant que le cours), un bundle de « produits » dans cours.json,
 *  ou un membre d'une famille : profil-1 à profil-9, duo-1-1 à duo-9-9. */
function produit(string $id): ?array {
    $cat = catalogue();
    if (isset($cat['produits'][$id])) { return $cat['produits'][$id]; }
    if ($c = $cat['cours'][$id] ?? null) { return ['titre' => $c['titre'], 'resume' => 'Cours ' . $c['numero'], 'cours' => [$id], 'prix' => $cat['prix_cours']]; }
    if (preg_match('/^profil-([1-9])$/D', $id, $m)) {
        $f = $cat['familles']['profil'];
        return ['titre' => str_replace('{}', $m[1], $f['titre']), 'profil' => (int) $m[1]] + $f;
    }
    if (preg_match('/^duo-([1-9])-([1-9])$/D', $id, $m) && $m[1] <= $m[2]) {
        $f = $cat['familles']['duo'];
        return ['titre' => vsprintf(str_replace('{}', '%s', $f['titre']), [$m[1], $m[2]]), 'duo' => [(int) $m[1], (int) $m[2]],
            'prix' => $m[1] === $m[2] ? $f['prix_meme_profil'] : $f['prix']] + $f;
    }
    return null;
}

/** Cours ouverts par un produit. « tous » comprend aussi les cours ajoutés plus tard. */
function cours_du_produit(string $id): array {
    static $memo = [];
    if (isset($memo[$id])) { return $memo[$id]; }
    $p = produit($id) ?? [];
    $profils = fn($c) => $c['profils'] ?? [];
    $choix = match (true) {
        is_array($p['cours'] ?? null) => null,
        ($p['cours'] ?? '') === 'tous' => fn($c) => true,
        isset($p['series']) => fn($c) => in_array($c['serie'], $p['series'], true),
        isset($p['univers']) => fn($c) => $c['univers'] === $p['univers'],
        isset($p['profil']) => fn($c) => $profils($c) === [$p['profil']],
        // Les cours communs du couple, ceux des deux profils, et leur duo
        isset($p['duo']) => fn($c) => $c['univers'] === 'Couple' && ($profils($c) === [] || $profils($c) === $p['duo']
            || count($profils($c)) === 1 && in_array($profils($c)[0], $p['duo'], true)),
        default => fn($c) => false,
    };
    return $memo[$id] = $choix ? array_keys(array_filter(catalogue()['cours'], $choix)) : $p['cours'];
}

/** Identifiant Bunny de la vidéo, inscrit dans cours.json. Il ne suffit pas pour la lire : il faut un lien signé (lien_video).
 *  « videos_essai » ne sert qu'aux tests : il remplace alors tous les identifiants. */
function video(string $cours): string { return (string) ((config('videos_essai') ?? array_map(fn($c) => $c['video'] ?? '', catalogue()['cours']))[$cours] ?? ''); }
/** Durée réelle d'un cours en ligne, en secondes (« duree » dans cours.json). 0 = inconnue. */
function duree(string $cours): int { return est_pret($cours) ? (int) (catalogue()['cours'][$cours]['duree'] ?? 0) : 0; }

/** « 25 min », « 1 h 30 », « 45 h ». */
function duree_affichee(int $secondes): string {
    $m = max(1, intdiv($secondes, 60));
    return str_replace(' ', "\u{00A0}", $m < 60 ? "$m min" : intdiv($m, 60) . ' h' . ($m % 60 ? sprintf(' %02d', $m % 60) : ''));
}

/** Durée de plusieurs cours. Si certains ne sont pas encore en ligne, ils comptent pour « minutes_prevues »
 *  (le bas de la fourchette) et le total, arrondi vers le bas (demi-heure, ou heure à partir de 10 h), est annoncé « environ ». */
function duree_totale(array $cours): string {
    $total = 0; $sur = true;
    foreach ($cours as $id) { $d = duree($id); $total += $d ?: 60 * (int) catalogue()['minutes_prevues']; $sur = $sur && $d > 0; }
    $pas = $total >= 36000 ? 3600 : 1800;
    return $sur ? duree_affichee($total) : "environ\u{00A0}" . duree_affichee(max($pas, $total - $total % $pas));
}

function est_pret(string $cours): bool { return video($cours) !== ''; }

/** « À venir », avec le mois si une date est inscrite pour toutes les vidéos manquantes et n'est pas passée.
 *  Dates dans cours.json : « parutions » par série, ou « parution » sur un cours, au format 2027-02. */
function a_venir(string $id): string {
    $mois = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    $fin = '';
    foreach (cours_du_produit($id) as $cours) {
        if (est_pret($cours)) { continue; }
        $c = catalogue()['cours'][$cours];
        $date = $c['parution'] ?? catalogue()['parutions'][$c['serie']] ?? '';
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $date) || $date < date('Y-m')) { return 'À venir'; }
        $fin = max($fin, $date);
    }
    return $fin === '' ? 'À venir' : 'À venir en ' . $mois[(int) substr($fin, 5) - 1] . ' ' . substr($fin, 0, 4);
}

/** Prix en cents écrit dans cours.json ; la configuration peut le remplacer. */
function tarif(string $id): int { return (int) (config('prix')[$id] ?? produit($id)['prix'] ?? 0); }

/** Prix en cents, ou 0 si le produit n'est pas en vente. Un bundle attend que toutes ses vidéos soient prêtes ;
 *  seule la bibliothèque (« tous ») se vend avant d'être complète. */
function prix(string $id): int {
    $p = produit($id);
    if (!$p) { return 0; }
    $cours = cours_du_produit($id);
    $prets = count(array_filter($cours, 'est_pret'));
    if ($prets === 0 || ($p['cours'] ?? null) !== 'tous' && $prets < count($cours)) { return 0; }
    return tarif($id);
}

/* ───────── Taxes, selon le lieu choisi par l'acheteur (taux dans cours.json) ───────── */
/** Taxes en cents, arrondies par article et par taxe comme le fait Stripe. */
function taxes(array $articles, string $lieu): int {
    $total = 0;
    foreach ($articles as $id) {
        foreach (catalogue()['taxes'][$lieu]['taux'] ?? [] as [, $taux]) { $total += (int) round(prix($id) * $taux / 100); }
    }
    return $total;
}

/** Reçu joint au courriel d'achat, avec les montants de Stripe. Le détail par taxe n'est donné que s'il tombe juste.
 *  Numéros d'inscription : « numeros_taxes » dans cours.json, { "TPS": "…", "TVQ": "…" }. */
function recu(array $s, array $produits): string {
    $total = (int) ($s['amount_total'] ?? 0); $taxes = (int) ($s['total_details']['amount_tax'] ?? 0);
    if ($total <= 0) { return ''; }
    $lieu = (string) ($s['metadata']['lieu'] ?? '');
    $lignes = [['Sous-total', $total - $taxes]];
    if ($taxes > 0) {
        $detail = [];
        foreach (catalogue()['taxes'][$lieu]['taux'] ?? [] as [$nom, $taux]) {
            $detail[] = [trim("$nom " . (catalogue()['numeros_taxes'][$nom] ?? '')), array_sum(array_map(fn($id) => (int) round(prix($id) * $taux / 100), $produits))];
        }
        $lignes = array_merge($lignes, array_sum(array_column($detail, 1)) === $taxes ? $detail : [['Taxes', $taxes]]);
    }
    $lignes[] = ['Total payé', $total];
    $html = '<p><b>Reçu</b><br>Les Services Ohayo Inc., enneagramme.co<br>' . gmdate('Y-m-d', (int) ($s['created'] ?? time())) . '</p><table style="font:15px Arial,sans-serif;border-collapse:collapse">';
    foreach ($lignes as [$nom, $cents]) { $html .= '<tr><td style="padding:4px 32px 4px 0">' . e($nom) . '</td><td style="padding:4px 0;text-align:right">' . e(prix_affiche($cents)) . ' CA</td></tr>'; }
    return "$html</table>";
}

/** Identifiants Stripe des taux de ce lieu, créés au premier besoin. Null si Stripe refuse : ne jamais vendre sans la taxe due. */
function taux_stripe(string $lieu): ?array {
    $ids = [];
    foreach (catalogue()['taxes'][$lieu]['taux'] as [$nom, $taux]) {
        $cle = hash('sha256', config('stripe_cle') . "|$nom|$taux");
        $id = requete('SELECT id FROM taux_stripe WHERE cle = ?', [$cle])->fetchColumn();
        if (!$id) {
            $id = stripe('tax_rates', ['display_name' => $nom, 'percentage' => $taux, 'inclusive' => 'false', 'country' => 'CA'])['id'] ?? '';
            if (!$id) { return null; }
            requete('REPLACE INTO taux_stripe (cle, id) VALUES (?, ?)', [$cle, $id]);
        }
        $ids[] = $id;
    }
    return $ids;
}

/* ───────── Panier (identifiants des produits dans un témoin, aucune donnée personnelle) ───────── */
const PANIER_MAX = 40;   // Stripe accepte 50 informations par paiement

/** Retire ce qui n'est pas en vente, déjà acheté, ou déjà compris dans un autre article du panier. */
function panier_utile(array $ids, array $possedes): array {
    $ids = array_values(array_unique(array_filter($ids, fn($id) => is_string($id) && prix($id) > 0)));
    // La bibliothèque contient aussi les cours à venir : « * » la distingue d'un bundle qui aurait les mêmes cours aujourd'hui.
    $contenu = fn(string $id) => array_merge(cours_du_produit($id), (produit($id)['cours'] ?? null) === 'tous' ? ['*'] : []);
    usort($ids, fn($a, $b) => count($contenu($b)) <=> count($contenu($a)));
    $garde = []; $couverts = $possedes;
    foreach ($ids as $id) {
        if (array_diff($contenu($id), $couverts)) { $garde[] = $id; $couverts = array_merge($couverts, $contenu($id)); }
    }
    return array_slice($garde, 0, PANIER_MAX);
}

function panier(): array {
    $client = client_connecte();
    return panier_utile(explode(',', $GLOBALS['panier_du_moment'] ?? cookie('cours_panier')), $client ? cours_du_client((int) $client['id'], true) : []);
}

function garder_panier(array $ids): void {
    $GLOBALS['panier_du_moment'] = implode(',', $ids);
    poser_cookie('cours_panier', $GLOBALS['panier_du_moment'], $ids ? 30 * 86400 : 0);
}

/** Somme réelle des cours d'un bundle à l'unité, en cents ; 0 pour un cours seul et quand le bundle ne coûte pas
 *  moins cher. Pour la bibliothèque, tous les cours prévus comptent (choix de Benjamin, 2 janvier 2027). */
function prix_normal(string $id): int {
    $cours = cours_du_produit($id);
    if (count($cours) < 2) { return 0; }
    $somme = array_sum(array_map('tarif', $cours));
    return $somme > tarif($id) ? $somme : 0;
}

/** Prix d'un produit, suivi du prix normal barré pour un bundle. */
function prix_html(string $id): string {
    $normal = prix_normal($id);
    return '<span class="prix"><b>' . e(prix_affiche(tarif($id))) . '</b>'
        . ($normal ? ' <span class="sr-only">au lieu de</span> <s>' . e(prix_affiche($normal)) . '</s>' : '') . '</span>';
}

/** Ce que l'acheteur de la bibliothèque reçoit aujourd'hui ; vide pour les autres produits. */
function note_bibliotheque(string $id): string {
    if ((produit($id)['cours'] ?? null) !== 'tous') { return ''; }
    $n = count(array_filter(cours_du_produit($id), 'est_pret'));
    return $n . ($n > 1 ? ' cours disponibles' : ' cours disponible') . " aujourd'hui. Les prochains s'ajoutent à votre espace au fil des sorties.";
}

function prix_affiche(int $cents): string { return str_replace(',00', '', number_format($cents / 100, 2, ',', ' ')) . "\u{a0}$"; }

/** Ouvre l'accès pour une session Stripe payée. Peut être rappelée sans risque. Renvoie l'id du client, ou null. */
function enregistrer_achat(array $s): ?int {
    $produits = produits_payes($s);
    $adresse = mb_strtolower(trim((string) ($s['customer_details']['email'] ?? '')));
    if (($s['payment_status'] ?? '') !== 'paid' || !$produits || !filter_var($adresse, FILTER_VALIDATE_EMAIL)) { return null; }
    requete('INSERT OR IGNORE INTO clients (courriel, cree) VALUES (?, ?)', [$adresse, time()]);
    $client = (int) requete('SELECT id FROM clients WHERE courriel = ?', [$adresse])->fetchColumn();
    // Lieu choisi dans le panier, puis adresse de facturation donnée à Stripe : pour la comptabilité.
    $facture = $s['customer_details']['address'] ?? [];
    $lieu = trim(($s['metadata']['lieu'] ?? '') . ' / ' . ($facture['country'] ?? '') . ' ' . ($facture['state'] ?? ''), ' /');
    $nouveaux = [];
    foreach ($produits as $produit) {
        // « montant » est le total du paiement, répété sur chacun de ses articles.
        $ajoute = requete('INSERT OR IGNORE INTO achats (client, produit, stripe_session, stripe_paiement, montant, taxes, lieu, conditions, cree) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$client, $produit, $s['id'], $s['payment_intent'] ?? null, $s['amount_total'] ?? null, $s['total_details']['amount_tax'] ?? null, $lieu, $s['metadata']['conditions'] ?? null, time()])->rowCount() > 0;
        if ($ajoute) { $note = note_bibliotheque($produit); $nouveaux[] = '<li>' . e(produit($produit)['titre']) . ($note ? '<br>' . e($note) : '') . '</li>'; }
    }
    if ($nouveaux) {
        courriel($adresse, 'Votre espace est ouvert', '<p>Bonjour,</p><p>Merci pour votre achat :</p><ul>' . implode('', $nouveaux)
            . '</ul>' . recu($s, $produits) . '<p>Votre espace est ouvert. Pour y revenir, entrez cette adresse courriel ici et vous recevrez un code de connexion :</p><p><a href="'
            . e(adresse_site()) . '/cours/connexion.php">Retrouver vos cours</a></p><p style="font-size:13px;color:#555">Au moment du paiement, vous avez demandé l\'accès immédiat aux vidéos et renoncé à votre droit de rétractation. Mes <a href="' . e(adresse_site()) . '/cgv.html">conditions de vente</a> s\'appliquent.</p>');
    }
    return $client;
}

/** Articles d'un paiement, notés p1, p2… dans ses informations. */
function produits_payes(array $s): array {
    $m = array_filter((array) ($s['metadata'] ?? []), fn($cle) => (bool) preg_match('/^p\d+$/', (string) $cle), ARRAY_FILTER_USE_KEY);
    return array_values(array_filter($m, fn($id) => is_string($id) && produit($id) !== null));
}

/** Cours ouverts à ce client. Un produit « tous » inclut aussi les cours ajoutés plus tard (« * » sur demande). */
function cours_du_client(int $client, bool $avecFuturs = false): array {
    $ouverts = [];
    foreach (requete('SELECT DISTINCT produit FROM achats WHERE client = ? AND actif = 1', [$client]) as $a) {
        $ouverts = array_merge($ouverts, cours_du_produit($a['produit']));
        if ($avecFuturs && (produit($a['produit'])['cours'] ?? null) === 'tous') { $ouverts[] = '*'; }
    }
    return array_values(array_unique($ouverts));
}

/* ───────── Avancée de l'apprenant ───────── */
const TRANCHES = 20;       // chaque vidéo est découpée en 20 parts de 5 %
const VU_EN_ENTIER = 18;   // terminée d'elle-même à 90 %

/** Avancée par cours : part réellement regardée (sauter à la fin ne compte pas), reprise et fin. */
function avancees(int $client): array {
    $r = [];
    foreach (requete('SELECT * FROM avancees WHERE client = ?', [$client]) as $a) { $r[$a['cours']] = $a; }
    return $r;
}

function tranches_vues(int $masque): int { return substr_count(decbin($masque), '1'); }

function pourcent(?array $a): int { return !$a ? 0 : ($a['termine'] ? 100 : intdiv(tranches_vues((int) $a['tranches']) * 100, TRANCHES)); }

function barre(int $pourcent, string $nom): void { ?><span class="barre" role="progressbar" aria-label="<?= e($nom) ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $pourcent ?>"><span style="width:<?= $pourcent ?>%"></span></span><?php }

/** Page Facebook Ennéagramme (numéro public), pour le bouton Messenger. */
const PAGE_FACEBOOK = '1480261718497294';

/** Boutons de messagerie : Messenger, et ceux renseignés dans cours-config.php, avec le nom du cours déjà écrit. */
function messageries(string $cours = ''): void {
    $titre = catalogue()['cours'][$cours]['titre'] ?? '';
    $texte = rawurlencode('Bonjour Benjamin, ' . ($titre ? "j'ai une question sur le cours « $titre » : " : "j'ai une question : "));
    $numero = preg_replace('/\D/', '', (string) config('whatsapp'));
    $pseudo = preg_replace('/\W/', '', (string) config('telegram'));
    $liens = array_filter([
        'WhatsApp' => $numero ? 'https://wa.me/' . $numero . "?text=$texte" : '',
        'Telegram' => $pseudo ? "https://t.me/$pseudo?text=$texte" : '',
        'Messenger' => 'https://m.me/' . PAGE_FACEBOOK,
    ]); ?>
<p class="messageries"><span>Ou par messagerie :</span><?php foreach ($liens as $nom => $lien): ?> <a class="petit" href="<?= e($lien) ?>" target="_blank" rel="noopener noreferrer"><?= $nom ?></a><?php endforeach ?></p>
<?php }

/** Bloc « M'écrire », présent sur toutes les pages de l'espace. */
function bloc_contact(string $cours = ''): void { ?>
<section class="ecrire"><img src="/images/photos/portrait-benjamin.webp" alt="" width="640" height="800" loading="lazy">
  <div><h2>Une question ? <em>Écrivez-moi.</em></h2><p>Votre message m'arrive directement, et je vous réponds le plus rapidement possible.</p><?php messageries($cours) ?></div>
  <a class="pill pill--ink" href="/cours/contact.php<?= $cours ? '?cours=' . e($cours) : '' ?>">M'écrire</a></section>
<?php }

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

function page(string $titre, callable $contenu, bool $publique = false, string $description = '', string $titreGoogle = '', array $donnees = []): void {
    $nbPanier = count(panier());
    $lienEspace = client_connecte() ? '/cours/espace.php' : '/cours/connexion.php';
    header('Content-Type: text/html; charset=utf-8');
    ?><!DOCTYPE html>
<html lang="fr-CA">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($titreGoogle ?: $titre) ?> | Enneagramme.co</title>
<?php if ($description): ?><meta name="description" content="<?= e($description) ?>">
<?php endif; if (!$publique || config('apercu')): ?><meta name="robots" content="noindex, nofollow">
<?php endif; if ($publique): $c = is_string($_GET['cours'] ?? null) ? catalogue()['cours'][$_GET['cours']] ?? null : null;
$image = $c['image'] ?? '/images/cours/cours-1-miniature-2.jpg'; // image de partage
$adresse = 'https://enneagramme.co/cours/' . ($c ? '?cours=' . rawurlencode($_GET['cours']) : ''); ?>
<link rel="canonical" href="<?= e($adresse) ?>">
<meta property="og:type" content="website">
<meta property="og:title" content="<?= e($titre) ?>">
<meta property="og:description" content="<?= e($description) ?>">
<meta property="og:url" content="<?= e($adresse) ?>">
<meta property="og:image" content="https://enneagramme.co<?= e($image) ?>">
<meta property="og:image:width" content="1280"><meta property="og:image:height" content="720">
<meta name="twitter:card" content="summary_large_image">
<?php if ($donnees): ?><script type="application/ld+json"><?= json_encode(['@context' => 'https://schema.org'] + $donnees, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?></script>
<?php endif; endif ?>
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Instrument+Sans:ital,wght@0,400..700;1,400..700&family=Instrument+Serif:ital@0;1&display=swap">
<link rel="stylesheet" href="/dist/styles.css?v=202611091120">
<link rel="stylesheet" href="/dist/theme.css?v=202701020300">
<link rel="stylesheet" href="/assets/cours.css?v=15">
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
