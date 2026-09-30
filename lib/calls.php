<?php
declare(strict_types=1);

/*
 * Traitement d'un appel terminé (rapport de fin d'appel Vapi) :
 * 1. Enregistre l'appel  2. Compte les minutes (et facture le dépassement)  3. Prévient le client
 * Utilisé par webhooks/vapi.php, et par le bouton « Simuler un appel » en mode démo.
 */
function record_call_report(array $b, array $m): string
{
    $call = $m['call'] ?? [];
    $callId = (string) ($call['id'] ?? '');
    if ($callId === '') {
        return 'Appel sans identifiant';
    }
    if (q('SELECT id FROM calls WHERE vapi_call_id = ?', [$callId])->fetch()) {
        return 'Déjà enregistré';
    }

    // Durée : champ direct, sinon calcul à partir des heures de début et de fin
    $startedAt = $m['startedAt'] ?? ($call['startedAt'] ?? null);
    $endedAt   = $m['endedAt'] ?? ($call['endedAt'] ?? null);
    $duration  = isset($m['durationSeconds']) ? (int) round((float) $m['durationSeconds']) : 0;
    if ($duration === 0 && $startedAt && $endedAt) {
        $duration = max(0, strtotime($endedAt) - strtotime($startedAt));
    }
    $started = $startedAt ? date('Y-m-d H:i:s', strtotime($startedAt)) : date('Y-m-d H:i:s');
    $minutes = $duration > 0 ? (int) ceil($duration / 60) : 0;   // toute minute commencée est comptée

    $analysis = $m['analysis'] ?? ($call['analysis'] ?? []);
    $summary = trim((string) ($analysis['summary'] ?? ''));
    $data = is_array($analysis['structuredData'] ?? null) ? $analysis['structuredData'] : [];
    $caller = (string) ($m['customer']['number'] ?? ($call['customer']['number'] ?? ''));
    $endedReason = (string) ($m['endedReason'] ?? '');

    q('INSERT INTO calls (business_id, vapi_call_id, started_at, duration_sec, billed_minutes, caller, summary, data_json, ended_reason) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [
        $b['id'], $callId, $started, $duration, $minutes, $caller, $summary,
        json_encode($data, JSON_UNESCAPED_UNICODE), mb_substr($endedReason, 0, 80),
    ]);

    // Minutes hors forfait → Stripe
    $sub = subscription_for((int) $b['user_id']);
    try {
        $extra = bill_call($b, $sub, $callId, $minutes);
        if ($extra > 0) {
            q('UPDATE calls SET extra_minutes = ? WHERE vapi_call_id = ?', [$extra, $callId]);
        }
    } catch (Throwable $e) {
        error_log('Facturation appel ' . $callId . ' : ' . $e->getMessage());
    }

    // Prévenir le client (sauf appels vides : raccroché avant de parler)
    if ($duration >= 10) {
        $nom = trim((string) ($data['nom'] ?? '')) ?: 'Un appelant';
        $tel = trim((string) ($data['telephone'] ?? '')) ?: format_phone($caller);
        $besoin = trim((string) ($data['besoin'] ?? ''));
        $commune = trim((string) ($data['commune'] ?? ''));
        $quand = trim((string) ($data['moment_rappel'] ?? ''));
        $urgent = !empty($data['urgent']);
        $demarchage = ($data['type_appel'] ?? '') === 'demarchage';

        $sms = ($urgent ? 'URGENT - ' : '') . ($demarchage ? 'Démarchage : ' : 'Nouvelle demande : ')
             . $nom . ($tel ? " ($tel)" : '')
             . ($besoin ? ", $besoin" : '') . ($commune ? ", $commune" : '')
             . ($quand ? ". Rappeler : $quand" : '') . '.';
        if (!$demarchage) {
            send_sms($b['owner_mobile'], mb_substr($sms, 0, 300));
        }

        $user = q('SELECT email FROM users WHERE id = ?', [$b['user_id']])->fetch();
        $lines = array_filter([
            'Nom : ' . $nom,
            $tel ? 'Téléphone : ' . $tel : '',
            $besoin ? 'Besoin : ' . $besoin : '',
            $commune ? 'Commune : ' . $commune : '',
            'Urgent : ' . ($urgent ? 'oui' : 'non'),
            $quand ? 'Rappeler : ' . $quand : '',
        ]);
        send_mail(
            $b['owner_email'] ?: $user['email'],
            ($urgent ? '[URGENT] ' : '') . ($demarchage ? 'Démarchage' : 'Nouvelle demande') . ' : ' . $nom,
            implode("\n", $lines) . ($summary ? "\n\nRésumé de l'appel :\n" . $summary : '')
            . "\n\nTous vos appels : " . url('compte/appels.php') . "\n\n" . BRAND
        );
    }
    return 'OK';
}

/** Mode démo : fabrique un faux rapport d'appel réaliste. */
function demo_call_report(array $b): array
{
    $samples = [
        ['Sophie Laurent', '0477 12 34 56', 'Rénovation de salle de bain', '1300 Wavre', false, 'demain matin', 'Mme Laurent souhaite refaire entièrement sa salle de bain (environ 6 m²) et remplacer la baignoire par une douche.'],
        ['Marc Dubois', '0471 11 22 33', 'Terrasse carrelée 30 m²', '1325 Chaumont-Gistoux', false, 'après 17h', 'M. Dubois demande un devis pour une terrasse carrelée d\'environ 30 m² derrière sa maison.'],
        ['Julie Peeters', '0496 55 44 33', 'Fuite sous l\'évier, dégât des eaux', '1390 Grez-Doiceau', true, 'dès que possible', 'Mme Peeters a une fuite sous l\'évier de la cuisine, l\'eau coule sur le sol. Elle demande une intervention rapide.'],
        ['Thomas Lemaire', '0485 67 89 01', 'Isolation des combles', '1340 Ottignies', false, 'lundi', 'M. Lemaire veut isoler ses combles avant l\'hiver et souhaite une visite pour un devis.'],
    ];
    [$nom, $tel, $besoin, $commune, $urgent, $quand, $resume] = $samples[array_rand($samples)];
    $duration = random_int(70, 240);
    return [
        'type' => 'end-of-call-report',
        'endedReason' => 'assistant-ended-call',
        'durationSeconds' => $duration,
        'startedAt' => date('c', time() - $duration),
        'endedAt' => date('c'),
        'call' => ['id' => 'demo-' . bin2hex(random_bytes(6)), 'assistantId' => $b['vapi_assistant_id']],
        'customer' => ['number' => normalize_phone($tel)],
        'analysis' => [
            'summary' => $resume,
            'structuredData' => ['nom' => $nom, 'telephone' => $tel, 'besoin' => $besoin, 'commune' => $commune, 'urgent' => $urgent, 'moment_rappel' => $quand, 'type_appel' => 'client'],
        ],
    ];
}
