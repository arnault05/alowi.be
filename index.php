<?php
declare(strict_types=1);

/* Réglages communs (nom, email, formules) : voir config.php */
require __DIR__ . '/config.php';
const DEMO_AUDIO   = 'assets/demo.mp3';          // déposer ici l'enregistrement d'un appel de démo
const EXTRA_MINUTE = EXTRA_MINUTE_PRICE;

$plans = [];
foreach (PLANS as $key => $p) {
    $plans[] = $p + ['key' => $key, 'calls' => '≈ ' . intdiv($p['minutes'], 2) . ' appels', 'featured' => $key === 'pro'];
}

$faq = [
    ['q' => 'Mes clients savent-ils qu\'ils parlent à une IA ?',
     'a' => 'Oui. L\'assistant se présente comme l\'assistant virtuel de votre entreprise. Vos clients apprécient surtout d\'avoir une réponse tout de suite plutôt qu\'un répondeur.'],
    ['q' => 'Est-ce que je dois changer de numéro ?',
     'a' => 'Non. Vous gardez votre numéro. Vous activez simplement un renvoi « si je ne décroche pas » vers l\'assistant. Quand vous répondez, rien ne change.'],
    ['q' => 'Et si l\'assistant ne sait pas répondre ?',
     'a' => 'Il note la question et vous la transmet. Il ne donne jamais de prix, ne promet jamais de date : il prend la demande pour que vous rappeliez.'],
    ['q' => 'Que se passe-t-il si je dépasse mes minutes ?',
     'a' => 'L\'assistant continue de répondre, vos clients ne tombent jamais dans le vide. Les minutes en plus sont facturées ' . EXTRA_MINUTE . ' € chacune, et vous êtes prévenu avant.'],
    ['q' => 'Y a-t-il un engagement ?',
     'a' => 'Non. L\'abonnement est mensuel et s\'arrête quand vous le souhaitez.'],
    ['q' => 'Combien de temps pour l\'installer ?',
     'a' => 'Après un appel de 15 minutes pour connaître votre activité, l\'assistant est prêt en général sous 48 heures. On le teste ensemble avant de l\'activer.'],
];

$metiers = ['Rénovation / construction', 'Plomberie / chauffage', 'Électricité', 'Dépannage / serrurerie', 'Garage auto', 'Coiffure / esthétique', 'Autre'];

/* ============================================================
 * FORMULAIRE DE CONTACT
 * ============================================================ */
session_start();
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

function e(?string $s): string { return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

$form   = ['nom' => '', 'entreprise' => '', 'metier' => '', 'telephone' => '', 'message' => ''];
$errors = [];
$status = $_GET['envoye'] ?? '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    foreach ($form as $k => $_) {
        $form[$k] = trim((string) ($_POST[$k] ?? ''));
    }
    $isBot   = ($_POST['site_web'] ?? '') !== '';                     // champ piège invisible
    $tokenOk = hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''));

    if ($form['nom'] === '')        { $errors['nom'] = 'Indiquez votre nom.'; }
    if ($form['entreprise'] === '') { $errors['entreprise'] = 'Indiquez le nom de votre entreprise.'; }
    if (!in_array($form['metier'], $metiers, true)) { $errors['metier'] = 'Choisissez votre métier.'; }
    $digits = preg_replace('/\D/', '', $form['telephone']);
    if (strlen($digits) < 9 || strlen($digits) > 15) { $errors['telephone'] = 'Numéro invalide, par exemple 0477 12 34 56.'; }
    if (mb_strlen($form['message']) > 2000) { $errors['message'] = 'Message trop long (2000 caractères maximum).'; }
    if (!$tokenOk) { $errors['global'] = 'La page a expiré. Rechargez-la et renvoyez le formulaire.'; }

    if (!$errors) {
        if (!$isBot) {
            $body = "Nouvelle demande de démo " . BRAND . "\n\n"
                  . "Nom : {$form['nom']}\nEntreprise : {$form['entreprise']}\nMétier : {$form['metier']}\n"
                  . "Téléphone : {$form['telephone']}\n\nMessage :\n" . ($form['message'] ?: '(aucun)') . "\n";
            $headers = "Content-Type: text/plain; charset=UTF-8\r\n";
            $headers .= 'From: ' . BRAND . ' <' . MAIL_FROM . ">\r\n";
            $subject = '=?UTF-8?B?' . base64_encode('Demande de démo : ' . $form['entreprise']) . '?=';
            if (!@mail(CONTACT_EMAIL, $subject, $body, $headers)) {
                error_log('Formulaire ' . BRAND . ' : envoi impossible. ' . str_replace("\n", ' | ', $body));
                $errors['global'] = 'L\'envoi n\'a pas fonctionné. Écrivez-nous directement à ' . CONTACT_EMAIL . '.';
            }
        }
        if (!$errors) {
            unset($_SESSION['csrf']);
            header('Location: ?envoye=1#contact', true, 303);
            exit;
        }
    }
}

/* Icônes Lucide (trait 2px, outline) */
function icon(string $name, int $size = 20): string
{
    $p = [
        'phone'     => '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/>',
        'phone-forwarded' => '<polyline points="18 2 22 6 18 10"/><line x1="14" x2="22" y1="6" y2="6"/><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/>',
        'phone-missed' => '<line x1="22" x2="16" y1="2" y2="8"/><line x1="16" x2="22" y1="2" y2="8"/><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/>',
        'bot'       => '<path d="M12 8V4H8"/><rect width="16" height="12" x="4" y="8" rx="2"/><path d="M2 14h2"/><path d="M20 14h2"/><path d="M15 13v2"/><path d="M9 13v2"/>',
        'message'   => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
        'check'     => '<path d="M20 6 9 17l-5-5"/>',
        'clock'     => '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
        'shield'    => '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/>',
        'map-pin'   => '<path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/>',
        'zap'       => '<path d="M4 14a1 1 0 0 1-.78-1.63l9.9-10.2a.5.5 0 0 1 .86.46l-1.92 6.02A1 1 0 0 0 13 10h7a1 1 0 0 1 .78 1.63l-9.9 10.2a.5.5 0 0 1-.86-.46l1.92-6.02A1 1 0 0 0 11 14z"/>',
        'sparkles'  => '<path d="M9.94 14.06A2 2 0 0 0 8.5 12.6l-6.14-1.58a.5.5 0 0 1 0-.96L8.5 8.48A2 2 0 0 0 9.94 7.04l1.58-6.14a.5.5 0 0 1 .96 0l1.58 6.14a2 2 0 0 0 1.44 1.44l6.14 1.58a.5.5 0 0 1 0 .96l-6.14 1.58a2 2 0 0 0-1.44 1.44l-1.58 6.14a.5.5 0 0 1-.96 0z"/>',
        'moon'      => '<path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/>',
        'play'      => '<polygon points="6 3 20 12 6 21 6 3"/>',
        'arrow'     => '<path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>',
        'alert'     => '<circle cx="12" cy="12" r="10"/><line x1="12" x2="12" y1="8" y2="12"/><line x1="12" x2="12.01" y1="16" y2="16"/>',
        'menu'      => '<line x1="4" x2="20" y1="6" y2="6"/><line x1="4" x2="20" y1="12" y2="12"/><line x1="4" x2="20" y1="18" y2="18"/>',
        'x'         => '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
    ];
    return '<svg class="icon" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . ($p[$name] ?? '') . '</svg>';
}

$hasAudio = is_file(__DIR__ . '/' . DEMO_AUDIO);
$marquee  = ['Rénovation', 'Plomberie', 'Chauffage', 'Électricité', 'Dépannage', 'Serrurerie', 'Garages', 'Menuiserie', 'Toiture', 'Coiffure', 'Esthétique', 'Carrelage'];
?><!doctype html>
<html lang="fr-BE">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(BRAND) ?> · La réceptionniste IA qui répond à vos appels manqués</title>
<meta name="description" content="Vous êtes sur chantier, on décroche pour vous. Une réceptionniste IA répond à vos appels manqués 24h/24 et vous envoie un SMS avec chaque demande. Sans engagement.">
<meta name="theme-color" content="#09090B">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,600;12..96,800&family=Geist:wght@400;500;600;700&display=swap">
<style>
:root{
  --background:#09090B; --surface:#131316; --surface-2:#1B1B20;
  --border:#27272A; --border-strong:#71717A;
  --text:#F4F4F5; --text-muted:#A1A1AA;
  --accent:#C8F135; --accent-hover:#D9FF66; --accent-foreground:#09090B;
  --accent-glow:rgba(200,241,53,.18);
  --danger:#FF8A7A; --danger-soft:rgba(255,138,122,.12); --focus:#C8F135;
  --radius:20px; --radius-sm:12px;
  --font-display:"Bricolage Grotesque",system-ui,sans-serif;
  --font-body:"Geist",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;
}
*,*::before,*::after{box-sizing:border-box}
html{scroll-behavior:smooth;-webkit-text-size-adjust:100%}
body{margin:0;background:var(--background);color:var(--text);font:400 16px/1.6 var(--font-body);overflow-x:hidden;-webkit-font-smoothing:antialiased}
img,svg{max-width:100%}
h1,h2,h3{font-family:var(--font-display);line-height:1.05;margin:0 0 16px;font-weight:800;letter-spacing:-.03em}
h1{font-size:clamp(40px,7vw,80px)} h2{font-size:clamp(32px,4.5vw,56px)} h3{font-size:20px;letter-spacing:-.01em;line-height:1.2}
p{margin:0 0 16px}
a{color:var(--accent)}
.wrap{max-width:1200px;margin:0 auto;padding:0 24px}
.section{padding:120px 0}
.lead{font-size:20px;color:var(--text-muted);max-width:56ch}
.muted{color:var(--text-muted)}
.hl{color:var(--accent)}
.kicker{display:inline-flex;align-items:center;gap:8px;font-size:14px;font-weight:600;color:var(--accent);text-transform:uppercase;letter-spacing:.08em;margin-bottom:16px}
.icon{flex:none}
.skip{position:absolute;left:-9999px;top:8px;background:var(--accent);color:var(--accent-foreground);padding:12px 16px;border-radius:8px;z-index:100;font-weight:700}
.skip:focus{left:16px}
:focus-visible{outline:3px solid var(--focus);outline-offset:3px;border-radius:6px}

/* Boutons */
.btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:48px;padding:12px 24px;border-radius:999px;border:1px solid transparent;font:600 16px/1.2 var(--font-body);text-decoration:none;cursor:pointer;transition:background-color .18s,color .18s,border-color .18s,transform .18s,box-shadow .18s}
.btn-primary{background:var(--accent);color:var(--accent-foreground)}
.btn-primary:hover{background:var(--accent-hover);box-shadow:0 0 0 6px var(--accent-glow)}
.btn-ghost{background:transparent;color:var(--text);border-color:var(--border-strong)}
.btn-ghost:hover{border-color:var(--text);background:var(--surface-2)}
.btn:active{transform:scale(.98)}
.btn:disabled{opacity:.5;cursor:not-allowed;transform:none;box-shadow:none}
.btn-large{min-height:56px;padding:16px 32px;font-size:17px}
.btn-full{width:100%}
.btn .icon{transition:transform .18s}
.btn:hover .icon-arrow{transform:translateX(3px)}
.spinner{width:18px;height:18px;border:2px solid currentColor;border-right-color:transparent;border-radius:50%;animation:spin .7s linear infinite;display:none}
.is-loading .spinner{display:inline-block}
@keyframes spin{to{transform:rotate(360deg)}}

/* En-tête */
.header{position:fixed;top:16px;left:0;right:0;z-index:50;padding:0 16px}
.header-inner{max-width:1200px;margin:0 auto;display:flex;align-items:center;justify-content:space-between;gap:16px;min-height:64px;padding:8px 8px 8px 20px;background:rgba(19,19,22,.78);backdrop-filter:blur(16px);-webkit-backdrop-filter:blur(16px);border:1px solid var(--border);border-radius:999px}
.logo{display:inline-flex;align-items:center;gap:10px;font:800 20px/1 var(--font-display);color:var(--text);text-decoration:none;letter-spacing:-.02em}
.logo-mark{display:inline-flex;align-items:center;justify-content:center;width:32px;height:32px;border-radius:10px;background:var(--accent);color:var(--accent-foreground)}
.nav ul{display:flex;align-items:center;gap:4px;list-style:none;margin:0;padding:0}
.nav a:not(.btn){display:inline-flex;align-items:center;min-height:44px;padding:0 16px;color:var(--text-muted);text-decoration:none;font-weight:500;border-radius:999px;transition:color .18s,background-color .18s}
.nav a:not(.btn):hover{color:var(--text);background:var(--surface-2)}
.nav .btn{margin-left:8px}
.nav-toggle{display:none;align-items:center;justify-content:center;width:48px;height:48px;border:1px solid var(--border);border-radius:999px;background:var(--surface-2);color:var(--text);cursor:pointer}
.nav-toggle .when-open{display:none}
.nav-open .nav-toggle .when-open{display:inline-flex}.nav-open .nav-toggle .when-closed{display:none}

/* Hero */
.hero{position:relative;padding:184px 0 96px;overflow:hidden}
.hero::before{content:"";position:absolute;inset:0;background-image:linear-gradient(var(--border) 1px,transparent 1px),linear-gradient(90deg,var(--border) 1px,transparent 1px);background-size:64px 64px;mask-image:radial-gradient(ellipse 70% 60% at 50% 30%,#000 30%,transparent 75%);-webkit-mask-image:radial-gradient(ellipse 70% 60% at 50% 30%,#000 30%,transparent 75%);opacity:.5;pointer-events:none}
.hero::after{content:"";position:absolute;width:720px;height:720px;right:-160px;top:40px;background:radial-gradient(circle,rgba(200,241,53,.16),transparent 60%);pointer-events:none}
.hero-grid{position:relative;z-index:1;display:grid;grid-template-columns:1.15fr .85fr;gap:64px;align-items:center}
.pill{display:inline-flex;align-items:center;gap:10px;padding:6px 14px 6px 6px;border:1px solid var(--border);background:var(--surface);border-radius:999px;font-size:14px;font-weight:500;color:var(--text-muted);margin-bottom:28px}
.pill-dot{display:inline-flex;align-items:center;gap:6px;padding:4px 10px;border-radius:999px;background:var(--accent);color:var(--accent-foreground);font-weight:700;font-size:12px;text-transform:uppercase;letter-spacing:.06em}
.hero h1 .strike{position:relative;color:var(--text-muted)}
.hero .lead{margin-top:24px}
.hero-actions{display:flex;flex-wrap:wrap;gap:12px;margin:40px 0 32px}
.trust{display:flex;flex-wrap:wrap;gap:8px 24px;list-style:none;padding:0;margin:0;color:var(--text-muted);font-size:15px}
.trust li{display:inline-flex;align-items:center;gap:8px}
.trust .icon{color:var(--accent)}

/* Widget d'appel animé */
.call{position:relative;background:var(--surface);border:1px solid var(--border);border-radius:28px;padding:20px;box-shadow:0 40px 120px -40px rgba(200,241,53,.25),0 0 0 1px rgba(255,255,255,.02) inset}
.call-head{display:flex;align-items:center;gap:12px;padding:8px 8px 20px;border-bottom:1px solid var(--border)}
.avatar{display:inline-flex;align-items:center;justify-content:center;width:44px;height:44px;border-radius:14px;background:var(--surface-2);color:var(--text)}
.call-who{flex:1;min-width:0}
.call-who strong{display:block;font-size:15px}
.call-who span{white-space:nowrap}
.call-who span{font-size:13px;color:var(--text-muted)}
.status{display:inline-flex;align-items:center;gap:6px;padding:6px 12px;border-radius:999px;font-size:13px;font-weight:600;background:var(--surface-2);color:var(--text-muted);white-space:nowrap;transition:background-color .3s,color .3s}
.status .dot{width:8px;height:8px;border-radius:50%;background:currentColor}
.call[data-state="ring"] .status .dot{animation:pulse 1s ease-in-out infinite}
.call[data-state="missed"] .status{color:var(--danger);background:var(--danger-soft)}
.call[data-state="ai"] .status,.call[data-state="done"] .status{color:var(--accent-foreground);background:var(--accent)}
@keyframes pulse{50%{opacity:.25}}
.wave{display:flex;align-items:center;justify-content:center;gap:4px;height:48px;margin:16px 0 8px}
.wave i{display:block;width:4px;height:8px;border-radius:4px;background:var(--border-strong);transition:background-color .3s}
.call[data-state="ai"] .wave i{background:var(--accent);animation:wave 1s ease-in-out infinite}
.wave i:nth-child(2n){animation-delay:-.2s}.wave i:nth-child(3n){animation-delay:-.45s}.wave i:nth-child(5n){animation-delay:-.7s}
@keyframes wave{0%,100%{height:8px}50%{height:40px}}
.lines{display:flex;flex-direction:column;gap:10px;min-height:236px;padding:4px 4px 96px}
.line{max-width:88%;padding:10px 14px;border-radius:16px;font-size:14px;line-height:1.45;transition:opacity .4s,transform .4s}
.line-ai{align-self:flex-start;background:var(--surface-2);border-bottom-left-radius:4px}
.line-client{align-self:flex-end;background:#26262B;border-bottom-right-radius:4px}
.line b{display:block;font-size:11px;letter-spacing:.06em;text-transform:uppercase;color:var(--text-muted);margin-bottom:2px;font-weight:600}
.line-ai b{color:var(--accent)}
.js .call .line{opacity:0;transform:translateY(8px)}
.js .call .line.on{opacity:1;transform:none}
.sms{position:absolute;left:-40px;bottom:-32px;width:280px;background:var(--text);color:var(--background);border-radius:18px;padding:14px 16px;box-shadow:0 24px 60px -12px rgba(0,0,0,.6);transition:opacity .5s,transform .5s}
.js .call .sms{opacity:0;transform:translateY(16px) scale(.96)}
.js .call .sms.on{opacity:1;transform:none}
.sms-top{display:flex;align-items:center;gap:8px;font-size:12px;font-weight:600;color:#52525B;margin-bottom:6px}
.sms-top .logo-mark{width:22px;height:22px;border-radius:6px}
.sms p{margin:0;font-size:14px;line-height:1.45}

/* Bandeau défilant */
.marquee{border-top:1px solid var(--border);border-bottom:1px solid var(--border);padding:24px 0;overflow:hidden;background:var(--surface)}
.marquee-track{display:flex;gap:48px;width:max-content;animation:scroll 40s linear infinite}
.marquee span{display:inline-flex;align-items:center;gap:48px;font:600 28px/1 var(--font-display);color:var(--text-muted);white-space:nowrap;letter-spacing:-.02em}
.marquee span::after{content:"";width:10px;height:10px;border-radius:50%;background:var(--accent)}
@keyframes scroll{to{transform:translateX(-50%)}}

/* Problème */
.problem{text-align:center}
.problem h2{max-width:18ch;margin:0 auto 24px}
.problem .lead{margin:0 auto}
.stats{display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin-top:64px}
.stat{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius);padding:32px;text-align:left}
.stat strong{display:block;font:800 56px/1 var(--font-display);letter-spacing:-.03em;margin-bottom:12px}
.stat p{margin:0;color:var(--text-muted)}

/* Étapes */
.steps{display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin-top:56px;counter-reset:step}
.step{position:relative;background:var(--surface);border:1px solid var(--border);border-radius:var(--radius);padding:32px;transition:border-color .2s,transform .2s}
.step:hover{border-color:var(--border-strong);transform:translateY(-4px)}
.step-num{font:800 14px/1 var(--font-display);color:var(--accent);letter-spacing:.08em;margin-bottom:40px;display:flex;justify-content:space-between;align-items:center}
.step-ico{display:inline-flex;align-items:center;justify-content:center;width:52px;height:52px;border-radius:16px;background:var(--surface-2);color:var(--accent)}
.step h3{font-size:24px}
.step p{margin:0;color:var(--text-muted)}

/* Bento */
.bento{display:grid;grid-template-columns:repeat(6,1fr);gap:16px;margin-top:56px}
.tile{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius);padding:32px;overflow:hidden;position:relative}
.tile h3{font-size:22px}
.tile p{color:var(--text-muted);margin:0}
.tile-ico{display:inline-flex;align-items:center;justify-content:center;width:44px;height:44px;border-radius:14px;background:var(--surface-2);color:var(--accent);margin-bottom:24px}
.t-a{grid-column:span 4}.t-b{grid-column:span 2}.t-c{grid-column:span 2}.t-d{grid-column:span 2}.t-e{grid-column:span 2}
.t-accent{background:var(--accent);color:var(--accent-foreground);border-color:var(--accent)}
.t-accent p{color:var(--accent-foreground);opacity:1}
.t-accent .tile-ico{background:var(--accent-foreground);color:var(--accent)}
.big-num{font:800 clamp(64px,8vw,104px)/.9 var(--font-display);letter-spacing:-.04em;margin:8px 0 16px}
.checks{list-style:none;padding:0;margin:24px 0 0;display:grid;grid-template-columns:1fr 1fr;gap:12px 24px}
.checks li{display:flex;gap:10px;align-items:flex-start;color:var(--text)}
.checks .icon{color:var(--accent);margin-top:3px}
.audio{margin-top:24px}
.audio audio{width:100%;margin-top:8px}

/* Tarifs */
.pricing-head{display:flex;justify-content:space-between;align-items:flex-end;gap:32px;flex-wrap:wrap}
.plans{display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin-top:56px;align-items:stretch}
.plan{display:flex;flex-direction:column;background:var(--surface);border:1px solid var(--border);border-radius:24px;padding:32px;position:relative;transition:border-color .2s,transform .2s}
.plan:hover{border-color:var(--border-strong);transform:translateY(-4px)}
.plan-featured{border-color:var(--accent);box-shadow:0 30px 100px -40px rgba(200,241,53,.45)}
.plan-featured:hover{border-color:var(--accent)}
.plan-top{display:flex;justify-content:space-between;align-items:center;gap:12px}
.plan h3{margin:0;font-size:22px}
.badge{background:var(--accent);color:var(--accent-foreground);font-size:12px;font-weight:700;padding:6px 12px;border-radius:999px;text-transform:uppercase;letter-spacing:.06em}
.plan .for{color:var(--text-muted);margin:12px 0 0}
.price{font:800 64px/1 var(--font-display);letter-spacing:-.04em;margin:32px 0 4px}
.price small{font:500 15px/1 var(--font-body);color:var(--text-muted);letter-spacing:0}
.plan ul{list-style:none;padding:24px 0 0;margin:24px 0 32px;display:grid;gap:14px;flex:1;border-top:1px solid var(--border)}
.plan li{display:flex;gap:10px;align-items:flex-start}
.plan li .icon{color:var(--accent);margin-top:3px}
.plans-note{margin-top:24px;color:var(--text-muted);text-align:center}

/* FAQ */
.faq-grid{display:grid;grid-template-columns:.8fr 1.2fr;gap:64px;align-items:start}
.faq{display:grid;gap:8px}
.faq details{background:var(--surface);border:1px solid var(--border);border-radius:16px;transition:border-color .2s}
.faq details[open]{border-color:var(--border-strong)}
.faq summary{cursor:pointer;list-style:none;padding:20px 24px;font-weight:600;font-size:17px;display:flex;justify-content:space-between;align-items:center;gap:16px;min-height:44px;border-radius:16px}
.faq summary::-webkit-details-marker{display:none}
.faq summary::after{content:"+";display:inline-flex;align-items:center;justify-content:center;flex:none;width:32px;height:32px;border-radius:50%;background:var(--surface-2);color:var(--accent);font-size:20px;font-weight:400;transition:transform .2s}
.faq details[open] summary::after{transform:rotate(45deg)}
.faq summary:hover{color:var(--accent)}
.faq details p{padding:0 24px 24px;margin:0;color:var(--text-muted)}

/* Contact */
.cta{position:relative;background:var(--surface);border:1px solid var(--border);border-radius:32px;padding:64px;overflow:hidden}
.cta::before{content:"";position:absolute;width:600px;height:600px;left:-200px;bottom:-300px;background:radial-gradient(circle,rgba(200,241,53,.14),transparent 60%);pointer-events:none}
.cta-grid{position:relative;display:grid;grid-template-columns:.9fr 1.1fr;gap:64px;align-items:start}
.cta .checks{grid-template-columns:1fr}
.form{background:var(--background);border:1px solid var(--border);border-radius:24px;padding:32px}
.field{margin-bottom:20px}
.field label{display:block;font-weight:600;font-size:15px;margin-bottom:8px}
.field .opt{font-weight:400;color:var(--text-muted)}
.field input,.field select,.field textarea{width:100%;min-height:52px;padding:14px 16px;border:1px solid var(--border-strong);border-radius:var(--radius-sm);background:var(--surface);color:var(--text);font:inherit;transition:border-color .18s,box-shadow .18s}
.field select{appearance:none;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='20' height='20' viewBox='0 0 24 24' fill='none' stroke='%23A1A1AA' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 14px center;padding-right:44px}
.field textarea{min-height:112px;resize:vertical}
.field input::placeholder{color:#71717A}
.field input:hover,.field select:hover,.field textarea:hover{border-color:var(--text-muted)}
.field input:focus-visible,.field select:focus-visible,.field textarea:focus-visible{outline:none;border-color:var(--accent);box-shadow:0 0 0 4px var(--accent-glow)}
.field [aria-invalid="true"]{border-color:var(--danger)}
.field-error{display:flex;gap:8px;align-items:center;color:var(--danger);font-weight:500;font-size:14px;margin:8px 0 0}
.row-2{display:grid;grid-template-columns:1fr 1fr;gap:16px}
.hp{position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden}
.alert{display:flex;gap:12px;align-items:flex-start;padding:16px;border-radius:var(--radius-sm);margin-bottom:24px;font-weight:500}
.alert-error{background:var(--danger-soft);color:var(--danger)}
.alert-success{background:var(--accent);color:var(--accent-foreground)}
.form-note{font-size:14px;color:var(--text-muted);margin:16px 0 0}

/* Pied de page */
.footer{padding:48px 0 64px}
.footer-inner{display:flex;flex-wrap:wrap;justify-content:space-between;gap:16px;align-items:center;color:var(--text-muted);border-top:1px solid var(--border);padding-top:32px}
.footer a{color:var(--text)}

/* Apparition au scroll */
.js .reveal{opacity:0;transform:translateY(24px);transition:opacity .7s ease,transform .7s ease}
.js .reveal.in{opacity:1;transform:none}

/* Responsive */
@media (max-width:1024px){
  .hero-grid,.cta-grid,.faq-grid{grid-template-columns:1fr;gap:56px}
  .call{max-width:480px;margin:0 auto 32px}
  .sms{left:auto;right:-8px}
  .bento{grid-template-columns:repeat(2,1fr)}
  .t-a{grid-column:span 2}.t-b,.t-c,.t-d,.t-e{grid-column:span 1}
  .plans{grid-template-columns:1fr;max-width:520px;margin-left:auto;margin-right:auto}
  .cta{padding:40px}
}
@media (max-width:820px){
  .nav-toggle{display:inline-flex}
  .nav{display:none;position:absolute;top:calc(100% + 8px);left:16px;right:16px;background:var(--surface);border:1px solid var(--border);border-radius:24px;padding:12px}
  .nav-open .nav{display:block}
  .nav ul{flex-direction:column;align-items:stretch;gap:4px}
  .nav a:not(.btn){min-height:48px}
  .nav .btn{margin:8px 0 0;width:100%}
  .header{top:12px}
}
@media (max-width:640px){
  .wrap{padding:0 16px}
  .section{padding:80px 0}
  .hero{padding:136px 0 64px}
  .lead{font-size:18px}
  .hero-actions .btn{width:100%}
  .stats,.steps,.row-2,.checks{grid-template-columns:1fr}
  .bento{grid-template-columns:1fr}
  .t-a,.t-b,.t-c,.t-d,.t-e{grid-column:span 1}
  .tile,.step,.stat,.plan{padding:24px}
  .cta{padding:24px 16px;border-radius:24px}
  .form{padding:20px 16px}
  .sms{position:relative;left:auto;right:auto;bottom:auto;width:auto;margin-top:12px}
  .lines{padding-bottom:8px}
  .call{padding:16px}
  .avatar{display:none}
  .status{padding:6px 10px;font-size:12px}
  .marquee span{font-size:22px}
}
@media (prefers-reduced-motion:reduce){
  *{transition:none!important;animation:none!important;scroll-behavior:auto!important}
  .js .reveal,.js .call .line,.js .call .sms{opacity:1!important;transform:none!important}
}
</style>
<script>document.documentElement.classList.add("js")</script>
</head>
<body>
<a class="skip" href="#contenu">Aller au contenu</a>

<header class="header" id="top">
  <div class="header-inner">
    <a class="logo" href="#top" aria-label="<?= e(BRAND) ?>, retour en haut">
      <span class="logo-mark"><?= icon('phone', 18) ?></span><span><?= e(BRAND) ?></span>
    </a>
    <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="menu" aria-label="Ouvrir le menu">
      <span class="when-closed"><?= icon('menu', 22) ?></span><span class="when-open"><?= icon('x', 22) ?></span>
    </button>
    <nav class="nav" id="menu" aria-label="Menu principal">
      <ul>
        <li><a href="#fonctionnement">Comment ça marche</a></li>
        <li><a href="#avantages">Avantages</a></li>
        <li><a href="#tarifs">Tarifs</a></li>
        <li><a href="#faq">FAQ</a></li>
        <li><a href="/compte/connexion.php">Se connecter</a></li>
        <li><a class="btn btn-primary" href="/compte/inscription.php">Essai gratuit</a></li>
      </ul>
    </nav>
  </div>
</header>

<main id="contenu">

  <section class="hero">
    <div class="wrap hero-grid">
      <div>
        <p class="pill"><span class="pill-dot"><?= icon('sparkles', 12) ?>Nouveau</span>La réceptionniste IA des artisans</p>
        <h1>Vous ratez un appel. <span class="hl">Pas le client.</span></h1>
        <p class="lead">Quand vous êtes sur chantier, votre assistant IA décroche, prend la demande et vous l'envoie par SMS. Vous rappelez quand vous avez les mains libres.</p>
        <div class="hero-actions">
          <a class="btn btn-primary btn-large" href="/compte/inscription.php">Essayer 1 mois gratuit <?= str_replace('class="icon"', 'class="icon icon-arrow"', icon('arrow')) ?></a>
          <a class="btn btn-ghost btn-large" href="#fonctionnement">Comment ça marche</a>
        </div>
        <ul class="trust">
          <li><?= icon('check', 18) ?>Sans engagement</li>
          <li><?= icon('check', 18) ?>Vous gardez votre numéro</li>
          <li><?= icon('check', 18) ?>Prêt en 48 h</li>
        </ul>
      </div>

      <div class="call" data-state="done" data-call aria-label="Animation : un appel manqué est pris en charge par l'assistant IA, puis un SMS récapitulatif est envoyé à l'artisan.">
        <div class="call-head">
          <span class="avatar"><?= icon('phone', 20) ?></span>
          <div class="call-who"><strong>Appel entrant</strong><span>+32 477 12 34 56</span></div>
          <span class="status" data-status><span class="dot"></span><span data-status-text>L'IA a répondu</span></span>
        </div>
        <div class="wave" aria-hidden="true"><?= str_repeat('<i></i>', 24) ?></div>
        <div class="lines">
          <p class="line line-ai"><b>Assistant</b>Bonjour, Rénovation Martin, l'équipe est sur chantier. Je prends votre demande ?</p>
          <p class="line line-client"><b>Client</b>Oui, c'est pour refaire ma salle de bain à Wavre.</p>
          <p class="line line-ai"><b>Assistant</b>Parfait. À quel nom et quel numéro peut-on vous rappeler ?</p>
          <p class="line line-client"><b>Client</b>Sophie Laurent, 0477 12 34 56. Demain matin, c'est idéal.</p>
        </div>
        <div class="sms" data-sms>
          <div class="sms-top"><span class="logo-mark"><?= icon('phone', 12) ?></span><?= e(BRAND) ?> · maintenant</div>
          <p><strong>Nouvelle demande :</strong> Sophie Laurent, salle de bain, 1300 Wavre. Rappeler demain matin au 0477 12 34 56.</p>
        </div>
      </div>
    </div>
  </section>

  <div class="marquee" aria-hidden="true">
    <div class="marquee-track">
      <?php for ($r = 0; $r < 2; $r++): foreach ($marquee as $m): ?><span><?= e($m) ?></span><?php endforeach; endfor; ?>
    </div>
  </div>

  <section class="section problem">
    <div class="wrap">
      <p class="kicker reveal"><?= icon('phone-missed', 16) ?>Le problème</p>
      <h2 class="reveal">Un appel manqué, c'est un client qui appelle <span class="hl">votre concurrent.</span></h2>
      <p class="lead reveal">Les mains dans le béton, sous une voiture ou sur un toit : vous ne pouvez pas décrocher. Et presque personne ne laisse de message sur un répondeur.</p>
      <div class="stats">
        <div class="stat reveal"><strong class="hl">24/7</strong><p>L'assistant répond le soir, le week-end et pendant vos chantiers.</p></div>
        <div class="stat reveal"><strong>1</strong><p>seul chantier récupéré rembourse souvent toute une année d'abonnement.</p></div>
        <div class="stat reveal"><strong>0</strong><p>application à installer. Votre téléphone marche exactement comme avant.</p></div>
      </div>
    </div>
  </section>

  <section class="section" id="fonctionnement">
    <div class="wrap">
      <p class="kicker reveal"><?= icon('zap', 16) ?>Comment ça marche</p>
      <h2 class="reveal">En place en 3 étapes.</h2>
      <div class="steps">
        <div class="step reveal">
          <div class="step-num">01<span class="step-ico"><?= icon('phone-forwarded', 24) ?></span></div>
          <h3>Vous ne décrochez pas</h3>
          <p>Un renvoi « si je ne réponds pas » envoie l'appel vers votre assistant. Quand vous décrochez, rien ne change.</p>
        </div>
        <div class="step reveal">
          <div class="step-num">02<span class="step-ico"><?= icon('bot', 24) ?></span></div>
          <h3>L'assistant répond</h3>
          <p>Il accueille le client au nom de votre entreprise, comprend sa demande et note ses coordonnées.</p>
        </div>
        <div class="step reveal">
          <div class="step-num">03<span class="step-ico"><?= icon('message', 24) ?></span></div>
          <h3>Vous recevez un SMS</h3>
          <p>Nom, numéro, travaux, commune, urgence : tout est résumé. Vous rappelez quand vous voulez.</p>
        </div>
      </div>
    </div>
  </section>

  <section class="section" id="avantages">
    <div class="wrap">
      <p class="kicker reveal"><?= icon('sparkles', 16) ?>Avantages</p>
      <h2 class="reveal">Une réceptionniste qui ne prend<br>jamais de pause.</h2>
      <div class="bento">
        <div class="tile t-a reveal">
          <span class="tile-ico"><?= icon('bot', 22) ?></span>
          <h3>Elle parle au nom de votre entreprise</h3>
          <p>Configurée avec vos services, votre zone et vos habitudes. Elle pose les bonnes questions, une à la fois, comme une vraie secrétaire.</p>
          <ul class="checks">
            <li><?= icon('check', 18) ?><span>Fait répéter le numéro, chiffre par chiffre</span></li>
            <li><?= icon('check', 18) ?><span>Repère les urgences en priorité</span></li>
            <li><?= icon('check', 18) ?><span>Filtre les démarcheurs</span></li>
            <li><?= icon('check', 18) ?><span>Vouvoie, reste polie, ne s'énerve jamais</span></li>
          </ul>
          <?php if ($hasAudio): ?>
          <div class="audio"><strong>Écouter un vrai appel</strong><audio controls preload="none" src="<?= e(DEMO_AUDIO) ?>">Votre navigateur ne lit pas l'audio.</audio></div>
          <?php endif; ?>
        </div>
        <div class="tile t-b t-accent reveal">
          <span class="tile-ico"><?= icon('moon', 22) ?></span>
          <div class="big-num">24/7</div>
          <p>Le soir, le week-end, pendant les congés : plus aucun appel dans le vide.</p>
        </div>
        <div class="tile t-c reveal">
          <span class="tile-ico"><?= icon('map-pin', 22) ?></span>
          <h3>Vérifie votre zone</h3>
          <p>Elle demande le code postal et vous dit tout de suite si le chantier est dans votre rayon.</p>
        </div>
        <div class="tile t-d reveal">
          <span class="tile-ico"><?= icon('shield', 22) ?></span>
          <h3>Jamais de promesse</h3>
          <p>Aucun prix, aucune date donnés à votre place. C'est vous qui décidez, toujours.</p>
        </div>
        <div class="tile t-e reveal">
          <span class="tile-ico"><?= icon('phone', 22) ?></span>
          <h3>Votre numéro reste le même</h3>
          <p>Vos clients appellent le numéro habituel. L'assistant ne prend le relais que si vous ne décrochez pas.</p>
        </div>
      </div>
    </div>
  </section>

  <section class="section" id="tarifs">
    <div class="wrap">
      <div class="pricing-head">
        <div>
          <p class="kicker reveal"><?= icon('zap', 16) ?>Tarifs</p>
          <h2 class="reveal">Simple. Sans engagement.</h2>
        </div>
        <p class="lead reveal">Le premier mois est offert. Ensuite, vous payez au mois et vous arrêtez quand vous voulez.</p>
      </div>
      <div class="plans">
        <?php foreach ($plans as $plan): ?>
        <div class="plan reveal<?= $plan['featured'] ? ' plan-featured' : '' ?>">
          <div class="plan-top"><h3><?= e($plan['name']) ?></h3><?php if ($plan['featured']): ?><span class="badge">Populaire</span><?php endif; ?></div>
          <p class="for"><?= e($plan['for']) ?></p>
          <p class="price"><?= (int) $plan['price'] ?>€<small> /mois HTVA</small></p>
          <ul>
            <li><?= icon('check', 18) ?><span><strong><?= (int) $plan['minutes'] ?> minutes</strong> incluses (<?= e($plan['calls']) ?>)</span></li>
            <li><?= icon('check', 18) ?><span>SMS récap après chaque appel</span></li>
            <li><?= icon('check', 18) ?><span>Assistant configuré pour vous</span></li>
            <li><?= icon('check', 18) ?><span>Sans engagement</span></li>
          </ul>
          <a class="btn <?= $plan['featured'] ? 'btn-primary' : 'btn-ghost' ?> btn-full" href="/compte/inscription.php?plan=<?= e($plan['key']) ?>">Choisir <?= e($plan['name']) ?></a>
        </div>
        <?php endforeach; ?>
      </div>
      <p class="plans-note">Au-delà du forfait, l'assistant continue de répondre. Chaque minute en plus : <?= EXTRA_MINUTE ?> €.</p>
    </div>
  </section>

  <section class="section" id="faq">
    <div class="wrap faq-grid">
      <div>
        <p class="kicker reveal"><?= icon('message', 16) ?>FAQ</p>
        <h2 class="reveal">Vos questions.</h2>
        <p class="lead reveal">Une autre question ? Écrivez-nous à <a href="mailto:<?= e(CONTACT_EMAIL) ?>"><?= e(CONTACT_EMAIL) ?></a>.</p>
      </div>
      <div class="faq">
        <?php foreach ($faq as $f): ?>
        <details class="reveal"><summary><?= e($f['q']) ?></summary><p><?= e($f['a']) ?></p></details>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <section class="section" id="contact">
    <div class="wrap">
      <div class="cta">
        <div class="cta-grid">
          <div>
            <p class="kicker"><?= icon('sparkles', 16) ?>Essai gratuit</p>
            <h2>Testez-la pendant <span class="hl">1 mois.</span></h2>
            <p class="lead">Créez votre compte en 2 minutes, ou laissez votre numéro : on vous rappelle pour tout configurer avec vous.</p>
            <p><a class="btn btn-primary btn-large" href="/compte/inscription.php">Créer mon compte <?= str_replace('class="icon"', 'class="icon icon-arrow"', icon('arrow')) ?></a></p>
            <ul class="checks">
              <li><?= icon('check', 18) ?><span>On configure tout pour vous</span></li>
              <li><?= icon('check', 18) ?><span>Vous testez avant de payer quoi que ce soit</span></li>
              <li><?= icon('check', 18) ?><span>Vous arrêtez quand vous voulez</span></li>
            </ul>
          </div>

          <form class="form" method="post" action="#contact" novalidate data-form>
            <?php if ($status === '1'): ?>
              <div class="alert alert-success" role="status"><?= icon('check') ?><span>Merci, votre demande est bien envoyée. On vous rappelle très vite.</span></div>
            <?php endif; ?>
            <?php if (!empty($errors['global'])): ?>
              <div class="alert alert-error" role="alert"><?= icon('alert') ?><span><?= e($errors['global']) ?></span></div>
            <?php elseif ($errors): ?>
              <div class="alert alert-error" role="alert"><?= icon('alert') ?><span>Certains champs sont à corriger.</span></div>
            <?php endif; ?>

            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf'] ?? '') ?>">
            <div class="hp" aria-hidden="true"><label for="site_web">Ne pas remplir</label><input type="text" id="site_web" name="site_web" tabindex="-1" autocomplete="off"></div>

            <div class="row-2">
              <div class="field">
                <label for="nom">Votre nom</label>
                <input id="nom" name="nom" type="text" autocomplete="name" required value="<?= e($form['nom']) ?>"<?= isset($errors['nom']) ? ' aria-invalid="true" aria-describedby="err-nom"' : '' ?>>
                <?php if (isset($errors['nom'])): ?><p class="field-error" id="err-nom"><?= icon('alert', 16) ?><?= e($errors['nom']) ?></p><?php endif; ?>
              </div>
              <div class="field">
                <label for="entreprise">Votre entreprise</label>
                <input id="entreprise" name="entreprise" type="text" autocomplete="organization" required value="<?= e($form['entreprise']) ?>"<?= isset($errors['entreprise']) ? ' aria-invalid="true" aria-describedby="err-entreprise"' : '' ?>>
                <?php if (isset($errors['entreprise'])): ?><p class="field-error" id="err-entreprise"><?= icon('alert', 16) ?><?= e($errors['entreprise']) ?></p><?php endif; ?>
              </div>
            </div>
            <div class="row-2">
              <div class="field">
                <label for="metier">Votre métier</label>
                <select id="metier" name="metier" required<?= isset($errors['metier']) ? ' aria-invalid="true" aria-describedby="err-metier"' : '' ?>>
                  <option value="">Choisir…</option>
                  <?php foreach ($metiers as $m): ?>
                  <option<?= $form['metier'] === $m ? ' selected' : '' ?>><?= e($m) ?></option>
                  <?php endforeach; ?>
                </select>
                <?php if (isset($errors['metier'])): ?><p class="field-error" id="err-metier"><?= icon('alert', 16) ?><?= e($errors['metier']) ?></p><?php endif; ?>
              </div>
              <div class="field">
                <label for="telephone">Votre téléphone</label>
                <input id="telephone" name="telephone" type="tel" autocomplete="tel" inputmode="tel" placeholder="0477 12 34 56" required value="<?= e($form['telephone']) ?>"<?= isset($errors['telephone']) ? ' aria-invalid="true" aria-describedby="err-telephone"' : '' ?>>
                <?php if (isset($errors['telephone'])): ?><p class="field-error" id="err-telephone"><?= icon('alert', 16) ?><?= e($errors['telephone']) ?></p><?php endif; ?>
              </div>
            </div>
            <div class="field">
              <label for="message">Un détail à nous dire ? <span class="opt">(facultatif)</span></label>
              <textarea id="message" name="message" maxlength="2000"<?= isset($errors['message']) ? ' aria-invalid="true" aria-describedby="err-message"' : '' ?>><?= e($form['message']) ?></textarea>
              <?php if (isset($errors['message'])): ?><p class="field-error" id="err-message"><?= icon('alert', 16) ?><?= e($errors['message']) ?></p><?php endif; ?>
            </div>
            <button class="btn btn-primary btn-large btn-full" type="submit"><span class="spinner" aria-hidden="true"></span><span class="btn-label">Être rappelé</span></button>
            <p class="form-note">Vos coordonnées servent uniquement à vous rappeler. Elles ne sont ni revendues ni utilisées pour autre chose.</p>
          </form>
        </div>
      </div>
    </div>
  </section>

</main>

<footer class="footer">
  <div class="wrap">
    <div class="footer-inner">
      <span class="logo"><span class="logo-mark"><?= icon('phone', 18) ?></span><?= e(BRAND) ?></span>
      <span>Contact : <a href="mailto:<?= e(CONTACT_EMAIL) ?>"><?= e(CONTACT_EMAIL) ?></a></span>
      <span>© <?= date('Y') ?> <?= e(BRAND) ?></span>
    </div>
  </div>
</footer>

<script>
(function () {
  var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  /* Menu mobile */
  var header = document.querySelector('.header');
  var toggle = document.querySelector('.nav-toggle');
  function closeMenu() { header.classList.remove('nav-open'); toggle.setAttribute('aria-expanded', 'false'); toggle.setAttribute('aria-label', 'Ouvrir le menu'); }
  toggle.addEventListener('click', function () {
    var open = header.classList.toggle('nav-open');
    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    toggle.setAttribute('aria-label', open ? 'Fermer le menu' : 'Ouvrir le menu');
  });
  document.querySelectorAll('.nav a').forEach(function (a) { a.addEventListener('click', closeMenu); });
  document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') closeMenu(); });

  /* Apparition au scroll */
  var items = document.querySelectorAll('.reveal');
  if (reduce || !('IntersectionObserver' in window)) {
    items.forEach(function (el) { el.classList.add('in'); });
  } else {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) { if (en.isIntersecting) { en.target.classList.add('in'); io.unobserve(en.target); } });
    }, { rootMargin: '0px 0px -10% 0px' });
    items.forEach(function (el) { io.observe(el); });
  }

  /* Animation de l'appel */
  var call = document.querySelector('[data-call]');
  if (call) {
    var lines = call.querySelectorAll('.line');
    var sms = call.querySelector('[data-sms]');
    var label = call.querySelector('[data-status-text]');
    var states = { ring: 'Ça sonne…', missed: 'Pas de réponse', ai: 'L’IA répond', done: 'L’IA a répondu' };
    function set(state) { call.setAttribute('data-state', state); label.textContent = states[state]; }
    function showAll() { lines.forEach(function (l) { l.classList.add('on'); }); sms.classList.add('on'); set('done'); }
    function run() {
      lines.forEach(function (l) { l.classList.remove('on'); });
      sms.classList.remove('on');
      set('ring');
      var t = 0, step = function (fn, d) { t += d; setTimeout(fn, t); };
      step(function () { set('missed'); }, 1800);
      step(function () { set('ai'); }, 1200);
      lines.forEach(function (l) { step(function () { l.classList.add('on'); }, 1400); });
      step(function () { set('done'); }, 1200);
      step(function () { sms.classList.add('on'); }, 500);
      step(run, 6000);
    }
    if (reduce) { showAll(); } else { run(); }
  }

  /* Formule choisie : pré-remplie dans le message */
  document.querySelectorAll('[data-plan]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var msg = document.getElementById('message');
      if (msg && !msg.value) msg.value = 'Formule qui m’intéresse : ' + btn.getAttribute('data-plan');
    });
  });

  /* Bouton en cours d'envoi */
  var form = document.querySelector('[data-form]');
  if (form) form.addEventListener('submit', function () {
    var b = form.querySelector('button[type="submit"]');
    b.disabled = true; b.classList.add('is-loading');
    b.querySelector('.btn-label').textContent = 'Envoi en cours…';
  });
})();
</script>
</body>
</html>
