<?php

// true = test en local sans Stripe / Vapi / Twilio (paiements, agents et appels simulés)
const DEMO_MODE = false;
/*
 * SECRETS — copier ce fichier en config.local.php et le remplir.
 * Ne JAMAIS envoyer config.local.php sur GitHub (il est dans .gitignore).
 */

// Adresse du site, sans slash final (sert pour les liens dans les emails et les webhooks)
const APP_URL = 'https://www.decroche.be';

// Email de l'admin : le compte créé avec cette adresse a accès à /admin
const ADMIN_EMAIL = 'quentin.chewie@gmail.com';

// Expéditeur des emails : une adresse de TON domaine (sinon les emails finissent en spam)
const MAIL_FROM = 'contact@decroche.be';

// Base de données MySQL (Manager Infomaniak > Bases de données)
const DB_DSN  = 'mysql:host=XXXX.myd.infomaniak.com;dbname=XXXX_decroche;charset=utf8mb4';
const DB_USER = 'XXXX_decroche';
const DB_PASS = '';

// Stripe (Dashboard > Développeurs > Clés API). En test : sk_test_...
const STRIPE_SECRET_KEY     = 'sk_test_...';
const STRIPE_WEBHOOK_SECRET = 'whsec_...';          // Dashboard > Webhooks > ton endpoint > Signing secret
const STRIPE_PRICES = [                             // Dashboard > Catalogue de produits > chaque prix
    'essentiel' => 'price_...',
    'pro'       => 'price_...',
    'premium'   => 'price_...',
];
const STRIPE_EXTRA_PRICE = 'price_...';             // le prix « minutes en plus » (à l'usage, lié au compteur)
const STRIPE_METER_EVENT = 'minutes_supplementaires'; // le « nom de l'événement » du compteur Stripe

// Vapi (Dashboard > API Keys > clé PRIVÉE)
const VAPI_API_KEY  = '';
const VAPI_VOICE_ID = '';                           // l'ID de la voix française choisie dans Vapi
const VAPI_WEBHOOK_SECRET = 'une-longue-phrase-secrete-au-hasard';

// Twilio (optionnel au début : sans Twilio, le résumé part par email seulement)
const TWILIO_ACCOUNT_SID = '';
const TWILIO_AUTH_TOKEN  = '';
const TWILIO_SMS_FROM    = '';                      // un numéro Twilio (+32...) ou un nom court, ex. 'Decroche'
