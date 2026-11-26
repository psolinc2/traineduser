<?php
// Loads TrainedUser settings. Keys NEVER go in this repo.
// On Hostinger, create the file  /home/<user>/domains/traineduser.com/traineduser-secrets.php
// (one level ABOVE public_html, so it can't be downloaded) containing:
//
//   <?php return [
//     'HUBSPOT_TOKEN'         => '...',
//     'TU_NOTIFY_EMAIL'       => 'sales@promisingsolutions.com',
//     'STRIPE_SECRET_KEY'     => 'sk_...',
//     'STRIPE_PRICE_TRAINING' => 'price_...',
//     'STRIPE_PRICE_SECURITY' => 'price_...',
//     'STRIPE_WEBHOOK_SECRET' => 'whsec_...',
//   ];
//
// Environment variables with the same names override the file.

function tu_cfg($key) {
    static $file = null;
    if ($file === null) {
        $path = dirname(__DIR__) . '/traineduser-secrets.php';
        $file = is_file($path) ? (include $path) : [];
        if (!is_array($file)) $file = [];
    }
    $env = getenv($key);
    if ($env !== false && $env !== '') return $env;
    return $file[$key] ?? '';
}
