<?php
require_once __DIR__ . '/config.php';
// Minimal HubSpot CRM helper for TrainedUser.
// Needs a HubSpot Private App token with scopes:
//   crm.objects.contacts.write, crm.objects.deals.write, tickets
// Set HUBSPOT_TOKEN in traineduser-secrets.php (see config.php).

const TU_PIPELINE        = 'default';      // Sales Pipeline (shared with PS outreach)
const TU_STAGE_SIGNUP    = '4595324608';   // "Proposal sent"  - form submitted, checkout offered
const TU_STAGE_WON       = '4595324609';   // "Closed won"     - Stripe payment succeeded
const TU_STAGE_LOST      = '4595324610';   // "Closed lost"    - subscription cancelled
const TU_TICKET_PIPELINE = '0';            // TrainedUser Onboarding
const TU_TICKET_PAID     = '4738028228';   // "Paid"

function hs_request($method, $path, $body = null) {
    $token = tu_cfg('HUBSPOT_TOKEN');
    if (!$token) return null;
    $ch = curl_init('https://api.hubapi.com' . $path);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $token, 'Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
    ]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    $res = json_decode(curl_exec($ch), true);
    curl_close($ch);
    return $res;
}

// Create or update the contact by email. Returns contact id or null.
function hs_upsert_contact($email, $first, $last, $firm) {
    $res = hs_request('POST', '/crm/v3/objects/contacts/batch/upsert', ['inputs' => [[
        'idProperty' => 'email',
        'id'         => $email,
        'properties' => ['email' => $email, 'firstname' => $first, 'lastname' => $last, 'company' => $firm],
    ]]]);
    return $res['results'][0]['id'] ?? null;
}

// New TrainedUser deal in the shared pipeline. Returns deal id or null.
function hs_create_deal($firm, $plan, $users, $monthly, $contactId) {
    $body = ['properties' => [
        'dealname'    => "TrainedUser – $firm",
        'pipeline'    => TU_PIPELINE,
        'dealstage'   => TU_STAGE_SIGNUP,
        'amount'      => (string)$monthly,
        'description' => "Plan: $plan. Users: $users. Signed up on traineduser.com.",
    ]];
    if ($contactId) {
        $body['associations'] = [[
            'to'    => ['id' => $contactId],
            'types' => [['associationCategory' => 'HUBSPOT_DEFINED', 'associationTypeId' => 3]], // deal -> contact
        ]];
    }
    $res = hs_request('POST', '/crm/v3/objects/deals', $body);
    return $res['id'] ?? null;
}

function hs_set_deal_stage($dealId, $stage) {
    return hs_request('PATCH', '/crm/v3/objects/deals/' . rawurlencode($dealId), ['properties' => ['dealstage' => $stage]]);
}

// Onboarding ticket in the "Paid" stage, linked to the deal.
function hs_create_onboarding_ticket($firm, $plan, $users, $dealId) {
    $body = ['properties' => [
        'subject'           => "Onboard $firm – TrainedUser $plan ($users users)",
        'content'           => "Paid on traineduser.com. Next: send Microsoft 365 approval link.",
        'hs_pipeline'       => TU_TICKET_PIPELINE,
        'hs_pipeline_stage' => TU_TICKET_PAID,
    ]];
    if ($dealId) {
        $body['associations'] = [[
            'to'    => ['id' => $dealId],
            'types' => [['associationCategory' => 'HUBSPOT_DEFINED', 'associationTypeId' => 28]], // ticket -> deal
        ]];
    }
    $res = hs_request('POST', '/crm/v3/objects/tickets', $body);
    return $res['id'] ?? null;
}
