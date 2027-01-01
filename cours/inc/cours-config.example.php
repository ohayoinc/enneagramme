<?php
/**
 * Modèle de configuration des cours en ligne. Voir cours/LISEZMOI.md.
 *
 * Copier ce fichier sous le nom « cours-config.php » AU-DESSUS de public_html
 * (à côté de newsletter-config.php). Ne jamais versionner la vraie version.
 * Sans ce fichier, toutes les pages de /cours/ répondent « introuvable ».
 */
return [
    // Adresse du site, sans barre à la fin (celle du staging pour les tests)
    'url'                => 'https://enneagramme.co',
    // Mot secret : tant qu'il est rempli, les pages ne s'ouvrent qu'avec ?apercu=MOT.
    // Le vider ('') le jour de l'ouverture au public.
    'apercu'             => 'choisir-un-long-mot-secret',
    // Dossier de la base de données, HORS de public_html
    'donnees'            => __DIR__ . '/cours-donnees',

    // Stripe > Développeurs > Clés API (sk_test_… pour les tests)
    'stripe_cle'         => '',
    // Stripe > Développeurs > Webhooks (whsec_…)
    'stripe_webhook'     => '',
    // true seulement après avoir configuré Stripe Tax
    'stripe_taxes'       => false,

    // Bunny > Stream > la bibliothèque : son numéro (Library ID), puis Security > « Token authentication key »
    // (le champ s'appelle « API key », mais ce n'est pas la clé API de la bibliothèque)
    'bunny_bibliotheque' => '',
    'bunny_cle_jeton'    => '',

    // Brevo : vide = la clé de newsletter-config.php est réutilisée
    'brevo_cle'          => '',
    'expediteur'         => ['name' => 'Benjamin Ali Aboudou', 'email' => 'benjamin@enneagramme.co'],

    // Les prix sont dans donnees/cours.json, en CENTS de dollar canadien, hors taxes (99 = 0,99 $).
    // Un cours n'est en vente qu'une fois sa vidéo inscrite ci-dessous, un bundle une fois toutes ses vidéos prêtes.
    // La bibliothèque (« pack ») se vend dès la première. Facultatif : 'prix' => ['pack' => 0] retire un produit de la vente.
    // Facultatif : adresse qui reçoit les messages des apprenants (sinon celle de l'expéditeur)
    'contact'            => 'benjamin@enneagramme.co',

    // Facultatif : boutons de messagerie, montrés aux apprenants connectés. Vide = pas de bouton.
    // WhatsApp : le numéro avec l'indicatif du pays ; Telegram : le nom d'utilisateur, sans @.
    'whatsapp'           => '',
    'telegram'           => '',

    // Identifiant Bunny de chaque vidéo. Absent = « À venir ».
    'videos'             => ['quest-ce-que-lenneagramme' => ''],
];
