<?php
declare(strict_types=1);

/*
 * RÉGLAGES DE L'APPLICATION
 * ------------------------------------------------------------------
 * Les SECRETS (mots de passe, clés API) ne vont PAS ici :
 * copier config.local.example.php en config.local.php et les mettre dedans.
 * config.local.php ne doit jamais être envoyé sur GitHub.
 */

const BRAND         = 'Décroche';
const CONTACT_EMAIL = 'quentin.chewie@gmail.com';

// Formules : prix affichés et minutes incluses par mois.
// L'identifiant Stripe de chaque prix (price_...) se met dans config.local.php.
const PLANS = [
    'essentiel' => ['name' => 'Essentiel', 'price' => 79,  'minutes' => 100, 'for' => 'Artisan seul, quelques appels manqués par jour.'],
    'pro'       => ['name' => 'Pro',       'price' => 149, 'minutes' => 300, 'for' => 'Petite entreprise, toujours sur chantier.'],
    'premium'   => ['name' => 'Premium',   'price' => 249, 'minutes' => 600, 'for' => 'Équipe, dépannage, beaucoup d\'appels.'],
];
const EXTRA_MINUTE_PRICE = '0,35';   // affiché ; le vrai prix est celui du prix Stripe « minutes en plus »
const TRIAL_DAYS         = 30;       // 1er mois offert (une seule fois par compte)
const ALERT_THRESHOLD    = 0.8;      // email au client quand 80 % des minutes sont utilisées

// Agent vocal (Vapi) : réglages communs à tous les clients
const VAPI_MODEL_PROVIDER = 'openai';
const VAPI_MODEL          = 'gpt-4o';
const VAPI_VOICE_PROVIDER = '11labs';
const VAPI_TRANSCRIBER    = ['provider' => 'deepgram', 'model' => 'nova-2', 'language' => 'fr'];
const VAPI_MAX_CALL_SECONDS = 600;   // un appel ne dépasse jamais 10 minutes

$localConfig = __DIR__ . '/config.local.php';
if (!is_file($localConfig)) {
    http_response_code(500);
    exit('Configuration manquante : copiez config.local.example.php en config.local.php et remplissez-le.');
}
require $localConfig;

// Mode démo (test en local) : aucun appel à Stripe, Vapi ou Twilio, tout est simulé
if (!defined('DEMO_MODE')) {
    define('DEMO_MODE', false);
}
