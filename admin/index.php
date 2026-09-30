<?php
declare(strict_types=1);
require __DIR__ . '/../lib/bootstrap.php';
$user = require_admin();

$rows = q('SELECT b.*, u.name, u.email, u.phone, u.created_at AS signup,
                  s.plan, s.status AS sub_status, s.period_start,
                  (SELECT COUNT(*) FROM calls c WHERE c.business_id = b.id) AS nb_calls
           FROM businesses b
           JOIN users u ON u.id = b.user_id
           LEFT JOIN subscriptions s ON s.user_id = b.user_id
           ORDER BY (b.status = "pending") DESC, u.created_at DESC')->fetchAll();

$mrr = 0; $liveCount = 0; $toActivate = 0;
foreach ($rows as $r) {
    if (subscription_is_live(['status' => $r['sub_status']])) {
        $liveCount++;
        if ($r['sub_status'] !== 'trialing') {
            $mrr += PLANS[$r['plan']]['price'] ?? 0;
        }
    }
    if ($r['status'] === 'pending') {
        $toActivate++;
    }
}
$agentBadges = ['active' => ['Actif', 'badge-on'], 'pending' => ['À activer', 'badge-wait'], 'paused' => ['En pause', 'badge-off'], 'incomplete' => ['Incomplet', 'badge-off']];
$subBadges = ['trialing' => ['Essai', 'badge-on'], 'active' => ['Payé', 'badge-on'], 'past_due' => ['Retard', 'badge-bad'], 'canceled' => ['Résilié', 'badge-off'], 'unpaid' => ['Impayé', 'badge-bad']];

app_header('Admin', 'admin', $user);
?>
<div class="page-head"><div><h1>Admin</h1><p>Tous tes clients, et ceux qui attendent leur mise en service.</p></div></div>

<div class="grid grid-3">
  <section class="card"><div class="card-title"><?= icon('card', 18) ?>Revenu mensuel (hors essais)</div><p class="big"><?= $mrr ?> €</p><p class="muted" style="margin:0">+ minutes en plus, facturées par Stripe</p></section>
  <section class="card"><div class="card-title"><?= icon('building', 18) ?>Clients actifs</div><p class="big"><?= $liveCount ?></p><p class="muted" style="margin:0">essais compris</p></section>
  <section class="card"><div class="card-title"><?= icon('zap', 18) ?>À mettre en service</div><p class="big"><?= $toActivate ?></p><p class="muted" style="margin:0">abonnés qui attendent leur numéro</p></section>
</div>

<div class="section-gap">
<?php if (!$rows): ?>
  <div class="empty"><?= icon('building', 28) ?><strong>Aucun client pour l'instant</strong>Les comptes créés depuis le site apparaîtront ici.</div>
<?php else: ?>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Entreprise</th><th>Contact</th><th>Formule</th><th>Paiement</th><th>Agent</th><th>Minutes</th><th>Appels</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r):
          $ab = $agentBadges[$r['status']];
          $sb = $subBadges[$r['sub_status'] ?? ''] ?? ['Aucun', 'badge-off'];
          $inc = plan_minutes($r['plan']);
          $used = $inc ? period_usage((int) $r['id'], ['period_start' => $r['period_start']]) : 0; ?>
        <tr>
          <td><a href="/admin/client.php?id=<?= (int) $r['id'] ?>"><?= e($r['company'] ?: '(sans nom)') ?></a><br><span class="muted"><?= e($r['trade']) ?></span></td>
          <td><?= e($r['name']) ?><br><span class="muted"><?= e(format_phone($r['phone'])) ?></span></td>
          <td><?= e(PLANS[$r['plan']]['name'] ?? '—') ?></td>
          <td><span class="badge <?= $sb[1] ?>"><?= e($sb[0]) ?></span></td>
          <td><span class="badge <?= $ab[1] ?>"><?= e($ab[0]) ?></span></td>
          <td><?= $inc ? $used . ' / ' . $inc : '—' ?></td>
          <td><?= (int) $r['nb_calls'] ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>
</div>
<?php app_footer();
