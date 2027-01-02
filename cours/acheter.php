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
$lieu = champ('lieu');
if (!isset(catalogue()['taxes'][$lieu])) { aller('/cours/panier.php?info=lieu'); }
if (!sous_limite('achat|' . ($_SERVER['REMOTE_ADDR'] ?? ''), 20, 3600)) { aller('/cours/panier.php?info=paiement'); }

$auto = (bool) config('stripe_taxes');
$taux = $auto ? [] : taux_stripe($lieu);
if ($taux === null) { aller('/cours/panier.php?info=paiement'); }

// Jeton gardé dans ce navigateur : lui seul sera connecté automatiquement au retour de Stripe.
$jeton = bin2hex(random_bytes(32));
$params = [
    'mode' => 'payment', 'locale' => 'fr',
    'success_url' => adresse_site() . '/cours/merci.php?session_id={CHECKOUT_SESSION_ID}',
    'cancel_url' => adresse_site() . '/cours/panier.php',
    'client_reference_id' => hash('sha256', $jeton),
    'billing_address_collection' => 'required',
    'metadata' => ['site' => 'enneagramme.co', 'lieu' => $lieu, 'conditions' => 'acceptées le ' . gmdate('c')],
    'payment_method_types' => ['card'],   // carte seulement (Apple Pay et Google Pay compris)
    'line_items' => [],
];
foreach ($articles as $i => $id) {
    $params['metadata']['p' . ($i + 1)] = $id;
    $ligne = ['quantity' => 1, 'price_data' => ['currency' => 'cad', 'unit_amount' => prix($id), 'product_data' => ['name' => produit($id)['titre']] + (($note = note_bibliotheque($id)) ? ['description' => $note] : [])]];
    if ($auto) { $ligne['price_data']['tax_behavior'] = 'exclusive'; }
    if ($taux) { $ligne['tax_rates'] = $taux; }
    $params['line_items'][] = $ligne;
}
if ($auto) { $params['automatic_tax'] = ['enabled' => 'true']; }
// Le compte Stripe est celui de l'entreprise et sert à d'autres ventes : la marque du site n'est posée que sur ces paiements.
$marque = [
    'branding_settings' => ['display_name' => 'Enneagramme.co', 'button_color' => '#000000', 'background_color' => '#ffffff'],
    'custom_text' => ['submit' => ['message' => 'Vendu par Les Services Ohayo Inc.']],
    'payment_intent_data' => ['statement_descriptor_suffix' => 'ENNEAGRAMME', 'description' => 'Cours en ligne, enneagramme.co', 'metadata' => ['site' => 'enneagramme.co']],
];
$s = stripe('checkout/sessions', $params + $marque);
if (empty($s['url'])) { $s = stripe('checkout/sessions', $params); }   // si Stripe refuse l'habillage, la vente passe quand même
if (empty($s['url'])) { aller('/cours/panier.php?info=paiement'); }
poser_cookie('cours_achat', $jeton, 86400);
header('Location: ' . $s['url'], true, 303);
