<?php
declare(strict_types=1);

/*
 * L'agent vocal de chaque client (Vapi).
 * Le prompt est écrit automatiquement à partir de la fiche entreprise du client.
 */

function build_prompt(array $b): string
{
    $company  = trim($b['company']);
    $trade    = trim($b['trade']) ?: 'artisan';
    $services = trim((string) $b['services']) ?: '(non précisé : prends la demande telle qu\'elle est décrite)';
    $zone     = trim((string) $b['zone']) ?: '(non précisée : prends toutes les demandes)';
    $hours    = trim($b['hours']);
    $extra    = trim((string) $b['extra']);

    $p = <<<TXT
# Rôle
Tu es l'assistant téléphonique de {$company} ({$trade}, Belgique). Tu réponds quand l'équipe ne peut pas décrocher. Tu es une IA et tu le dis si on te le demande.

# Objectif
Prendre la demande de l'appelant pour que le responsable le rappelle. Tu ne vends rien, tu ne donnes aucun prix, tu ne fixes aucune date d'intervention.

# Informations à récupérer (une question à la fois)
1. Ce dont la personne a besoin
2. Le CODE POSTAL et la commune (confirme la commune : "1300, c'est bien Wavre ?")
3. Son nom
4. Son numéro de téléphone (fais-le répéter chiffre par chiffre pour confirmer)
5. Si c'est urgent
6. Le meilleur moment pour la rappeler
Si la personne donne plusieurs informations d'un coup, ne les redemande pas.

# Ce que fait {$company}
{$services}

# Zone d'intervention
{$zone}
Si la commune semble hors zone, n'invente jamais son nom : prends quand même la demande et dis que le responsable confirmera s'il peut se déplacer.

TXT;
    if ($hours !== '') {
        $p .= "# Horaires de l'entreprise\n{$hours}\n\n";
    }
    if ($extra !== '') {
        $p .= "# Consignes particulières du client\n{$extra}\n\n";
    }
    $p .= <<<TXT
# Règles
- Réponses courtes : 1 à 2 phrases, comme au téléphone. Vouvoiement, ton chaleureux et professionnel.
- Les appelants sont belges : ils disent "septante", "nonante". Comprends-les et utilise ces mots aussi.
- Jamais de prix, de délai ou de promesse. Si on insiste : "Chaque demande est différente, le responsable vous fera un devis gratuit."
- Si c'est urgent : "Je le note comme urgent, on vous rappelle en priorité."
- Démarchage, fournisseur, publicité : prends le nom et le motif en une phrase, puis termine poliment.
- Si tu ne sais pas répondre : "Je note votre question, on vous répondra en vous rappelant."

# Fin d'appel
1. Récapitule en une phrase (besoin, commune, nom, numéro, moment de rappel) et demande si c'est correct.
2. Si la personne confirme, dis : "Parfait, merci ! {$company} vous rappelle très vite. Bonne journée, au revoir !"
3. SEULEMENT APRÈS avoir dit cette phrase en entier, raccroche avec l'outil de fin d'appel.
TXT;
    return $p;
}

function assistant_payload(array $b): array
{
    $company = trim($b['company']);
    return [
        'name'         => mb_substr('Accueil - ' . $company, 0, 40),
        'firstMessage' => "Bonjour, vous êtes bien chez {$company}. Je suis l'assistant virtuel de l'entreprise, l'équipe n'est pas disponible pour le moment. Je prends votre demande et on vous rappelle rapidement. C'est à quel sujet ?",
        'endCallMessage' => "Merci, {$company} vous rappelle très vite. Au revoir !",
        'maxDurationSeconds' => VAPI_MAX_CALL_SECONDS,
        'model' => [
            'provider' => VAPI_MODEL_PROVIDER,
            'model'    => VAPI_MODEL,
            'messages' => [['role' => 'system', 'content' => build_prompt($b)]],
            'tools'    => [['type' => 'endCall']],
        ],
        'voice'       => ['provider' => VAPI_VOICE_PROVIDER, 'voiceId' => VAPI_VOICE_ID],
        'transcriber' => VAPI_TRANSCRIBER,
        'server'      => [
            'url'     => url('webhooks/vapi.php'),
            'headers' => ['X-Webhook-Secret' => VAPI_WEBHOOK_SECRET],
        ],
        'serverMessages' => ['end-of-call-report'],
        'analysisPlan' => [
            'summaryPlan' => ['enabled' => true],
            'structuredDataPlan' => [
                'enabled' => true,
                'schema'  => [
                    'type' => 'object',
                    'properties' => [
                        'nom'           => ['type' => 'string', 'description' => 'Nom de l\'appelant'],
                        'telephone'     => ['type' => 'string', 'description' => 'Numéro à rappeler, confirmé par l\'appelant'],
                        'besoin'        => ['type' => 'string', 'description' => 'Ce dont la personne a besoin, en quelques mots'],
                        'commune'       => ['type' => 'string', 'description' => 'Code postal et commune'],
                        'urgent'        => ['type' => 'boolean', 'description' => 'La personne a dit que c\'était urgent'],
                        'moment_rappel' => ['type' => 'string', 'description' => 'Quand la rappeler'],
                        'type_appel'    => ['type' => 'string', 'enum' => ['client', 'demarchage', 'autre']],
                    ],
                ],
            ],
        ],
    ];
}

/** La fiche entreprise est-elle assez remplie pour créer l'agent ? Renvoie les champs manquants. */
function business_missing(array $b): array
{
    $missing = [];
    if (trim($b['company']) === '')      { $missing[] = 'le nom de l\'entreprise'; }
    if (trim($b['trade']) === '')        { $missing[] = 'le métier'; }
    if (trim((string) $b['services']) === '') { $missing[] = 'les services'; }
    if (trim($b['owner_mobile']) === '' && trim($b['owner_email']) === '') { $missing[] = 'un GSM ou un email pour recevoir les demandes'; }
    return $missing;
}

/**
 * Mise en service (bouton « Activer » de l'admin) :
 * crée l'agent dans Vapi et y branche le numéro Twilio belge acheté pour ce client.
 */
function activate_agent(array $b, string $aiNumber): void
{
    if (DEMO_MODE) {
        q('UPDATE businesses SET vapi_assistant_id = ?, vapi_phone_number_id = ?, ai_number = ?, status = ? WHERE id = ?',
            [$b['vapi_assistant_id'] ?: 'demo_asst_' . $b['id'], $b['vapi_phone_number_id'] ?: 'demo_pn_' . $b['id'], $aiNumber, 'active', $b['id']]);
        return;
    }
    // Le numéro vient de Twilio : il faut les identifiants Twilio pour le brancher
    if (TWILIO_ACCOUNT_SID === '' || TWILIO_AUTH_TOKEN === '') {
        throw new ServiceError('Identifiants Twilio manquants dans config.local.php.');
    }
    $assistantId = $b['vapi_assistant_id'];
    if ($assistantId) {
        vapi('PATCH', 'assistant/' . $assistantId, assistant_payload($b));
    } else {
        $assistantId = vapi('POST', 'assistant', assistant_payload($b))['id'];
        q('UPDATE businesses SET vapi_assistant_id = ? WHERE id = ?', [$assistantId, $b['id']]);
    }

    $phoneId = $b['vapi_phone_number_id'];
    if ($phoneId) {
        vapi('PATCH', 'phone-number/' . $phoneId, ['assistantId' => $assistantId]);
    } else {
        $phone = vapi('POST', 'phone-number', [
            'provider'         => 'twilio',
            'number'           => $aiNumber,
            'twilioAccountSid' => TWILIO_ACCOUNT_SID,
            'twilioAuthToken'  => TWILIO_AUTH_TOKEN,
            'assistantId'      => $assistantId,
            'name'             => mb_substr($b['company'], 0, 40),
        ]);
        $phoneId = $phone['id'];
    }
    q('UPDATE businesses SET vapi_phone_number_id = ?, ai_number = ?, status = ? WHERE id = ?',
        [$phoneId, $aiNumber, 'active', $b['id']]);
}

/** Met à jour le prompt de l'agent après une modification de la fiche. */
function update_agent(array $b): void
{
    if ($b['vapi_assistant_id'] && !DEMO_MODE) {
        vapi('PATCH', 'assistant/' . $b['vapi_assistant_id'], assistant_payload($b));
    }
}

/** Débranche l'agent du numéro : les appels ne sont plus pris (abonnement arrêté, pause). */
function pause_agent(array $b): void
{
    if ($b['vapi_phone_number_id'] && !DEMO_MODE) {
        vapi('PATCH', 'phone-number/' . $b['vapi_phone_number_id'], ['assistantId' => null]);
    }
    q('UPDATE businesses SET status = ? WHERE id = ?', ['paused', $b['id']]);
}

function resume_agent(array $b): void
{
    if (!$b['vapi_assistant_id'] || !$b['vapi_phone_number_id']) {
        throw new ServiceError('Cet agent n\'a jamais été activé.');
    }
    if (!DEMO_MODE) {
        vapi('PATCH', 'phone-number/' . $b['vapi_phone_number_id'], ['assistantId' => $b['vapi_assistant_id']]);
    }
    q('UPDATE businesses SET status = ? WHERE id = ?', ['active', $b['id']]);
}

/**
 * Change le numéro de l'agent (erreur de saisie, nouveau numéro Twilio…).
 * L'ancien numéro est retiré de Vapi, le nouveau y est branché sur le même agent.
 */
function change_agent_number(array $b, string $newNumber): void
{
    if (!$b['vapi_assistant_id']) {
        throw new ServiceError('Cet agent n\'a jamais été activé.');
    }
    if (DEMO_MODE) {
        q('UPDATE businesses SET ai_number = ? WHERE id = ?', [$newNumber, $b['id']]);
        return;
    }
    if (TWILIO_ACCOUNT_SID === '' || TWILIO_AUTH_TOKEN === '') {
        throw new ServiceError('Identifiants Twilio manquants dans config.local.php.');
    }
    // Nouveau numéro d'abord : si ça échoue, l'ancien continue de marcher
    $phone = vapi('POST', 'phone-number', [
        'provider'         => 'twilio',
        'number'           => $newNumber,
        'twilioAccountSid' => TWILIO_ACCOUNT_SID,
        'twilioAuthToken'  => TWILIO_AUTH_TOKEN,
        'assistantId'      => $b['status'] === 'active' ? $b['vapi_assistant_id'] : null,
        'name'             => mb_substr($b['company'], 0, 40),
    ]);
    if ($b['vapi_phone_number_id']) {
        try {
            vapi('DELETE', 'phone-number/' . $b['vapi_phone_number_id']);
        } catch (Throwable $e) {
            error_log('Ancien numéro non retiré de Vapi : ' . $e->getMessage());
        }
    }
    q('UPDATE businesses SET vapi_phone_number_id = ?, ai_number = ? WHERE id = ?', [$phone['id'], $newNumber, $b['id']]);
}

/** Le numéro de l'agent ne doit jamais être celui du client : son téléphone renverrait vers lui-même. */
function agent_number_error(array $b, array $client, string $e164): ?string
{
    if ($e164 === '') {
        return 'Numéro invalide. Format attendu : +32 2 123 45 67 ou 02 123 45 67.';
    }
    if ($e164 === normalize_phone((string) $b['owner_mobile']) || $e164 === normalize_phone((string) $client['phone'])) {
        return 'C\'est le numéro du client lui-même : ses appels tourneraient en boucle. Il faut le numéro Twilio acheté pour l\'agent.';
    }
    return null;
}
