<?php
// Stripe webhook for TrainedUser.
// In Stripe: Developers > Webhooks > Add endpoint: https://traineduser.com/stripe-webhook.php
// Events: checkout.session.completed, checkout.session.async_payment_failed, customer.subscription.deleted
// Put the endpoint signing secret in traineduser-secrets.php as STRIPE_WEBHOOK_SECRET.
//
// checkout.session.completed   -> HubSpot deal to "Closed won" + onboarding ticket in "Paid"
// customer.subscription.deleted -> HubSpot deal to "Closed lost"

require __DIR__ . '/hubspot.php';

$secret  = tu_cfg('STRIPE_WEBHOOK_SECRET') ?: '';
$payload = file_get_contents('php://input');
$sigHdr  = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';

// Verify the signature (Stripe scheme v1: HMAC-SHA256 of "timestamp.payload")
$t = null; $sigs = [];
foreach (explode(',', $sigHdr) as $part) {
    [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
    if ($k === 't') $t = $v;
    if ($k === 'v1') $sigs[] = $v;
}
$expected = $secret && $t ? hash_hmac('sha256', $t . '.' . $payload, $secret) : '';
$valid = false;
foreach ($sigs as $s) if ($expected && hash_equals($expected, $s)) $valid = true;
if (!$valid || abs(time() - (int)$t) > 300) { http_response_code(400); exit('bad signature'); }

$event = json_decode($payload, true);
$obj   = $event['data']['object'] ?? [];
$meta  = $obj['metadata'] ?? [];
$deal  = $meta['hs_deal_id'] ?? '';

switch ($event['type'] ?? '') {
    case 'checkout.session.completed':
        if ($deal) hs_set_deal_stage($deal, TU_STAGE_WON);
        hs_create_onboarding_ticket($meta['firm'] ?? 'Unknown firm', $meta['plan'] ?? '', $meta['users'] ?? '', $deal);
        break;
    case 'checkout.session.async_payment_failed': // ACH debit bounced after signup
    case 'customer.subscription.deleted':
        if ($deal) hs_set_deal_stage($deal, TU_STAGE_LOST);
        break;
}
http_response_code(200);
echo 'ok';
