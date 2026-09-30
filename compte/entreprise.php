<?php
declare(strict_types=1);
require __DIR__ . '/../lib/bootstrap.php';
$user = require_login();
$b = business_for((int) $user['id']);
$sub = subscription_for((int) $user['id']);

$fields = ['company', 'trade', 'services', 'zone', 'hours', 'extra', 'owner_mobile', 'owner_email'];
$v = [];
foreach ($fields as $f) {
    $v[$f] = (string) ($b[$f] ?? '');
}
$v['owner_mobile'] = format_phone($v['owner_mobile']);
$errors = [];

if (is_post()) {
    require_csrf();
    foreach ($fields as $f) {
        $v[$f] = post($f);
    }
    if ($v['company'] === '')  { $errors['company'] = 'Indiquez le nom de votre entreprise.'; }
    if ($v['trade'] === '')    { $errors['trade'] = 'Indiquez votre métier.'; }
    if ($v['services'] === '') { $errors['services'] = 'Décrivez au moins vos principaux services.'; }
    $mobile = '';
    if ($v['owner_mobile'] !== '') {
        $mobile = normalize_phone($v['owner_mobile']);
        if ($mobile === '') { $errors['owner_mobile'] = 'Numéro invalide, par exemple 0477 12 34 56.'; }
    }
    if ($v['owner_email'] !== '' && !filter_var($v['owner_email'], FILTER_VALIDATE_EMAIL)) {
        $errors['owner_email'] = 'Adresse email invalide.';
    }
    if ($v['owner_mobile'] === '' && $v['owner_email'] === '') {
        $errors['owner_mobile'] = 'Indiquez au moins un GSM ou un email pour recevoir les demandes.';
    }
    foreach (['services' => 3000, 'zone' => 2000, 'extra' => 2000, 'hours' => 255] as $f => $max) {
        if (mb_strlen($v[$f]) > $max) { $errors[$f] = "Texte trop long ($max caractères maximum)."; }
    }

    if (!$errors) {
        $wasComplete = !business_missing($b);
        q('UPDATE businesses SET company = ?, trade = ?, services = ?, zone = ?, hours = ?, extra = ?, owner_mobile = ?, owner_email = ? WHERE id = ?', [
            $v['company'], $v['trade'], $v['services'], $v['zone'], $v['hours'], $v['extra'], $mobile, mb_strtolower($v['owner_email']), $b['id'],
        ]);
        $b = business_for((int) $user['id']);

        if ($b['status'] === 'incomplete' && subscription_is_live($sub)) {
            q('UPDATE businesses SET status = ? WHERE id = ?', ['pending', $b['id']]);
        }
        if (!$wasComplete && $b['status'] !== 'active') {
            send_mail(CONTACT_EMAIL, 'Fiche complétée : ' . $b['company'], "La fiche de {$b['company']} est prête. Activation : " . url('admin/client.php?id=' . $b['id']));
        }
        if ($b['status'] === 'active') {
            try {
                update_agent($b);
                flash('success', 'Enregistré. Votre assistant utilise déjà ces nouvelles informations.');
            } catch (Throwable $e) {
                error_log('Mise à jour agent : ' . $e->getMessage());
                flash('success', 'Enregistré. Votre assistant sera mis à jour dans les prochaines heures.');
                send_mail(CONTACT_EMAIL, 'Agent à mettre à jour : ' . $b['company'], $e->getMessage());
            }
        } else {
            flash('success', 'Enregistré. Merci, on s\'occupe de la mise en service.');
        }
        redirect('/compte/entreprise.php');
    }
}

app_header('Mon entreprise', 'entreprise', $user);
?>
<div class="page-head">
  <div><h1>Mon entreprise</h1><p>Ces informations apprennent à votre assistant ce qu'il doit dire au téléphone.</p></div>
</div>
<?php if ($errors): ?>
<div class="alert alert-error" role="alert"><?= icon('alert') ?><span>Certains champs sont à corriger.</span></div>
<?php endif; ?>
<form method="post" novalidate data-loading class="grid grid-2" style="align-items:start">
  <?= csrf_field() ?>
  <section class="card">
    <h2>Votre activité</h2>
    <?= field('company', 'Nom de l\'entreprise', $v['company'], $errors, ['required' => true, 'autocomplete' => 'organization', 'help' => 'L\'assistant décroche avec : « Bonjour, vous êtes bien chez… »']) ?>
    <?= field('trade', 'Métier', $v['trade'], $errors, ['required' => true, 'placeholder' => 'Rénovation, plomberie, garage…']) ?>
    <?= field('services', 'Vos services', $v['services'], $errors, ['type' => 'textarea', 'rows' => 6, 'required' => true, 'placeholder' => "Rénovation de salle de bain\nCarrelage intérieur et extérieur\nPose de parquet", 'help' => 'Un service par ligne. L\'assistant s\'en sert pour répondre « oui, on fait ça ».']) ?>
    <?= field('zone', 'Zone d\'intervention', $v['zone'], $errors, ['type' => 'textarea', 'rows' => 4, 'optional' => true, 'placeholder' => "20 km autour de Wavre : 1300 Wavre, 1325 Chaumont-Gistoux, 1390 Grez-Doiceau…", 'help' => 'Mettez les codes postaux : l\'assistant les comprend mieux que les noms de communes.']) ?>
  </section>
  <div class="stack">
    <section class="card">
      <h2>Où recevoir les demandes</h2>
      <?= field('owner_mobile', 'GSM', $v['owner_mobile'], $errors, ['type' => 'tel', 'inputmode' => 'tel', 'autocomplete' => 'tel', 'placeholder' => '0477 12 34 56', 'help' => 'Un SMS après chaque appel.']) ?>
      <?= field('owner_email', 'Email', $v['owner_email'], $errors, ['type' => 'email', 'autocomplete' => 'email', 'help' => 'Le résumé complet de chaque appel.']) ?>
    </section>
    <section class="card">
      <h2>Détails</h2>
      <?= field('hours', 'Horaires', $v['hours'], $errors, ['optional' => true, 'placeholder' => 'Lundi au vendredi, 7h30 – 17h']) ?>
      <?= field('extra', 'Consignes pour l\'assistant', $v['extra'], $errors, ['type' => 'textarea', 'rows' => 4, 'optional' => true, 'placeholder' => 'Ex. : on ne fait pas de petits dépannages de moins de 2 heures.']) ?>
    </section>
    <button class="btn btn-primary btn-full" type="submit"><span class="spinner" aria-hidden="true"></span>Enregistrer</button>
  </div>
</form>
<?php app_footer();
