<?php
declare(strict_types=1);

/*
 * Chargé en premier par toutes les pages de l'application.
 * Config, base de données, session, sécurité (CSRF), helpers.
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/services.php';
require_once __DIR__ . '/billing.php';
require_once __DIR__ . '/agent.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/calls_view.php';
require_once __DIR__ . '/calls.php';

date_default_timezone_set('Europe/Brussels');

/* ---------- Base de données ---------- */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(DB_DSN, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        $pdo->exec("SET time_zone = '" . (new DateTime())->format('P') . "'");
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

/* ---------- Session ---------- */
function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_name('decroche_sid');
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => $https, 'path' => '/']);
    session_start();
}

/* ---------- Helpers ---------- */
function e(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = ''): string
{
    return rtrim(APP_URL, '/') . '/' . ltrim($path, '/');
}

function redirect(string $to): never
{
    header('Location: ' . $to, true, 303);
    exit;
}

function flash(string $type, string $msg): void
{
    start_session();
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg];
}

function take_flashes(): array
{
    start_session();
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function csrf_token(): string
{
    start_session();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

/** À appeler au début de chaque traitement POST. */
function require_csrf(): void
{
    start_session();
    $t = (string) ($_POST['csrf'] ?? '');
    if ($t === '' || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $t)) {
        http_response_code(400);
        flash('error', 'La page a expiré. Merci de recommencer.');
        redirect($_SERVER['REQUEST_URI'] ?? '/');
    }
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function post(string $key): string
{
    return trim((string) ($_POST[$key] ?? ''));
}

/** Numéro belge/international → format E.164 (+32...). Renvoie '' si invalide. */
function normalize_phone(string $raw): string
{
    $s = preg_replace('/[^\d+]/', '', $raw);
    if (str_starts_with($s, '00')) {
        $s = '+' . substr($s, 2);
    } elseif (str_starts_with($s, '0')) {
        $s = '+32' . substr($s, 1);
    }
    return preg_match('/^\+\d{8,15}$/', $s) ? $s : '';
}

/** +32477123456 → 0477 12 34 56 (affichage belge) */
function format_phone(?string $e164): string
{
    $s = (string) $e164;
    if (preg_match('/^\+32(4\d{2})(\d{2})(\d{2})(\d{2})$/', $s, $m)) {
        return "0{$m[1]} {$m[2]} {$m[3]} {$m[4]}";
    }
    if (preg_match('/^\+32(\d)(\d{3})(\d{2})(\d{2})$/', $s, $m)) {
        return "0{$m[1]} {$m[2]} {$m[3]} {$m[4]}";
    }
    return $s;
}

function fr_date(?string $datetime, bool $withTime = false): string
{
    if (!$datetime) {
        return '';
    }
    $d = new DateTime($datetime);
    $mois = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
    $out = $d->format('j') . ' ' . $mois[(int) $d->format('n') - 1] . ' ' . $d->format('Y');
    return $withTime ? $out . ' à ' . $d->format('H\hi') : $out;
}

/* ---------- Utilisateur connecté ---------- */
function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        start_session();
        $user = null;
        if (!empty($_SESSION['uid'])) {
            $user = q('SELECT * FROM users WHERE id = ?', [$_SESSION['uid']])->fetch() ?: null;
        }
    }
    return $user;
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        $_SESSION['after_login'] = $_SERVER['REQUEST_URI'] ?? '/compte/';
        redirect('/compte/connexion.php');
    }
    return $u;
}

function require_admin(): array
{
    $u = require_login();
    if (!$u['is_admin']) {
        http_response_code(403);
        exit('Accès réservé.');
    }
    return $u;
}

function login_user(int $userId): void
{
    start_session();
    session_regenerate_id(true);
    $_SESSION['uid'] = $userId;
    unset($_SESSION['csrf']);
}

function business_for(int $userId): array
{
    $b = q('SELECT * FROM businesses WHERE user_id = ?', [$userId])->fetch();
    if (!$b) {
        q('INSERT INTO businesses (user_id) VALUES (?)', [$userId]);
        $b = q('SELECT * FROM businesses WHERE user_id = ?', [$userId])->fetch();
    }
    return $b;
}

function subscription_for(int $userId): ?array
{
    return q('SELECT * FROM subscriptions WHERE user_id = ?', [$userId])->fetch() ?: null;
}

/** Abonnement qui donne droit au service (essai en cours ou payé). */
function subscription_is_live(?array $sub): bool
{
    return $sub && in_array($sub['status'], ['trialing', 'active', 'past_due'], true);
}
