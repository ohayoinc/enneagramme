<?php
declare(strict_types=1);
const COURS = true;
require __DIR__ . '/inc/lib.php';
demarrer();
exiger_post();

// Crée la page de paiement Stripe pour le panier et y envoie l'acheteur.
$articles = panier();
if (!$articles) { aller('/cours/panier.php'); }
if (champ('conditions') !== '1') { aller('/cours/panier.php?info=conditions'); }
if (!sous_limite('achat|' . ($_SERVER['REMOTE_ADDR'] ?? ''), 20, 3600)) { aller('/cours/panier.php?info=paiement'); }

// Jeton gardé dans ce navigateur : lui seul sera connecté automatiquement au retour de Stripe.
$jeton = bin2hex(random_bytes(32));
$params = [
    'mode' => 'payment', 'locale' => 'fr',
    'success_url' => config('url') . '/cours/merci.php?session_id={CHECKOUT_SESSION_ID}',
    'cancel_url' => config('url') . '/cours/panier.php',
    'client_reference_id' => hash('sha256', $jeton),
    'metadata' => ['conditions' => 'acceptées le ' . gmdate('c')],
    'line_items' => [],
];
foreach ($articles as $i => $id) {
    $params['metadata']['p' . ($i + 1)] = $id;
    $params['line_items'][] = ['quantity' => 1, 'price_data' => ['currency' => 'cad', 'unit_amount' => prix($id), 'tax_behavior' => 'exclusive',
        'product_data' => ['name' => produit($id)['titre']]]];
}
if (config('stripe_taxes')) { $params['automatic_tax'] = ['enabled' => 'true']; $params['billing_address_collection'] = 'required'; }
$s = stripe('checkout/sessions', $params);
if (empty($s['url'])) { aller('/cours/panier.php?info=paiement'); }
poser_cookie('cours_achat', $jeton, 86400);
header('Location: ' . $s['url'], true, 303);
