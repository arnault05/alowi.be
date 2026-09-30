<?php
declare(strict_types=1);

/*
 * Webhook Vapi : reçu à la fin de chaque appel (« end-of-call-report »).
 * L'adresse et le secret sont réglés automatiquement sur chaque agent à sa création.
 * Le traitement de l'appel est dans lib/calls.php.
 */

require __DIR__ . '/../lib/bootstrap.php';

if (!hash_equals(VAPI_WEBHOOK_SECRET, (string) ($_SERVER['HTTP_X_WEBHOOK_SECRET'] ?? ''))) {
    http_response_code(401);
    exit('Non autorisé');
}

$body = json_decode((string) file_get_contents('php://input'), true);
$m = $body['message'] ?? null;
if (!is_array($m) || ($m['type'] ?? '') !== 'end-of-call-report') {
    http_response_code(200);    // autres messages : rien à faire
    exit('Ignoré');
}

$assistantId = (string) ($m['call']['assistantId'] ?? ($m['assistant']['id'] ?? ''));
$b = $assistantId !== '' ? q('SELECT * FROM businesses WHERE vapi_assistant_id = ?', [$assistantId])->fetch() : null;
if (!$b) {
    http_response_code(200);
    exit('Agent inconnu');
}

http_response_code(200);
echo record_call_report($b, $m);
