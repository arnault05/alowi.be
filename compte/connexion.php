<?php
declare(strict_types=1);
require __DIR__ . '/../lib/bootstrap.php';
start_session();

if (current_user()) {
    redirect('/compte/');
}

$email = '';
$errors = [];

if (is_post()) {
    require_csrf();
    $email = mb_strtolower(post('email'));
    $password = (string) ($_POST['password'] ?? '');

    // Freine les essais de mots de passe à répétition
    $_SESSION['login_fails'] = $_SESSION['login_fails'] ?? 0;
    if ($_SESSION['login_fails'] >= 5) {
        sleep(2);
    }

    $user = q('SELECT * FROM users WHERE email = ?', [$email])->fetch();
    if ($user && password_verify($password, $user['password_hash'])) {
        $_SESSION['login_fails'] = 0;
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
        }
        $next = $_SESSION['after_login'] ?? '/compte/';
        unset($_SESSION['after_login']);
        login_user((int) $user['id']);
        redirect(str_starts_with($next, '/') && !str_starts_with($next, '//') ? $next : '/compte/');
    }
    $_SESSION['login_fails']++;
    $errors['password'] = 'Email ou mot de passe incorrect.';
}

auth_header('Connexion');
?>
<h1>Connexion</h1>
<p class="sub">Accédez à votre espace client.</p>
<form method="post" novalidate data-loading>
  <?= csrf_field() ?>
  <?= field('email', 'Email', $email, [], ['type' => 'email', 'autocomplete' => 'email', 'required' => true]) ?>
  <?= field('password', 'Mot de passe', '', $errors, ['type' => 'password', 'autocomplete' => 'current-password', 'required' => true]) ?>
  <button class="btn btn-primary btn-full" type="submit"><span class="spinner" aria-hidden="true"></span>Se connecter</button>
</form>
<p class="auth-links"><a href="/compte/oubli.php">Mot de passe oublié ?</a></p>
<p class="auth-links">Pas encore de compte ? <a href="/compte/inscription.php">Essayer gratuitement</a></p>
<?php auth_footer();
