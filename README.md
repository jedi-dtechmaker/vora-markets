# Vora Market

The public site is a Vite/React build. Production on DirectAdmin uses PHP and MySQL, so it does not require Laravel or Node on the server.

The marketplace reads published products from a shared catalog. Each active store has its own public page, and products can also appear in the marketplace. Sellers can upload JPG, PNG, or WebP product images and store banners up to 5 MB, or provide image URLs. New product prices use Nigerian naira (NGN); previously saved prices retain their currency until an admin changes them. Shoppers can browse products, save them locally, and place orders from their shopping bag. Checkout checks current prices and stock on the server and separates orders by store. When Bachs is configured and enabled, checkout uses its hosted payment page and signed payment notifications. Available currencies and payment methods, including crypto, depend on the Bachs account and checkout price. When online checkout is disabled, buyers arrange payment with the seller. Delivery charges are arranged separately.

Buyer and seller profiles show an NGN wallet and payment activity. Wallet funding and wallet checkout are implemented behind a disabled-by-default flag and must not be enabled until verified; crypto balances are not implemented.

The saved-products page stores product links in the current browser; it is not connected to a buyer account. Signed-in shoppers can save delivery addresses, follow order requests, review delivered products and open one support request per order. Sellers can manage orders, customers, discount codes, store designs and support requests, and view recent order analytics. Support requests do not automatically issue refunds. The admin panel has separate pages for these features, catalog management, reports and the waitlist; admins can maintain private customer notes and saved addresses. Automatic seller payouts, refunds, AI selling, payment links and mobile apps still need to be built or integrated.

## Wallet direction

VoraMarket is intended to give both buyers and sellers multi-currency wallets. Buyers should be able to hold supported currencies, swap between them, and pay for products with a supported wallet balance. Sellers should receive the currency used for a purchase and choose whether to hold it or swap it into another supported currency. Swap and payment confirmation should show the amounts, exchange rate, and applicable fees.

NGN is the first wallet currency. The NGN ledger, Bachs funding flow and wallet checkout are not yet enabled for production; swaps, additional wallet currencies and automatic seller receipts are not implemented. Wallet balances are separate from the payment methods available through Bachs hosted checkout.

## Vora assistant

Signed-in buyers and sellers can use the assistant from the header. Its current answers are guided, automated responses about existing VoraMarket features; it is not connected to an AI service. Conversation history and unread counts are kept in the current browser for the signed-in account and do not sync across devices.

The chat has an order-update presentation and unread badge, but order requests do not yet generate a persisted notification feed. The frontend can receive an order delivered for the signed-in seller as `window.dispatchEvent(new CustomEvent('vora:new-order', { detail: { accountId, orderId } }))`. This only updates an open browser session; persisted notification delivery is still needed for real notifications, including orders received while the user is away.

## Database migration

For an existing installation, import [`database/20261224_marketplace.sql`](database/20261224_marketplace.sql) into the same MySQL database used for the waitlist. The migration creates new tables and preserves existing waitlist signups and visit records. It can be run again without resetting the waitlist setting.

For a new installation, import [`database.sql`](database.sql) first, then the marketplace migration. The waitlist starts closed. In `/admin/`, use the **Waitlist** setting to open or close it. While it is open, visitors can only access the home page and waitlist signup; other pages and their APIs are limited to a signed-in admin. Direct page requests are checked by PHP before the app is served, and visitors are redirected to the home page. Payment webhooks continue to receive and verify events. Closing the waitlist restores public access, retains existing signups and stops new submissions. The site rechecks access when navigating, returning to a tab and periodically while open.

Then import [`database/20261224_accounts.sql`](database/20261224_accounts.sql), [`database/20261224_seller_workspace.sql`](database/20261224_seller_workspace.sql), [`database/20261224_seller_verification.sql`](database/20261224_seller_verification.sql), [`database/20261224_seller_onboarding.sql`](database/20261224_seller_onboarding.sql), and [`database/20261225_password_reset.sql`](database/20261225_password_reset.sql), in that order. Apply the password reset migration before deploying the updated API; it is also used to invalidate sessions after a reset.

Import [`database/20261225_chat.sql`](database/20261225_chat.sql) after the account and marketplace migrations to enable buyer–seller messages. Import [`database/20261225_order_management.sql`](database/20261225_order_management.sql) after the account, marketplace and seller workspace migrations to enable orders, addresses, discounts, reviews and support requests. Then import [`database/20261225_monnify_payments.sql`](database/20261225_monnify_payments.sql), even when online payment is disabled, followed once by [`database/20261230_bachs_payments.sql`](database/20261230_bachs_payments.sql), [`database/20261230_wallet.sql`](database/20261230_wallet.sql), and [`database/20261230_bachs_wallet_events.sql`](database/20261230_bachs_wallet_events.sql). Apply the wallet migrations before deploying the updated payment API. Existing payment rows are kept as Monnify payments. Local development prepares these tables automatically when the project's local database is available.

## Bachs checkout

Bachs is disabled by default. Add `BACHS_SANDBOX_API_KEY` and `BACHS_SANDBOX_WEBHOOK_SECRET` to the private PHP configuration or server environment; set `BACHS_MODE=sandbox`. Bachs requires a public HTTPS `APP_URL` for checkout return URLs, including in sandbox. Its CLI can forward sandbox webhooks to a local server, but the browser return URL still needs to be public. Restart the local server after changing `.env`.

Once the updated API and database migration are deployed, create a sandbox webhook destination at `https://YOUR_DOMAIN/api/payments?event=bachs_webhook` and subscribe to `checkout.completed`, `collection.succeeded`, `collection.failed`, `collection.underpaid`, `checkout.expired`, `refund.paid`, `dispute.created`, `dispute.updated`, and `dispute.lost`. Save that destination's signing secret in `BACHS_SANDBOX_WEBHOOK_SECRET`. Enable sandbox checkout with `BACHS_ENABLED=true` and test a complete payment and webhook delivery. Production has separate credentials and a separate webhook destination: configure `BACHS_LIVE_API_KEY` and `BACHS_LIVE_WEBHOOK_SECRET` and subscribe the live endpoint to the same events. `BACHS_API_KEY` is accepted as a fallback only when its key prefix matches the chosen mode. Bachs takes priority if both providers are enabled. Keep all secrets out of frontend code and Git.

Each Bachs checkout accepts one order price currency. A cart with products priced in different currencies must be checked out separately. Bachs may offer conversion and crypto payment methods according to the merchant's enabled settings; the verified amount stored by Vora is the original order value, not the customer's converted charge. A signed success event and an authenticated Bachs session check are both required before an order is marked paid. Underpayments, mismatched amounts, late payments and uncertain session creation need review. A failed attempt can leave the checkout open for another attempt. Do not retry an uncertain initialization blindly.

Schedule `VORA_LOCAL_DB_CONFIG=/absolute/path/to/public_html/api/config.php php /absolute/path/to/vora-market/scripts/reconcile-bachs.php` every five minutes from a full source checkout outside the public document root. The private configuration must include the database and credentials for each Bachs environment with unresolved payments. Reconciliation checks status and expired sessions; it does not mark a payment paid without a signed success webhook. Retain the Monnify cron and credentials while older Monnify payments require reconciliation. All item payments settle to the configured Bachs merchant account; this integration does not automatically split seller settlements or issue refunds.

## Monnify checkout

Monnify is disabled by default. Configure `MONNIFY_API_KEY`, `MONNIFY_SECRET_KEY`, and `MONNIFY_CONTRACT_CODE` in the protected PHP configuration or server environment. Use `MONNIFY_MODE=sandbox` and a browser-facing `APP_URL` for testing. Live checkout requires an HTTPS `APP_URL`. After testing, set `MONNIFY_ENABLED=true` to make new NGN checkouts use Monnify. Restart the local development server after changing `.env`; production can use the matching `monnify_*` entries in the private `public/api/config.php`. Never put the secret key in frontend code or commit it.

Set the Monnify transaction webhook URL to `https://YOUR_DOMAIN/api/payments?event=webhook`. Live webhooks require Monnify's signature and every event is verified with Monnify before payment is confirmed. A localhost URL cannot receive Monnify webhooks; use a publicly reachable HTTPS test endpoint when testing webhook delivery. The browser return also verifies payment, and the admin's Payments page can check an individual reference. Do not change the configured Monnify environment while payments in the old environment still need verification.

From a full source checkout kept outside the public document root, schedule `VORA_LOCAL_DB_CONFIG=/absolute/path/to/public_html/api/config.php php /absolute/path/to/vora-market/scripts/reconcile-monnify.php` every five minutes. The published site build does not contain the source checkout or this script. The referenced private configuration must contain the database and Monnify credentials; avoid putting secret values directly in the cron command. Reconciliation checks unresolved payments and releases reserved stock when Monnify confirms a failed or expired payment with no funds received. An uncertain initialization, partial payment, unexpected amount, late payment or reversal requires admin review. Do not retry an uncertain payment blindly.

A checkout collects the item total into the configured Monnify merchant account, including items from multiple stores. This implementation does not split settlements, credit seller wallets, calculate delivery fees, or issue refunds. Paid orders cannot be cancelled automatically; support must review cancellations and refunds. Arrange and confirm the marketplace's seller settlement and refund process before enabling live checkout.

## Local development

This workspace has an isolated MariaDB database in `.local/`. With SMTP settings in `.env`, local verification, password reset, and welcome emails use those settings. Set `APP_URL` to the browser-facing development URL (for example `http://localhost:5173`) so password reset links open the frontend. Without SMTP, the messages are written to `.local/verification-mail.log` for local testing; this private file contains reset links and codes. Restart `yarn dev` after changing mail settings. Run `yarn dev` to start it automatically and connect the PHP API. Its data and credentials are local and ignored by Git; it does not use or modify the DirectAdmin database. MariaDB server and client binaries must be installed.

Install the project dependencies, configure the existing PHP database connection, import the base schema and the migrations listed above, and run `yarn dev`. This starts Vite and a PHP development server so the catalog, admin dashboard, and waitlist use the same PHP/MySQL backend as production. PHP with PDO MySQL is required. Run `yarn build` to build the frontend; `yarn start` serves the build with the PHP backend.

## DirectAdmin setup

1. Create a MySQL database and database user in DirectAdmin. Grant the user all privileges on that database.
2. Open phpMyAdmin, select the database, and import [`database.sql`](database.sql) followed by the marketplace, accounts, seller workspace, seller verification, seller onboarding, password reset, chat, order management, Monnify payment, Bachs payment, and wallet migrations listed above, in that order.
3. Pull the `site-build` branch into `~/domains/voramarkets.com.ng/public_html` as described below. It includes the static site, PHP API, and `/admin/` page.
4. On the server, copy `public/api/config.example.php` to `public/api/config.php` and fill in the DirectAdmin database values. Set a long random `ip_salt` and `admin_token`, set `mail_from` to a valid sender address, and set `app_url` to the public HTTPS site URL. Configure the server’s PHP `mail()` transport before accepting registrations or password resets. This file is intentionally ignored by Git.
5. Copy `public/admin/config.example.php` to `public/admin/config.local.php`, fill in the same database values, choose an admin username, and add a password hash. Generate a hash with `php -r "echo password_hash('YOUR_PASSWORD', PASSWORD_DEFAULT), PHP_EOL;"`.
6. Make the upload directory outside the public document root writable by PHP (by default `storage/uploads` alongside `public_html`). The optional `media_dir` setting in `api/config.php` can point to another persistent directory outside the document root. Back up this directory with the database; uploaded images are not stored in Git. Configure PHP `upload_max_filesize` to at least `5M` and `post_max_size` to at least `6M` if the host does not honor `.user.ini`. PHP needs the Fileinfo extension.
7. Confirm PHP has PDO MySQL, OpenSSL and `allow_url_fopen` enabled. Open `https://voramarkets.com.ng/admin/` and sign in.

The signup endpoint is `/api/waitlist` and stores waitlist entries in MySQL. `/api/track` records page views; the admin dashboard groups views by country when DirectAdmin, Cloudflare, or a reverse proxy provides a country header. Visitors are represented by a salted hash rather than a raw IP.

## Updating the live site

GitHub Actions builds the frontend whenever `main` changes and publishes the result to `site-build`. On DirectAdmin:

```bash
cd ~/vora-market
git fetch origin site-build
git archive FETCH_HEAD | tar -x -C ~/domains/voramarkets.com.ng/public_html
```

The archive contains the PHP files, but it cannot contain your ignored `config.php` or `config.local.php`; those remain on the server across updates. Apache rewrite rules in `.htaccess` map `/api/waitlist` and `/api/track` to their PHP handlers.


### Wallet funding

The account profile has an NGN wallet and activity view. After the earlier payment migrations, apply `database/20261230_wallet.sql` and `database/20261230_bachs_wallet_events.sql`. The local dev script applies them when the user starts the development server. Wallet funding defaults to enabled when Bachs is enabled and its credentials, HTTPS application URL, and wallet tables are configured. An existing `BACHS_WALLET_ENABLED=false` or `bachs_wallet_enabled` value still disables it; enable it in **Admin → Payment gateways** or update the private server setting. Sandbox and live wallet entries are separate. The Bachs hosted checkout provides payment-specific instructions; the integration does not issue each Vora user a permanent deposit address.

From the source checkout on the hosting server, `VORA_LOCAL_DB_CONFIG=/absolute/path/to/public_html/api/config.php php scripts/enable-wallet.php live` applies both wallet migrations and enables Bachs wallet funding using the already configured live credentials. Use `sandbox` instead of `live` for a sandbox deployment. The command stores its settings alongside `public_html` and requires PHP and the web server to share access to that settings file.

A signed, verified success credits the requested NGN amount once. A refund or dispute event holds the entire original credit for manual review, even for a partial refund or a converted payment. It can make the wallet negative if the customer has already spent the credit. Review the payment in admin and the Bachs dashboard; releasing a held credit or issuing a refund is not automated. Review Bachs settlement and fee settings, because the wallet credits the requested NGN base amount. Seller payouts are not implemented. `php tests/bachs-checkout.php` exercises deposit, duplicate event, dispute, refund, and wallet purchase behavior using temporary tables on a running local MariaDB connection via `VORA_LOCAL_DB_CONFIG`.

If a successful event was missed, deploy the updated API, confirm the endpoint is subscribed to that event, then request a new delivery from the Bachs dashboard or run `VORA_LOCAL_DB_CONFIG=/absolute/path/to/public_html/api/config.php php scripts/replay-bachs-event.php live EVENT_ID`. Replay schedules a webhook delivery; it does not guarantee that the payment was credited. Check the delivery response and wallet status. Never manually insert a wallet credit from an unverified event.

### Managing payment gateways in admin

Sign in at `/admin/` and open **Payment gateways** to configure Bachs or Monnify and enable or disable wallet funding. Bachs has separate sandbox and live API key and webhook secret fields. Leave a credential blank to keep its existing value. The saved admin settings override the corresponding environment or `api/config.php` values; settings not saved through admin continue to use the existing configuration. Bachs takes priority if both gateways are enabled.

Admin-managed settings are stored in `storage/payment-gateways.json` alongside `public_html`, outside the web root. PHP must be able to write to that directory and read the resulting file, and the reconciliation cron user must also be able to read it. Keep this file private and back it up securely. The reconciliation commands above point `VORA_LOCAL_DB_CONFIG` to the deployed API config so they find the same settings. An optional `VORA_GATEWAY_CONFIG_DIR` environment variable can override the settings directory for all processes; keep it outside the web root. Retain credentials needed for unresolved payments; replacing a credential may prevent reconciliation or webhook verification of older payments.
