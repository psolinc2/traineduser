<?php
// TrainedUser signup.
// 1) Creates/updates the contact and a "TrainedUser – Firm" deal in HubSpot (stage: Proposal sent)
// 2) Emails a notification
// 3) Sends the buyer to Stripe Checkout; the deal id rides along so stripe-webhook.php can mark it won
//
// Settings come from traineduser-secrets.php above public_html (see config.php). Never hard-code keys here:
//   HUBSPOT_TOKEN, TU_NOTIFY_EMAIL, STRIPE_SECRET_KEY, STRIPE_PRICE_TRAINING, STRIPE_PRICE_SECURITY

require __DIR__ . '/hubspot.php';

$NOTIFY_EMAIL  = tu_cfg('TU_NOTIFY_EMAIL') ?: '';
$FROM_EMAIL    = 'noreply@traineduser.com';
$STRIPE_SECRET = tu_cfg('STRIPE_SECRET_KEY') ?: '';
$PRICES = [
    'Training' => ['id' => tu_cfg('STRIPE_PRICE_TRAINING') ?: '', 'rate' => 9],   // $9 / user / month
    'Security' => ['id' => tu_cfg('STRIPE_PRICE_SECURITY') ?: '', 'rate' => 45],  // $45 / user / month
];
$MIN_SEATS = 10;
$SITE      = 'https://traineduser.com';

header('Content-Type: application/json');
function out($a) { echo json_encode($a); exit; }
function fail($m) { out(['ok' => false, 'error' => $m]); }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail('Invalid request.');
if (!empty($_POST['website'])) out(['ok' => true]); // honeypot

function clean($v, $max = 200) {
    $v = trim((string)$v);
    $v = preg_replace('/[\r\n]+/', ' ', $v);
    return mb_substr($v, 0, $max);
}

$email = filter_var(clean($_POST['email'] ?? ''), FILTER_VALIDATE_EMAIL);
if (!$email) fail('Please enter a valid work email.');
$name = clean($_POST['name'] ?? '');
$firm = clean($_POST['firm'] ?? '');
if ($name === '' || $firm === '') fail('Please enter your name and firm.');
$users = max(1, min(500, (int)($_POST['users'] ?? 1)));
$plan  = clean($_POST['plan'] ?? '', 20);
if (!isset($PRICES[$plan])) $plan = 'Security';
$seats   = max($MIN_SEATS, $users);
$monthly = $seats * $PRICES[$plan]['rate'];

// 1) HubSpot
$parts     = explode(' ', $name, 2);
$contactId = hs_upsert_contact($email, $parts[0] ?? '', $parts[1] ?? '', $firm);
$dealId    = hs_create_deal($firm, $plan, $users, $monthly, $contactId);

// 2) Email alert
if ($NOTIFY_EMAIL) {
    $body = "TrainedUser signup\nPlan: $plan\nFirm: $firm\nUsers: $users (billed: $seats)\nMonthly: \$$monthly\nName: $name\nEmail: $email\nHubSpot deal: " . ($dealId ?: 'not created') . "\n";
    @mail($NOTIFY_EMAIL, "TrainedUser signup: $firm ($plan, $users users)", $body,
          "From: $FROM_EMAIL\r\nReply-To: $email\r\n");
}

// 3) Stripe Checkout
if (!$STRIPE_SECRET || !$PRICES[$plan]['id']) { // lead captured; checkout not configured yet
    out(['ok' => true, 'diag' => [
        'secrets_file' => is_file(dirname(__DIR__) . '/traineduser-secrets.php'),
        'stripe_key'   => $STRIPE_SECRET ? substr($STRIPE_SECRET, 0, 8) . '...' : 'missing',
        'price'        => $PRICES[$plan]['id'] ? 'set' : 'missing',
    ]]);
}

$meta = ['firm' => $firm, 'plan' => $plan, 'users' => (string)$users, 'hs_deal_id' => (string)$dealId];
$params = [
    'mode'                                        => 'subscription',
    'customer_email'                              => $email,
    'line_items[0][price]'                        => $PRICES[$plan]['id'],
    'line_items[0][quantity]'                     => $seats,
    'line_items[0][adjustable_quantity][enabled]' => 'true',
    'line_items[0][adjustable_quantity][minimum]' => $MIN_SEATS,
    'line_items[0][adjustable_quantity][maximum]' => 500,
    'allowed_payment_method_types[0]'             => 'card',
    'allowed_payment_method_types[1]'             => 'us_bank_account',
    'billing_address_collection'                  => 'required',
    'allow_promotion_codes'                       => 'true',
    'success_url'                                 => $SITE . '/thanks.html',
    'cancel_url'                                  => $SITE . '/#pricing',
];
foreach ($meta as $k => $v) {
    $params["metadata[$k]"] = $v;
    $params["subscription_data[metadata][$k]"] = $v;
}
$ch = curl_init('https://api.stripe.com/v1/checkout/sessions');
curl_setopt_array($ch, [
    CURLOPT_POST           => true,
    CURLOPT_USERPWD        => $STRIPE_SECRET . ':',
    CURLOPT_POSTFIELDS     => http_build_query($params),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 15,
]);
$res = json_decode(curl_exec($ch), true);
curl_close($ch);

if (!empty($res['url'])) out(['ok' => true, 'redirect' => $res['url']]);
out(['ok' => true, 'diag' => ['stripe_error' => $res['error']['message'] ?? 'no response']]); // lead and deal exist even if Stripe failed
