<?php
declare(strict_types=1);
const COURS = true;
require __DIR__ . '/inc/lib.php';

// Stripe prévient ici des paiements et des remboursements, même si l'acheteur ferme sa page.
if (!config('donnees') || !config('stripe_webhook')) { http_response_code(404); exit; }
$corps = (string) file_get_contents('php://input');
$temps = ''; $signatures = [];
foreach (explode(',', $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '') as $p) {
    [$k, $v] = array_pad(explode('=', trim($p), 2), 2, '');
    if ($k === 't') { $temps = $v; } elseif ($k === 'v1') { $signatures[] = $v; }
}
$attendue = hash_hmac('sha256', "$temps.$corps", (string) config('stripe_webhook'));
$valide = abs(time() - (int) $temps) <= 300 && array_filter($signatures, fn($s) => hash_equals($attendue, $s));
if (!$valide) { http_response_code(400); exit('signature'); }

$evt = json_decode($corps, true) ?: [];
$objet = $evt['data']['object'] ?? [];
switch ($evt['type'] ?? '') {
    case 'checkout.session.completed':
    case 'checkout.session.async_payment_succeeded':
        // Le compte Stripe peut servir à d'autres ventes : les autres sont ignorées.
        // La session est relue avec notre version de l'API : le contenu de l'événement dépend, lui, de la version du webhook.
        if (produits_payes($objet)) { enregistrer_achat(stripe('checkout/sessions/' . rawurlencode((string) ($objet['id'] ?? ''))) ?: $objet); }
        break;
    case 'charge.refunded':
        // Remboursement complet : l'accès se ferme. Partiel : il reste ouvert.
        if (!empty($objet['refunded']) && !empty($objet['payment_intent'])) {
            requete('UPDATE achats SET actif = 0 WHERE stripe_paiement = ?', [$objet['payment_intent']]);
        }
        break;
}
echo 'ok';
