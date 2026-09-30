<?php
declare(strict_types=1);
require __DIR__ . '/../lib/bootstrap.php';
start_session();

// Formule choisie sur la page d'accueil (?plan=pro), gardée pour après l'inscription
if (isset($_GET['plan']) && isset(PLANS[$_GET['plan']])) {
    $_SESSION['chosen_plan'] = $_GET['plan'];
}
$plan = $_SESSION['chosen_plan'] ?? 'pro';

if (current_user()) {
    redirect('/compte/abonnement.php');
}

$v = ['name' => '', 'company' => '', 'email' => '', 'phone' => ''];
$errors = [];

if (is_post()) {
    require_csrf();
    foreach ($v as $k => $_) {
        $v[$k] = post($k);
    }
    $password = (string) ($_POST['password'] ?? '');
    $email = mb_strtolower($v['email']);

    if ($v['name'] === '')    { $errors['name'] = 'Indiquez votre nom.'; }
    if ($v['company'] === '') { $errors['company'] = 'Indiquez le nom de votre entreprise.'; }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { $errors['email'] = 'Adresse email invalide.'; }
    $phone = normalize_phone($v['phone']);
    if ($phone === '') { $errors['phone'] = 'Numéro invalide, par exemple 0477 12 34 56.'; }
    if (mb_strlen($password) < 8) { $errors['password'] = '8 caractères minimum.'; }
    if (!isset($errors['email']) && q('SELECT id FROM users WHERE email = ?', [$email])->fetch()) {
        $errors['email'] = 'Un compte existe déjà avec cet email. Connectez-vous plutôt.';
    }

    if (!$errors) {
        db()->beginTransaction();
        q('INSERT INTO users (email, password_hash, name, phone, is_admin) VALUES (?, ?, ?, ?, ?)', [
            $email, password_hash($password, PASSWORD_DEFAULT), $v['name'], $phone,
            strcasecmp($email, ADMIN_EMAIL) === 0 ? 1 : 0,
        ]);
        $uid = (int) db()->lastInsertId();
        q('INSERT INTO businesses (user_id, company, owner_mobile, owner_email) VALUES (?, ?, ?, ?)', [$uid, $v['company'], $phone, $email]);
        db()->commit();

        login_user($uid);
        send_mail(CONTACT_EMAIL, 'Nouveau compte : ' . $v['company'], "{$v['name']} ({$email}, {$phone}) vient de créer un compte pour {$v['company']}.");
        redirect('/compte/abonnement.php?plan=' . urlencode($plan));
    }
}

auth_header('Créer un compte');
$p = PLANS[$plan];
?>
<h1>Créer votre compte</h1>
<p class="sub">1 mois offert, sans engagement. Vous choisirez votre moyen de paiement à l'étape suivante.</p>
<div class="plan-chip">
  <span>Formule <strong><?= e($p['name']) ?></strong> · <?= (int) $p['minutes'] ?> min/mois</span>
  <span><strong><?= (int) $p['price'] ?> €</strong><span class="muted">/mois</span></span>
</div>
<form method="post" novalidate data-loading>
  <?= csrf_field() ?>
  <?= field('name', 'Votre nom', $v['name'], $errors, ['autocomplete' => 'name', 'required' => true]) ?>
  <?= field('company', 'Votre entreprise', $v['company'], $errors, ['autocomplete' => 'organization', 'required' => true]) ?>
  <?= field('email', 'Email', $v['email'], $errors, ['type' => 'email', 'autocomplete' => 'email', 'required' => true]) ?>
  <?= field('phone', 'GSM', $v['phone'], $errors, ['type' => 'tel', 'autocomplete' => 'tel', 'inputmode' => 'tel', 'placeholder' => '0477 12 34 56', 'required' => true, 'help' => 'C\'est là que vous recevrez les SMS de vos appels manqués.']) ?>
  <?= field('password', 'Mot de passe', '', $errors, ['type' => 'password', 'autocomplete' => 'new-password', 'minlength' => 8, 'required' => true, 'help' => '8 caractères minimum.']) ?>
  <button class="btn btn-primary btn-full" type="submit"><span class="spinner" aria-hidden="true"></span>Créer mon compte</button>
</form>
<p class="auth-links">Déjà un compte ? <a href="/compte/connexion.php">Se connecter</a></p>
<?php auth_footer();
