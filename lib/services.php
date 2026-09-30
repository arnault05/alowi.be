<?php
declare(strict_types=1);

/*
 * Appels aux services externes : Stripe, Vapi, Twilio, email.
 * Pas de librairie à installer : tout passe par cURL.
 */

final class ServiceError extends RuntimeException {}

function http_call(string $method, string $url, array $headers, ?string $body, ?string $basicAuth = null): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_CONNECTTIMEOUT => 10,
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    if ($basicAuth !== null) {
        curl_setopt($ch, CURLOPT_USERPWD, $basicAuth);
    }
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($raw === false) {
        throw new ServiceError('Connexion impossible : ' . $err);
    }
    $json = json_decode((string) $raw, true);
    return [$code, is_array($json) ? $json : [], (string) $raw];
}

/* ---------- Stripe ---------- */
function stripe(string $method, string $path, array $params = [], ?string $idempotencyKey = null): array
{
    $headers = ['Content-Type: application/x-www-form-urlencoded'];
    if ($idempotencyKey) {
        $headers[] = 'Idempotency-Key: ' . $idempotencyKey;
    }
    $url = (defined('STRIPE_API_BASE') ? STRIPE_API_BASE : 'https://api.stripe.com/v1/') . ltrim($path, '/');
    $body = null;
    if ($method === 'GET' && $params) {
        $url .= '?' . http_build_query($params);
    } elseif ($params) {
        $body = http_build_query($params);
    }
    [$code, $json] = http_call($method, $url, $headers, $body, STRIPE_SECRET_KEY . ':');
    if ($code >= 400) {
        throw new ServiceError('Stripe : ' . ($json['error']['message'] ?? "erreur $code"));
    }
    return $json;
}

/** Vérifie la signature d'un webhook Stripe (en-tête Stripe-Signature). */
function stripe_verify_signature(string $payload, string $header, string $secret, int $tolerance = 300): bool
{
    $ts = null;
    $sigs = [];
    foreach (explode(',', $header) as $part) {
        [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
        if ($k === 't') { $ts = (int) $v; }
        if ($k === 'v1') { $sigs[] = $v; }
    }
    if (!$ts || !$sigs || abs(time() - $ts) > $tolerance) {
        return false;
    }
    $expected = hash_hmac('sha256', $ts . '.' . $payload, $secret);
    foreach ($sigs as $s) {
        if (hash_equals($expected, $s)) {
            return true;
        }
    }
    return false;
}

/* ---------- Vapi ---------- */
function vapi(string $method, string $path, ?array $body = null): array
{
    if (VAPI_API_KEY === '') {
        throw new ServiceError('Clé API Vapi manquante dans config.local.php.');
    }
    [$code, $json, $raw] = http_call(
        $method,
        (defined('VAPI_API_BASE') ? VAPI_API_BASE : 'https://api.vapi.ai/') . ltrim($path, '/'),
        ['Authorization: Bearer ' . VAPI_API_KEY, 'Content-Type: application/json'],
        $body === null ? null : json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
    );
    if ($code >= 400) {
        $msg = $json['message'] ?? $raw;
        if (is_array($msg)) {
            $msg = implode(' ; ', $msg);
        }
        throw new ServiceError('Vapi : ' . mb_substr((string) $msg, 0, 400));
    }
    return $json;
}

/* ---------- SMS (Twilio) ---------- */
function sms_enabled(): bool
{
    return DEMO_MODE || TWILIO_ACCOUNT_SID !== '' && TWILIO_AUTH_TOKEN !== '' && TWILIO_SMS_FROM !== '';
}

function send_sms(string $to, string $text): bool
{
    if (DEMO_MODE) {
        return demo_log('SMS à ' . $to, $text);
    }
    if (!sms_enabled() || $to === '') {
        return false;
    }
    try {
        [$code, $json] = http_call(
            'POST',
            (defined('TWILIO_API_BASE') ? TWILIO_API_BASE : 'https://api.twilio.com/2010-04-01/Accounts/') . rawurlencode(TWILIO_ACCOUNT_SID) . '/Messages.json',
            ['Content-Type: application/x-www-form-urlencoded'],
            http_build_query(['To' => $to, 'From' => TWILIO_SMS_FROM, 'Body' => $text]),
            TWILIO_ACCOUNT_SID . ':' . TWILIO_AUTH_TOKEN
        );
        if ($code >= 400) {
            error_log('SMS non envoyé : ' . ($json['message'] ?? $code));
            return false;
        }
        return true;
    } catch (ServiceError $e) {
        error_log('SMS non envoyé : ' . $e->getMessage());
        return false;
    }
}

/* ---------- Email ---------- */
function send_mail(string $to, string $subject, string $text): bool
{
    if ($to === '') {
        return false;
    }
    if (DEMO_MODE) {
        return demo_log('EMAIL à ' . $to . ' : ' . $subject, $text);
    }
    $headers = "Content-Type: text/plain; charset=UTF-8\r\n"
             . 'From: ' . BRAND . ' <' . MAIL_FROM . ">\r\n";
    $ok = @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $text, $headers);
    if (!$ok) {
        error_log("Email non envoyé à $to : $subject");
    }
    return $ok;
}

/** Mode démo : les SMS et emails sont écrits dans demo-messages.txt au lieu d'être envoyés. */
function demo_log(string $title, string $text): bool
{
    $line = '===== ' . date('d/m/Y H:i:s') . ' · ' . $title . " =====\n" . $text . "\n\n";
    file_put_contents(__DIR__ . '/../demo-messages.txt', $line, FILE_APPEND | LOCK_EX);
    return true;
}

/** Mode démo : les derniers messages « envoyés », pour les afficher dans l'admin. */
function demo_messages(int $max = 10): array
{
    $file = __DIR__ . '/../demo-messages.txt';
    if (!is_file($file)) {
        return [];
    }
    $parts = preg_split('/^===== /m', (string) file_get_contents($file), -1, PREG_SPLIT_NO_EMPTY);
    $out = [];
    foreach (array_slice(array_reverse($parts), 0, $max) as $p) {
        [$head, $body] = array_pad(explode("=====\n", $p, 2), 2, '');
        $out[] = ['title' => trim($head), 'body' => trim($body)];
    }
    return $out;
}
