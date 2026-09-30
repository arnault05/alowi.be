<?php
declare(strict_types=1);
require __DIR__ . '/../lib/bootstrap.php';
$user = require_login();
$b = business_for((int) $user['id']);
$sub = subscription_for((int) $user['id']);
$live = subscription_is_live($sub);

if (($_GET['paiement'] ?? '') === 'ok') {
    flash('success', 'Merci ! Votre abonnement est enregistré. Il reste à compléter la fiche de votre entreprise.');
    redirect('/compte/');
}

$included = plan_minutes($sub['plan'] ?? null);
$used = period_usage((int) $b['id'], $sub);
$extra = (int) q('SELECT COALESCE(SUM(extra_minutes),0) FROM calls WHERE business_id = ? AND started_at >= ?',
    [$b['id'], $sub['period_start'] ?? date('Y-m-01')])->fetchColumn();
$pct = $included > 0 ? min(100, (int) round($used / $included * 100)) : 0;
$meterClass = $used >= $included && $included > 0 ? 'over' : ($pct >= 80 ? 'warn' : '');
$calls = q('SELECT * FROM calls WHERE business_id = ? ORDER BY started_at DESC LIMIT 5', [$b['id']])->fetchAll();
$callCount = (int) q('SELECT COUNT(*) FROM calls WHERE business_id = ?', [$b['id']])->fetchColumn();

$missing = business_missing($b);
$steps = [
    ['Choisir votre formule', 'Le premier mois est offert.', $live, '/compte/abonnement.php', 'Choisir'],
    ['Compléter votre fiche', 'Vos services et votre zone : c\'est ce que votre assistant saura dire.', !$missing, '/compte/entreprise.php', 'Compléter'],
    ['Mise en service', 'On prépare votre numéro et votre assistant, en général sous 48 heures. Vous recevez un email quand c\'est prêt.', $b['status'] === 'active', null, null],
    ['Activer le renvoi d\'appel', 'Un code à taper sur votre téléphone, 1 minute.', $callCount > 0, '/compte/telephone.php', 'Voir comment faire'],
];
$allDone = $live && !$missing && $b['status'] === 'active' && $callCount > 0;

$agentBadge = [
    'active' => ['Votre assistant répond', 'badge-on'],
    'pending' => ['Mise en service en cours', 'badge-wait'],
    'paused' => ['En pause', 'badge-off'],
    'incomplete' => ['Pas encore actif', 'badge-off'],
][$b['status']];

app_header('Tableau de bord', 'dashboard', $user);
?>
<div class="page-head">
  <div><h1>Bonjour <?= e(explode(' ', trim($user['name']))[0]) ?></h1><p><?= e($b['company'] ?: 'Votre entreprise') ?></p></div>
  <span class="badge <?= $agentBadge[1] ?>"><?= e($agentBadge[0]) ?></span>
</div>

<?php if ($sub && $sub['status'] === 'past_due'): ?>
<div class="alert alert-error" role="alert"><?= icon('alert') ?><span>Votre dernier paiement n'est pas passé. <a href="/compte/abonnement.php" style="color:inherit">Mettez votre carte à jour</a> pour que votre assistant continue de répondre.</span></div>
<?php endif; ?>

<?php if (!$allDone): ?>
<section class="card" aria-labelledby="demarrage">
  <h2 id="demarrage">Mise en route</h2>
  <ol class="steps">
    <?php foreach ($steps as $i => [$title, $text, $done, $href, $cta]): ?>
    <li class="<?= $done ? 'done' : '' ?>">
      <span class="n"><?= $done ? icon('check', 16) : $i + 1 ?></span>
      <div>
        <strong><?= e($title) ?></strong>
        <p><?= e($text) ?></p>
        <?php if (!$done && $href): ?><a class="btn btn-sm btn-ghost" href="<?= e($href) ?>"><?= e($cta) ?></a><?php endif; ?>
      </div>
    </li>
    <?php endforeach; ?>
  </ol>
</section>
<?php endif; ?>

<div class="grid grid-3 section-gap">
  <section class="card">
    <div class="card-title"><?= icon('clock', 18) ?>Minutes ce mois-ci</div>
    <?php if ($included > 0): ?>
      <p class="big"><?= $used ?> <small>/ <?= $included ?> min</small></p>
      <div class="meter <?= $meterClass ?>" role="progressbar" aria-valuemin="0" aria-valuemax="<?= $included ?>" aria-valuenow="<?= min($used, $included) ?>" aria-label="Minutes utilisées"><span style="width:<?= $pct ?>%"></span></div>
      <div class="meter-legend"><span><?= $pct ?> % utilisé</span><span><?= $sub['period_end'] ? 'Remise à zéro le ' . e(fr_date($sub['period_end'])) : '' ?></span></div>
      <?php if ($extra > 0): ?>
        <p class="section-gap" style="margin-bottom:0"><strong><?= $extra ?> min en plus</strong> <span class="muted">≈ <?= number_format($extra * (float) str_replace(',', '.', EXTRA_MINUTE_PRICE), 2, ',', ' ') ?> € HTVA sur la prochaine facture</span></p>
      <?php endif; ?>
    <?php else: ?>
      <p class="muted">Vos minutes s'afficheront ici dès que votre abonnement sera actif.</p>
    <?php endif; ?>
  </section>
  <section class="card">
    <div class="card-title"><?= icon('list', 18) ?>Appels pris</div>
    <p class="big"><?= $callCount ?></p>
    <p class="muted">depuis le début. Chaque appel vous est aussi envoyé par <?= sms_enabled() ? 'SMS et ' : '' ?>email.</p>
  </section>
  <section class="card">
    <div class="card-title"><?= icon('phone', 18) ?>Numéro de votre assistant</div>
    <?php if ($b['ai_number']): ?>
      <p class="big" style="font-size:28px"><?= e(format_phone($b['ai_number'])) ?></p>
      <p class="muted">C'est vers ce numéro que votre téléphone renvoie les appels manqués.</p>
      <a class="btn btn-sm btn-ghost" href="/compte/telephone.php">Configurer le renvoi</a>
    <?php else: ?>
      <p class="muted">Il vous sera attribué à la mise en service.</p>
    <?php endif; ?>
  </section>
</div>

<section class="section-gap" aria-labelledby="derniers">
  <div class="page-head" style="margin-bottom:16px"><h2 id="derniers" style="margin:0">Derniers appels</h2><?php if ($callCount > 5): ?><a href="/compte/appels.php">Tout voir</a><?php endif; ?></div>
  <?php if ($calls): ?>
    <div class="calls"><?php foreach ($calls as $c) { echo render_call($c); } ?></div>
  <?php else: ?>
    <div class="empty"><?= icon('phone', 28) ?><strong>Aucun appel pour l'instant</strong>Dès que votre assistant aura répondu à un appel, il apparaîtra ici.</div>
  <?php endif; ?>
</section>
<?php app_footer();
