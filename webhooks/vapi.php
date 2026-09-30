<?php
declare(strict_types=1);

/*
 * Webhook Vapi : reçu à la fin de chaque appel (« end-of-call-report »).
 * L'adresse et le secret sont réglés automatiquement sur chaque agent à sa création.
 * 1. Enregistre l'appel  2. Compte les minutes (et facture le dépassement)  3. Prévient le client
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

$call = $m['call'] ?? [];
$callId = (string) ($call['id'] ?? '');
$assistantId = (string) ($call['assistantId'] ?? ($m['assistant']['id'] ?? ''));
if ($callId === '' || $assistantId === '') {
    http_response_code(200);
    exit('Appel sans identifiant');
}

$b = q('SELECT * FROM businesses WHERE vapi_assistant_id = ?', [$assistantId])->fetch();
if (!$b) {
    http_response_code(200);
    exit('Agent inconnu');
}
if (q('SELECT id FROM calls WHERE vapi_call_id = ?', [$callId])->fetch()) {
    http_response_code(200);
    exit('Déjà enregistré');
}

// Durée : champ direct, sinon calcul à partir des heures de début et de fin
$startedAt = $m['startedAt'] ?? ($call['startedAt'] ?? null);
$endedAt   = $m['endedAt'] ?? ($call['endedAt'] ?? null);
$duration  = isset($m['durationSeconds']) ? (int) round((float) $m['durationSeconds']) : 0;
if ($duration === 0 && $startedAt && $endedAt) {
    $duration = max(0, strtotime($endedAt) - strtotime($startedAt));
}
$started = $startedAt ? date('Y-m-d H:i:s', strtotime($startedAt)) : date('Y-m-d H:i:s');
$minutes = $duration > 0 ? (int) ceil($duration / 60) : 0;   // toute minute commencée est comptée

$analysis = $m['analysis'] ?? ($call['analysis'] ?? []);
$summary = trim((string) ($analysis['summary'] ?? ''));
$data = is_array($analysis['structuredData'] ?? null) ? $analysis['structuredData'] : [];
$caller = (string) ($m['customer']['number'] ?? ($call['customer']['number'] ?? ''));
$endedReason = (string) ($m['endedReason'] ?? '');

q('INSERT INTO calls (business_id, vapi_call_id, started_at, duration_sec, billed_minutes, caller, summary, data_json, ended_reason) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [
    $b['id'], $callId, $started, $duration, $minutes, $caller, $summary,
    json_encode($data, JSON_UNESCAPED_UNICODE), mb_substr($endedReason, 0, 80),
]);

// Minutes hors forfait → Stripe
$sub = subscription_for((int) $b['user_id']);
try {
    $extra = bill_call($b, $sub, $callId, $minutes);
    if ($extra > 0) {
        q('UPDATE calls SET extra_minutes = ? WHERE vapi_call_id = ?', [$extra, $callId]);
    }
} catch (Throwable $e) {
    error_log('Facturation appel ' . $callId . ' : ' . $e->getMessage());
}

// Prévenir le client (sauf appels vides : raccroché avant de parler)
if ($duration >= 10) {
    $nom = trim((string) ($data['nom'] ?? '')) ?: 'Un appelant';
    $tel = trim((string) ($data['telephone'] ?? '')) ?: format_phone($caller);
    $besoin = trim((string) ($data['besoin'] ?? ''));
    $commune = trim((string) ($data['commune'] ?? ''));
    $quand = trim((string) ($data['moment_rappel'] ?? ''));
    $urgent = !empty($data['urgent']);
    $demarchage = ($data['type_appel'] ?? '') === 'demarchage';

    $sms = ($urgent ? 'URGENT - ' : '') . ($demarchage ? 'Démarchage : ' : 'Nouvelle demande : ')
         . $nom . ($tel ? " ($tel)" : '')
         . ($besoin ? ", $besoin" : '') . ($commune ? ", $commune" : '')
         . ($quand ? ". Rappeler : $quand" : '') . '.';
    if (!$demarchage) {
        send_sms($b['owner_mobile'], mb_substr($sms, 0, 300));
    }

    $user = q('SELECT email FROM users WHERE id = ?', [$b['user_id']])->fetch();
    $lines = array_filter([
        'Nom : ' . $nom,
        $tel ? 'Téléphone : ' . $tel : '',
        $besoin ? 'Besoin : ' . $besoin : '',
        $commune ? 'Commune : ' . $commune : '',
        'Urgent : ' . ($urgent ? 'oui' : 'non'),
        $quand ? 'Rappeler : ' . $quand : '',
    ]);
    send_mail(
        $b['owner_email'] ?: $user['email'],
        ($urgent ? '[URGENT] ' : '') . ($demarchage ? 'Démarchage' : 'Nouvelle demande') . ' : ' . $nom,
        implode("\n", $lines) . ($summary ? "\n\nRésumé de l'appel :\n" . $summary : '')
        . "\n\nTous vos appels : " . url('compte/appels.php') . "\n\n" . BRAND
    );
}

http_response_code(200);
echo 'OK';
