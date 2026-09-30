<?php
declare(strict_types=1);
require __DIR__ . '/../lib/bootstrap.php';
$admin = require_admin();

$id = (int) ($_GET['id'] ?? 0);
$b = q('SELECT * FROM businesses WHERE id = ?', [$id])->fetch();
if (!$b) {
    http_response_code(404);
    exit('Client introuvable.');
}
$client = q('SELECT * FROM users WHERE id = ?', [$b['user_id']])->fetch();
$sub = subscription_for((int) $b['user_id']);
$self = '/admin/client.php?id=' . $id;
$errors = [];
$number = $b['ai_number'] ? format_phone($b['ai_number']) : '';

if (is_post()) {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');
    try {
        switch ($action) {
            case 'activate':
                $number = post('ai_number');
                $e164 = normalize_phone($number);
                if ($err = agent_number_error($b, $client, $e164)) {
                    $errors['ai_number'] = $err;
                    break;
                }
                if ($missing = business_missing($b)) {
                    flash('error', 'Fiche incomplète : il manque ' . implode(', ', $missing) . '.');
                    redirect($self);
                }
                activate_agent($b, $e164);
                send_mail($b['owner_email'] ?: $client['email'], 'Votre assistant est prêt',
                    "Bonjour {$client['name']},\n\nVotre assistant est en service. Il reste une étape de 1 minute : activer le renvoi d'appel sur votre téléphone.\n"
                    . "Les codes à taper sont ici : " . url('compte/telephone.php') . "\n\nÀ très vite,\n" . BRAND);
                flash('success', 'Agent créé et numéro branché. Le client a reçu un email.');
                redirect($self);

            case 'change_number':
                $number = post('new_number');
                $e164 = normalize_phone($number);
                if ($err = agent_number_error($b, $client, $e164)) {
                    $errors['new_number'] = $err;
                    break;
                }
                if ($e164 === $b['ai_number']) {
                    flash('success', 'C\'est déjà ce numéro.');
                    redirect($self);
                }
                change_agent_number($b, $e164);
                send_mail($b['owner_email'] ?: $client['email'], 'Votre assistant a un nouveau numéro',
                    "Bonjour {$client['name']},\n\nLe numéro de votre assistant a changé : " . format_phone($e164) . ".\n"
                    . "Pour que vos appels manqués continuent d'arriver chez lui, refaites le renvoi d'appel avec les nouveaux codes :\n"
                    . url('compte/telephone.php') . "\n\n" . BRAND);
                flash('success', 'Numéro changé. Le client a reçu un email pour refaire son renvoi d\'appel.');
                redirect($self);

            case 'update':
                update_agent($b);
                flash('success', 'Agent mis à jour avec la fiche actuelle.');
                redirect($self);

            case 'pause':
                pause_agent($b);
                flash('success', 'Agent en pause : le numéro ne répond plus.');
                redirect($self);

            case 'resume':
                resume_agent($b);
                flash('success', 'Agent réactivé.');
                redirect($self);

            case 'simulate':
                if (!DEMO_MODE || $b['status'] !== 'active') {
                    break;
                }
                record_call_report($b, demo_call_report($b));
                flash('success', 'Appel simulé : il apparaît dans l\'espace du client, avec le SMS et l\'email (voir en bas de page).');
                redirect($self);
        }
    } catch (Throwable $e) {
        error_log('Admin ' . $action . ' : ' . $e->getMessage());
        flash('error', $e->getMessage());
        redirect($self);
    }
}

$calls = q('SELECT * FROM calls WHERE business_id = ? ORDER BY started_at DESC LIMIT 10', [$id])->fetchAll();
$inc = plan_minutes($sub['plan'] ?? null);
$used = period_usage($id, $sub);
$missing = business_missing($b);

app_header($b['company'] ?: 'Client', 'admin', $admin);
?>
<div class="page-head">
  <div><h1><?= e($b['company'] ?: '(sans nom)') ?></h1><p><?= e($client['name']) ?> · <a href="mailto:<?= e($client['email']) ?>"><?= e($client['email']) ?></a> · <a href="tel:<?= e($client['phone']) ?>"><?= e(format_phone($client['phone'])) ?></a></p></div>
  <a class="btn btn-sm btn-ghost" href="/admin/">Retour à la liste</a>
</div>

<div class="grid grid-2" style="align-items:start">
  <div class="stack">
    <section class="card">
      <h2>Mise en service</h2>
      <?php if ($b['status'] === 'active' || $b['status'] === 'paused'): ?>
        <p>Numéro de l'agent : <strong><?= e(format_phone($b['ai_number'])) ?></strong>
          <span class="badge <?= $b['status'] === 'active' ? 'badge-on' : 'badge-off' ?>" style="margin-left:8px"><?= $b['status'] === 'active' ? 'Répond aux appels' : 'En pause' ?></span></p>
        <p class="muted">Assistant Vapi : <?= e($b['vapi_assistant_id']) ?></p>
        <div class="actions">
          <form method="post" data-loading><?= csrf_field() ?><input type="hidden" name="action" value="update"><button class="btn btn-sm btn-primary" type="submit"><span class="spinner" aria-hidden="true"></span>Mettre à jour l'agent</button></form>
          <?php if (DEMO_MODE && $b['status'] === 'active'): ?>
          <form method="post" data-loading><?= csrf_field() ?><input type="hidden" name="action" value="simulate"><button class="btn btn-sm btn-ghost" type="submit"><span class="spinner" aria-hidden="true"></span>Simuler un appel</button></form>
          <?php endif; ?>
          <?php if ($b['status'] === 'active'): ?>
          <form method="post" data-loading><?= csrf_field() ?><input type="hidden" name="action" value="pause"><button class="btn btn-sm btn-danger" type="submit"><span class="spinner" aria-hidden="true"></span>Mettre en pause</button></form>
          <?php else: ?>
          <form method="post" data-loading><?= csrf_field() ?><input type="hidden" name="action" value="resume"><button class="btn btn-sm btn-ghost" type="submit"><span class="spinner" aria-hidden="true"></span>Réactiver</button></form>
          <?php endif; ?>
        </div>
        <form method="post" novalidate data-loading class="section-gap">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="change_number">
          <?= field('new_number', 'Changer le numéro de l\'agent', $_POST['new_number'] ?? format_phone($b['ai_number']), $errors, ['type' => 'tel', 'placeholder' => '+32 2 123 45 67', 'help' => 'Le client reçoit un email : il devra refaire son renvoi d\'appel avec le nouveau numéro.']) ?>
          <button class="btn btn-sm btn-ghost" type="submit"><span class="spinner" aria-hidden="true"></span>Enregistrer le nouveau numéro</button>
        </form>
      <?php else: ?>
        <?php if (!subscription_is_live($sub)): ?>
          <div class="alert alert-warning" role="status"><?= icon('alert') ?><span>Pas encore d'abonnement actif : attends qu'il paie avant d'acheter un numéro.</span></div>
        <?php endif; ?>
        <?php if ($missing): ?>
          <div class="alert alert-warning" role="status"><?= icon('alert') ?><span>Fiche incomplète : il manque <?= e(implode(', ', $missing)) ?>.</span></div>
        <?php endif; ?>
        <ol class="steps">
          <?php if (DEMO_MODE): ?><li><span class="n">!</span><div><strong>Mode démo</strong><p>Mets n'importe quel numéro belge (ex. 02 123 45 67) : rien n'est créé chez Vapi ni Twilio.</p></div></li><?php endif; ?>
          <li><span class="n">1</span><div><strong>Acheter un numéro belge dans Twilio</strong><p>Phone Numbers › Buy a number › Belgique. Il doit être validé (dossier réglementaire) avant d'être utilisable.</p></div></li>
          <li><span class="n">2</span><div><strong>Le coller ici et activer</strong><p>Crée l'agent dans Vapi avec la fiche du client, branche le numéro et prévient le client par email.</p></div></li>
        </ol>
        <form method="post" novalidate data-loading class="section-gap">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="activate">
          <?= field('ai_number', 'Numéro Twilio de l\'agent', $number, $errors, ['type' => 'tel', 'placeholder' => '+32 2 123 45 67', 'required' => true]) ?>
          <button class="btn btn-primary" type="submit"<?= $missing ? ' disabled' : '' ?>><span class="spinner" aria-hidden="true"></span>Activer l'agent</button>
        </form>
      <?php endif; ?>
    </section>

    <section class="card">
      <h2>Abonnement</h2>
      <?php if ($sub && $sub['plan']): ?>
        <dl class="kv">
          <dt>Formule</dt><dd><?= e(PLANS[$sub['plan']]['name'] ?? $sub['plan']) ?></dd>
          <dt>État Stripe</dt><dd><?= e($sub['status']) ?><?= $sub['cancel_at_period_end'] ? ' (résiliation demandée)' : '' ?></dd>
          <dt>Période</dt><dd><?= e(fr_date($sub['period_start'])) ?> → <?= e(fr_date($sub['period_end'])) ?></dd>
          <dt>Minutes</dt><dd><?= $used ?> / <?= $inc ?></dd>
          <dt>Client Stripe</dt><dd><?= e($sub['stripe_customer_id']) ?></dd>
        </dl>
      <?php else: ?>
        <p class="muted" style="margin:0">Pas encore d'abonnement.</p>
      <?php endif; ?>
    </section>
  </div>

  <div class="stack">
    <section class="card">
      <h2>Fiche entreprise</h2>
      <dl class="kv">
        <dt>Métier</dt><dd><?= e($b['trade'] ?: '—') ?></dd>
        <dt>GSM (SMS)</dt><dd><?= e(format_phone($b['owner_mobile']) ?: '—') ?></dd>
        <dt>Email</dt><dd><?= e($b['owner_email'] ?: '—') ?></dd>
        <dt>Horaires</dt><dd><?= e($b['hours'] ?: '—') ?></dd>
      </dl>
    </section>
    <section class="card">
      <h2>Prompt généré</h2>
      <p class="muted">C'est ce que l'agent reçoit comme instructions. Il se met à jour tout seul quand le client modifie sa fiche.</p>
      <pre class="prompt"><?= e(build_prompt($b)) ?></pre>
    </section>
  </div>
</div>

<?php if (DEMO_MODE): $msgs = demo_messages(8); ?>
<section class="section-gap">
  <h2>SMS et emails envoyés (mode démo)</h2>
  <p class="muted">En mode démo, rien n'est vraiment envoyé : les messages sont écrits dans <code>demo-messages.txt</code>.</p>
  <?php if ($msgs): ?>
    <div class="calls"><?php foreach ($msgs as $msg): ?><article class="call-item"><strong><?= e($msg['title']) ?></strong><p style="white-space:pre-line"><?= e($msg['body']) ?></p></article><?php endforeach; ?></div>
  <?php else: ?>
    <div class="empty"><?= icon('clock', 28) ?><strong>Aucun message pour l'instant</strong>Ils apparaîtront ici au fil des inscriptions, activations et appels.</div>
  <?php endif; ?>
</section>
<?php endif; ?>

<section class="section-gap">
  <h2>Derniers appels</h2>
  <?php if ($calls): ?>
    <div class="calls"><?php foreach ($calls as $c) { echo render_call($c); } ?></div>
  <?php else: ?>
    <div class="empty"><?= icon('phone', 28) ?><strong>Aucun appel</strong>Les appels pris par cet agent apparaîtront ici.</div>
  <?php endif; ?>
</section>
<?php app_footer();
