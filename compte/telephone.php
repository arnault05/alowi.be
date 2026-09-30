<?php
declare(strict_types=1);
require __DIR__ . '/../lib/bootstrap.php';
$user = require_login();
$b = business_for((int) $user['id']);
$n = $b['ai_number'] ?: '';
// Format national (0...) pour les codes : accepté par tous les opérateurs belges
$dial = str_starts_with($n, '+32') ? '0' . substr($n, 3) : $n;

app_header('Brancher mon téléphone', 'telephone', $user);
?>
<div class="page-head">
  <div><h1>Brancher votre téléphone</h1><p>Vous gardez votre numéro. Votre téléphone envoie simplement vers l'assistant les appels que vous ne prenez pas.</p></div>
</div>

<?php if (!$n): ?>
  <div class="empty"><?= icon('phone', 28) ?><strong>Votre numéro d'assistant arrive bientôt</strong>Il vous sera attribué à la mise en service (en général sous 48 heures). Les codes à taper s'afficheront ici.</div>
<?php else: ?>
  <section class="card">
    <div class="card-title"><?= icon('phone', 18) ?>Numéro de votre assistant</div>
    <div class="number">
      <strong><?= e(format_phone($n)) ?></strong>
      <button type="button" class="btn btn-sm btn-ghost" data-copy="<?= e($n) ?>"><?= icon('copy', 18) ?><span class="copy-label">Copier</span></button>
    </div>
    <p class="muted" style="margin:16px 0 0">Ne donnez pas ce numéro à vos clients : ils continuent d'appeler votre numéro habituel.</p>
  </section>

  <div class="grid grid-2 section-gap" style="align-items:start">
    <section class="card">
      <h2>Sur un GSM</h2>
      <p class="muted">Tapez ces codes comme un numéro de téléphone, puis appuyez sur la touche d'appel. Fonctionne chez Proximus, Orange, Base et la plupart des opérateurs.</p>
      <div class="codes">
        <div class="code"><span>Pas de réponse après 20 secondes</span><code>**61*<?= e($dial) ?>*11*20#</code></div>
        <div class="code"><span>Quand vous êtes déjà en ligne</span><code>**67*<?= e($dial) ?>#</code></div>
        <div class="code"><span>Téléphone éteint ou sans réseau</span><code>**62*<?= e($dial) ?>#</code></div>
      </div>
      <p><strong>Pour tout annuler</strong> et revenir à votre répondeur : <code>##004#</code></p>
      <p class="muted" style="margin:0">Astuce : changez le « 20 » en 15 ou 25 pour laisser sonner moins ou plus longtemps.</p>
    </section>
    <section class="card">
      <h2>Sur un téléphone fixe</h2>
      <p>Le renvoi « si pas de réponse » se règle chez votre opérateur : dans votre espace client en ligne (par exemple MyProximus) ou en appelant son service client.</p>
      <p>Demandez un <strong>renvoi sur non-réponse</strong> vers le <strong><?= e(format_phone($n)) ?></strong>.</p>
      <p class="muted">Si votre fixe est déjà renvoyé vers votre GSM, configurez simplement les codes sur votre GSM.</p>
      <h2 class="section-gap">Tester</h2>
      <ol class="steps">
        <li><span class="n">1</span><div><strong>Appelez votre numéro habituel</strong><p>Depuis un autre téléphone.</p></div></li>
        <li><span class="n">2</span><div><strong>Ne décrochez pas</strong><p>Après la sonnerie, l'assistant doit répondre.</p></div></li>
        <li><span class="n">3</span><div><strong>Vérifiez le résumé</strong><p>Vous recevez le SMS ou l'email, et l'appel apparaît dans votre tableau de bord.</p></div></li>
      </ol>
    </section>
  </div>
  <p class="muted section-gap">Le renvoi vers un numéro belge est en général inclus dans les abonnements illimités. En cas de doute, vérifiez auprès de votre opérateur.</p>
<?php endif; ?>
<?php app_footer();
