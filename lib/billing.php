<?php
declare(strict_types=1);

/*
 * Abonnements et minutes (Stripe).
 *
 * Chaque abonnement Stripe contient 2 lignes :
 *   1. le forfait (79 / 149 / 249 € par mois)
 *   2. les « minutes en plus », facturées à l'usage via un compteur (Meter) Stripe
 * On ne déclare à Stripe QUE les minutes qui dépassent le forfait.
 */

function plan_minutes(?string $plan): int
{
    return PLANS[$plan]['minutes'] ?? 0;
}

function plan_from_price(string $priceId): ?string
{
    $key = array_search($priceId, STRIPE_PRICES, true);
    return $key === false ? null : (string) $key;
}

/** Minutes consommées sur la période en cours de l'abonnement. */
function period_usage(int $businessId, ?array $sub): int
{
    $start = $sub['period_start'] ?? null;
    if (!$start) {
        $start = date('Y-m-01 00:00:00');
    }
    return (int) q(
        'SELECT COALESCE(SUM(billed_minutes),0) FROM calls WHERE business_id = ? AND started_at >= ?',
        [$businessId, $start]
    )->fetchColumn();
}

/** Crée (une fois) le client Stripe de l'utilisateur et renvoie son ID. */
function ensure_stripe_customer(array $user): string
{
    $sub = subscription_for((int) $user['id']);
    if ($sub) {
        return $sub['stripe_customer_id'];
    }
    $customer = stripe('POST', 'customers', [
        'email' => $user['email'],
        'name'  => $user['name'],
        'metadata' => ['user_id' => $user['id']],
    ], 'customer-user-' . $user['id']);
    q('INSERT INTO subscriptions (user_id, stripe_customer_id) VALUES (?, ?)', [$user['id'], $customer['id']]);
    return $customer['id'];
}

/** Renvoie l'adresse de la page de paiement Stripe pour la formule choisie. */
function start_checkout(array $user, string $plan): string
{
    if (!isset(PLANS[$plan], STRIPE_PRICES[$plan])) {
        throw new ServiceError('Formule inconnue.');
    }
    if (DEMO_MODE) {
        return demo_checkout($user, $plan);
    }
    $customerId = ensure_stripe_customer($user);
    $params = [
        'mode'     => 'subscription',
        'customer' => $customerId,
        'client_reference_id' => (string) $user['id'],
        'line_items' => [
            ['price' => STRIPE_PRICES[$plan], 'quantity' => 1],
            ['price' => STRIPE_EXTRA_PRICE],                 // à l'usage : pas de quantité
        ],
        'subscription_data' => ['metadata' => ['user_id' => (string) $user['id'], 'plan' => $plan]],
        'customer_update'   => ['address' => 'auto', 'name' => 'auto'],
        'billing_address_collection' => 'required',
        'tax_id_collection' => ['enabled' => 'true'],
        'allow_promotion_codes' => 'true',
        'locale'      => 'fr',
        'success_url' => url('compte/?paiement=ok'),
        'cancel_url'  => url('compte/abonnement.php?paiement=annule'),
    ];
    if (!$user['had_trial'] && TRIAL_DAYS > 0) {
        $params['subscription_data']['trial_period_days'] = TRIAL_DAYS;
    }
    $session = stripe('POST', 'checkout/sessions', $params);
    return $session['url'];
}

/** Page Stripe où le client gère sa carte, ses factures, change de formule ou résilie. */
function open_portal(array $user): string
{
    $sub = subscription_for((int) $user['id']);
    if (!$sub) {
        throw new ServiceError('Aucun abonnement.');
    }
    $session = stripe('POST', 'billing_portal/sessions', [
        'customer'   => $sub['stripe_customer_id'],
        'return_url' => url('compte/'),
        'locale'     => 'fr',
    ]);
    return $session['url'];
}

/** Met la base à jour à partir d'un objet « subscription » Stripe. */
function sync_subscription(array $s): void
{
    $customerId = is_array($s['customer']) ? $s['customer']['id'] : (string) $s['customer'];
    $row = q('SELECT * FROM subscriptions WHERE stripe_customer_id = ?', [$customerId])->fetch();
    if (!$row) {
        $uid = (int) ($s['metadata']['user_id'] ?? 0);
        if (!$uid) {
            error_log("Abonnement Stripe {$s['id']} sans utilisateur connu.");
            return;
        }
        q('INSERT INTO subscriptions (user_id, stripe_customer_id) VALUES (?, ?)', [$uid, $customerId]);
        $row = q('SELECT * FROM subscriptions WHERE stripe_customer_id = ?', [$customerId])->fetch();
    }

    // Formule = la ligne dont le prix correspond à un de nos forfaits
    $plan = null;
    $periodStart = $s['current_period_start'] ?? null;   // anciennes versions de l'API
    $periodEnd   = $s['current_period_end'] ?? null;
    foreach ($s['items']['data'] ?? [] as $item) {
        $p = plan_from_price((string) ($item['price']['id'] ?? ''));
        if ($p) {
            $plan = $p;
            $periodStart = $item['current_period_start'] ?? $periodStart;  // nouvelles versions
            $periodEnd   = $item['current_period_end'] ?? $periodEnd;
        }
    }

    q('UPDATE subscriptions SET stripe_subscription_id = ?, plan = ?, status = ?, period_start = ?, period_end = ?, cancel_at_period_end = ? WHERE id = ?', [
        $s['id'],
        $plan ?? $row['plan'],
        $s['status'],
        $periodStart ? date('Y-m-d H:i:s', (int) $periodStart) : null,
        $periodEnd ? date('Y-m-d H:i:s', (int) $periodEnd) : null,
        !empty($s['cancel_at_period_end']) ? 1 : 0,
        $row['id'],
    ]);

    $userId = (int) $row['user_id'];
    if (!empty($s['trial_start']) || !empty($s['trial_end'])) {
        q('UPDATE users SET had_trial = 1 WHERE id = ?', [$userId]);
    }

    // L'abonnement conditionne l'agent : résilié ou impayé → l'agent est mis en pause
    $business = business_for($userId);
    $live = in_array($s['status'], ['trialing', 'active', 'past_due'], true);
    if (!$live && $business['status'] === 'active') {
        try {
            pause_agent($business);
        } catch (Throwable $e) {
            error_log('Pause agent impossible : ' . $e->getMessage());
        }
        send_mail(CONTACT_EMAIL, 'Agent mis en pause : ' . $business['company'], "Abonnement {$s['status']} pour {$business['company']}. L'agent a été mis en pause.");
    }
}

/**
 * Enregistre la consommation d'un appel et déclare à Stripe les minutes hors forfait.
 * Renvoie le nombre de minutes facturées en plus pour cet appel.
 */
function bill_call(array $business, ?array $sub, string $callId, int $minutes): int
{
    if (!$sub || !$sub['plan'] || $minutes <= 0) {
        return 0;
    }
    $included = plan_minutes($sub['plan']);
    $usedAfter = period_usage((int) $business['id'], $sub);    // l'appel est déjà enregistré
    $usedBefore = $usedAfter - $minutes;
    $extra = max(0, $usedAfter - max($included, $usedBefore));

    // Pas de facturation en plus pendant l'essai gratuit (ni en mode démo)
    if ($extra > 0 && $sub['status'] !== 'trialing' && !DEMO_MODE) {
        try {
            stripe('POST', 'billing/meter_events', [
                'event_name' => STRIPE_METER_EVENT,
                'identifier' => 'call-' . $callId,              // Stripe ignore un doublon
                'payload'    => ['stripe_customer_id' => $sub['stripe_customer_id'], 'value' => (string) $extra],
            ]);
        } catch (Throwable $e) {
            error_log("Minutes en plus non déclarées ($callId, $extra min) : " . $e->getMessage());
            send_mail(CONTACT_EMAIL, 'À vérifier : minutes non facturées', "Appel $callId : $extra minutes en plus n'ont pas pu être déclarées à Stripe.\n" . $e->getMessage());
        }
    }
    notify_usage($business, $sub, $usedAfter, $included);
    return $extra;
}

/** Prévient le client à 80 % puis à 100 % de son forfait (une fois par période). */
function notify_usage(array $business, array $sub, int $used, int $included): void
{
    if ($included <= 0 || !$sub['period_start']) {
        return;
    }
    $user = q('SELECT * FROM users WHERE id = ?', [$business['user_id']])->fetch();
    $to = $business['owner_email'] ?: $user['email'];
    $period = $sub['period_start'];

    if ($used >= $included && $business['alert100_period'] !== $period) {
        q('UPDATE businesses SET alert100_period = ?, alert80_period = ? WHERE id = ?', [$period, $period, $business['id']]);
        send_mail($to, 'Votre forfait de minutes est atteint',
            "Bonjour,\n\nVous avez utilisé vos {$included} minutes du mois. Pas d'inquiétude : votre assistant continue de répondre à vos clients.\n"
            . "Les minutes en plus sont facturées " . EXTRA_MINUTE_PRICE . " € chacune sur votre prochaine facture.\n\n"
            . "Si ça arrive souvent, une formule supérieure vous reviendra moins cher : " . url('compte/') . "\n\n" . BRAND);
    } elseif ($used >= $included * ALERT_THRESHOLD && $business['alert80_period'] !== $period) {
        q('UPDATE businesses SET alert80_period = ? WHERE id = ?', [$period, $business['id']]);
        send_mail($to, 'Vous avez utilisé 80 % de vos minutes',
            "Bonjour,\n\nVous avez utilisé {$used} minutes sur les {$included} de votre forfait ce mois-ci.\n"
            . "Au-delà, votre assistant continue de répondre et chaque minute en plus est facturée " . EXTRA_MINUTE_PRICE . " €.\n\n"
            . "Suivre votre consommation : " . url('compte/') . "\n\n" . BRAND);
    }
}

/** Mode démo : l'abonnement est créé directement, sans passer par Stripe. */
function demo_checkout(array $user, string $plan): string
{
    $uid = (int) $user['id'];
    $trial = !$user['had_trial'];
    $start = date('Y-m-d 00:00:00');
    $end = date('Y-m-d 00:00:00', strtotime('+1 month'));
    if (!subscription_for($uid)) {
        q('INSERT INTO subscriptions (user_id, stripe_customer_id) VALUES (?, ?)', [$uid, 'demo_cus_' . $uid]);
    }
    q('UPDATE subscriptions SET stripe_subscription_id = ?, plan = ?, status = ?, period_start = ?, period_end = ?, cancel_at_period_end = 0 WHERE user_id = ?',
        ['demo_sub_' . $uid, $plan, $trial ? 'trialing' : 'active', $start, $end, $uid]);
    q('UPDATE users SET had_trial = 1 WHERE id = ?', [$uid]);
    $b = business_for($uid);
    if (in_array($b['status'], ['incomplete', 'paused'], true)) {
        q('UPDATE businesses SET status = ? WHERE id = ?', [$b['vapi_assistant_id'] ? 'active' : 'pending', $b['id']]);
    }
    return url('compte/?paiement=ok');
}
