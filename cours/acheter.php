<?php
declare(strict_types=1);
const COURS = true;
require __DIR__ . '/inc/lib.php';
demarrer();
exiger_post();

// Crée la page de paiement Stripe et y envoie l'acheteur.
$produit = champ('produit');
$prix = prix($produit);
if ($prix <= 0) { introuvable(); }
$retour = '/cours/?cours=' . rawurlencode(champ('cours'));
if (champ('conditions') !== '1') { aller("$retour&erreur=conditions#acheter"); }
if (!sous_limite('achat|' . ($_SERVER['REMOTE_ADDR'] ?? ''), 20, 3600)) { aller("$retour&erreur=paiement#acheter"); }

// Jeton gardé dans ce navigateur : lui seul sera connecté automatiquement au retour de Stripe.
$jeton = bin2hex(random_bytes(32));
$params = [
    'mode' => 'payment', 'locale' => 'fr',
    'success_url' => config('url') . '/cours/merci.php?session_id={CHECKOUT_SESSION_ID}',
    'cancel_url' => config('url') . $retour,
    'client_reference_id' => hash('sha256', $jeton),
    'metadata' => ['produit' => $produit, 'conditions' => 'acceptées le ' . gmdate('c')],
    'line_items' => [['quantity' => 1, 'price_data' => ['currency' => 'cad', 'unit_amount' => $prix, 'tax_behavior' => 'exclusive',
        'product_data' => ['name' => catalogue()['produits'][$produit]['titre']]]]],
];
if (config('stripe_taxes')) { $params['automatic_tax'] = ['enabled' => 'true']; $params['billing_address_collection'] = 'required'; }
$s = stripe('checkout/sessions', $params);
if (empty($s['url'])) { aller("$retour&erreur=paiement#acheter"); }
poser_cookie('cours_achat', $jeton, 86400);
header('Location: ' . $s['url'], true, 303);
