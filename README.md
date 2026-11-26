# TrainedUser.com

Managed security awareness training for law firms, by Promising Solutions.

- `index.html`, `thanks.html`, `privacy.html`: the site
- `submit.php`: signup form -> HubSpot contact + "TrainedUser – Firm" deal -> email alert -> Stripe Checkout
- `stripe-webhook.php`: payment -> deal Closed won + onboarding ticket; failed ACH / cancel -> Closed lost
- `hubspot.php`, `config.php`: helpers (blocked from the web by `.htaccess`)

Keys never go in this repo. They live in `traineduser-secrets.php` one level above `public_html` on Hostinger (format in `config.php`).

Deploys to Hostinger from `main`.
