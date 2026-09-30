<?php
declare(strict_types=1);
require __DIR__ . '/../lib/bootstrap.php';
$user = require_login();
$sub = subscription_for((int) $user['id']);
$live = subscription_is_live($sub);

if (is_post()) {
    require_csrf();
    try {
        if (($_POST['action'] ?? '') === 'portal' && $sub && DEMO_MODE) {
            flash('error', 'Mode démo : le portail Stripe (carte, factures, résiliation) n\'est disponible qu\'avec de vraies clés Stripe.');
            redirect('/compte/abonnement.php');
        }
        if (($_POST['action'] ?? '') === 'portal' && $sub) {
            redirect(open_portal($user));
        }
        $plan = (string) ($_POST['plan'] ?? '');
        if (!$live && isset(PLANS[$plan])) {
            redirect(start_checkout($user, $plan));
        }
    } catch (Throwable $e) {
        error_log('Paiement : ' . $e->getMessage());
        flash('error', 'Le paiement n\'a pas pu démarrer. Réessayez dans un instant, ou écrivez-nous à ' . CONTACT_EMAIL . '.');
    }
    redirect('/compte/abonnement.php');
}

if (($_GET['paiement'] ?? '') === 'annule') {
    flash('error', 'Paiement annulé. Vous pouvez reprendre quand vous voulez.');
    redirect('/compte/abonnement.php');
}

$chosen = $_GET['plan'] ?? ($_SESSION['chosen_plan'] ?? 'pro');
$statusLabels = [
    'trialing' => ['Essai gratuit', 'badge-on'], 'active' => ['Actif', 'badge-on'],
    'past_due' => ['Paiement en retard', 'badge-bad'], 'unpaid' => ['Impayé', 'badge-bad'],
    'canceled' => ['Résilié', 'badge-off'], 'incomplete' => ['Paiement incomplet', 'badge-wait'],
    'incomplete_expired' => ['Paiement expiré', 'badge-off'], 'paused' => ['En pause', 'badge-off'],
];

app_header('Abonnement', 'abonnement', $user);
?>
<div class="page-head">
  <div><h1>Abonnement</h1><p><?= $live ? 'Gérez votre formule, votre carte et vos factures.' : 'Choisissez votre formule. Le premier mois est offert.' ?></p></div>
</div>

<?php if ($live): $p = PLANS[$sub['plan']] ?? null; [$label, $cls] = $statusLabels[$sub['status']] ?? [$sub['status'], 'badge-off']; ?>
  <?php if ($sub['status'] === 'past_due'): ?>
  <div class="alert alert-error" role="alert"><?= icon('alert') ?><span>Le dernier paiement n'est pas passé. Mettez votre carte à jour pour que votre assistant continue de répondre.</span></div>
  <?php endif; ?>
  <div class="grid grid-2">
    <div class="card">
      <div class="card-title"><?= icon('card', 18) ?>Votre formule</div>
      <p class="big"><?= e($p['name'] ?? '—') ?> <small><?= (int) ($p['price'] ?? 0) ?> €/mois HTVA</small></p>
      <p><span class="badge <?= $cls ?>"><?= e($label) ?></span></p>
      <p class="muted"><?= (int) ($p['minutes'] ?? 0) ?> minutes incluses par mois. Au-delà : <?= EXTRA_MINUTE_PRICE ?> € la minute.</p>
      <?php if ($sub['status'] === 'trialing' && $sub['period_end']): ?>
        <p>Essai gratuit jusqu'au <strong><?= e(fr_date($sub['period_end'])) ?></strong>. Aucun paiement avant cette date.</p>
      <?php elseif ($sub['cancel_at_period_end']): ?>
        <p>Résiliation demandée : le service s'arrête le <strong><?= e(fr_date($sub['period_end'])) ?></strong>.</p>
      <?php elseif ($sub['period_end']): ?>
        <p>Prochain renouvellement : <strong><?= e(fr_date($sub['period_end'])) ?></strong>.</p>
      <?php endif; ?>
    </div>
    <div class="card">
      <div class="card-title"><?= icon('zap', 18) ?>Gérer</div>
      <p>Changer de formule, mettre à jour votre carte, télécharger vos factures ou résilier : tout se fait sur la page sécurisée de notre prestataire de paiement, Stripe.</p>
      <form method="post" data-loading>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="portal">
        <button class="btn btn-primary" type="submit"><span class="spinner" aria-hidden="true"></span>Gérer mon abonnement <?= icon('arrow', 18) ?></button>
      </form>
    </div>
  </div>
<?php else: ?>
  <?php if ($sub && in_array($sub['status'], ['canceled', 'unpaid', 'incomplete_expired'], true)): ?>
  <div class="alert alert-info" role="status"><?= icon('alert') ?><span>Votre abonnement précédent est terminé. Choisissez une formule pour réactiver votre assistant.</span></div>
  <?php endif; ?>
  <div class="plans">
    <?php foreach (PLANS as $key => $p): ?>
    <div class="plan<?= $key === $chosen ? ' current' : '' ?>">
      <h3><?= e($p['name']) ?></h3>
      <p class="muted" style="margin:8px 0 0"><?= e($p['for']) ?></p>
      <p class="price"><?= (int) $p['price'] ?>€<small> /mois HTVA</small></p>
      <ul>
        <li><?= icon('check', 18) ?><span><strong><?= (int) $p['minutes'] ?> minutes</strong> incluses par mois</span></li>
        <li><?= icon('check', 18) ?><span>SMS récap après chaque appel</span></li>
        <li><?= icon('check', 18) ?><span>Minutes en plus : <?= EXTRA_MINUTE_PRICE ?> €</span></li>
        <li><?= icon('check', 18) ?><span>Sans engagement</span></li>
      </ul>
      <form method="post" data-loading>
        <?= csrf_field() ?>
        <input type="hidden" name="plan" value="<?= e($key) ?>">
        <button class="btn <?= $key === $chosen ? 'btn-primary' : 'btn-ghost' ?> btn-full" type="submit"><span class="spinner" aria-hidden="true"></span><?= $user['had_trial'] ? 'Choisir ' : 'Essayer 1 mois gratuit' ?><?= $user['had_trial'] ? e($p['name']) : '' ?></button>
      </form>
    </div>
    <?php endforeach; ?>
  </div>
  <p class="muted section-gap">Paiement sécurisé par Stripe (carte, Bancontact selon votre réglage Stripe). <?= $user['had_trial'] ? '' : 'Votre carte est enregistrée mais rien n\'est prélevé pendant le mois d\'essai. ' ?>Résiliable à tout moment.</p>
<?php endif; ?>
<?php app_footer();
