# Vora Market

The public site is a Vite/React build. Production on DirectAdmin uses PHP and MySQL, so it does not require Laravel or Node on the server.

The marketplace reads published products from a shared catalog. Each active store has its own public page, and products can also appear in the marketplace. Sellers can upload JPG, PNG, or WebP product images and store banners up to 5 MB, or provide image URLs. New product prices use Nigerian naira (NGN); previously saved prices retain their currency until an admin changes them. Shoppers can browse products, save them locally, and place orders from their shopping bag. Checkout checks current prices and stock on the server and separates orders by store. When Monnify is configured and enabled, NGN checkout redirects to its hosted payment page and payment is verified server-side. Until then, checkout creates unpaid order requests and the buyer arranges payment with the seller. Delivery charges are arranged separately. Cryptocurrency payments remain inactive.

The buyer navigation includes a wallet preview. There is no wallet balance, ledger, funding, or payment integration yet; the NGN wallet is coming soon and crypto is inactive.

The saved-products page stores product links in the current browser; it is not connected to a buyer account. Signed-in shoppers can save delivery addresses, follow order requests, review delivered products and open one support request per order. Sellers can manage orders, customers, discount codes, store designs and support requests, and view recent order analytics. Support requests do not automatically issue refunds. The admin panel has separate pages for these features, catalog management, reports and the waitlist; admins can maintain private customer notes and saved addresses. Wallet balances, automatic seller payouts, refunds, AI selling, payment links and mobile apps still need to be built or integrated.

## Wallet direction

VoraMarket is intended to give both buyers and sellers multi-currency wallets. Buyers should be able to hold supported currencies, swap between them, and pay for products with a supported wallet balance. Sellers should receive the currency used for a purchase and choose whether to hold it or swap it into another supported currency. Swap and payment confirmation should show the amounts, exchange rate, and applicable fees.

NGN is the intended first currency. Other fiat currencies and cryptocurrencies may be added later; the coins and payment and swap providers have not been selected, and crypto remains inactive. The current buyer wallet is only a preview: real balances, swaps, wallet payments, seller receipts, and transaction history still need to be built and integrated.

## Vora assistant

Signed-in buyers and sellers can use the assistant from the header. Its current answers are guided, automated responses about existing VoraMarket features; it is not connected to an AI service. Conversation history and unread counts are kept in the current browser for the signed-in account and do not sync across devices.

The chat has an order-update presentation and unread badge, but order requests do not yet generate a persisted notification feed. The frontend can receive an order delivered for the signed-in seller as `window.dispatchEvent(new CustomEvent('vora:new-order', { detail: { accountId, orderId } }))`. This only updates an open browser session; persisted notification delivery is still needed for real notifications, including orders received while the user is away.

## Database migration

For an existing installation, import [`database/20261224_marketplace.sql`](database/20261224_marketplace.sql) into the same MySQL database used for the waitlist. The migration creates new tables and preserves existing waitlist signups and visit records. It can be run again without resetting the waitlist setting.

For a new installation, import [`database.sql`](database.sql) first, then the marketplace migration. The waitlist starts closed. In `/admin/`, use the **Waitlist** setting to open or close it. While it is open, visitors can only access the home page and waitlist signup; other pages and their APIs are limited to a signed-in admin. Direct page requests are checked by PHP before the app is served, and visitors are redirected to the home page. The Monnify webhook continues to receive and verify payment events. Closing the waitlist restores public access, retains existing signups and stops new submissions. The site rechecks access when navigating, returning to a tab and periodically while open.

Then import [`database/20261224_accounts.sql`](database/20261224_accounts.sql), [`database/20261224_seller_workspace.sql`](database/20261224_seller_workspace.sql), [`database/20261224_seller_verification.sql`](database/20261224_seller_verification.sql), [`database/20261224_seller_onboarding.sql`](database/20261224_seller_onboarding.sql), and [`database/20261225_password_reset.sql`](database/20261225_password_reset.sql), in that order. Apply the password reset migration before deploying the updated API; it is also used to invalidate sessions after a reset.

Import [`database/20261225_chat.sql`](database/20261225_chat.sql) after the account and marketplace migrations to enable buyer–seller messages. Import [`database/20261225_order_management.sql`](database/20261225_order_management.sql) after the account, marketplace and seller workspace migrations to enable orders, addresses, discounts, reviews and support requests. Then import [`database/20261225_monnify_payments.sql`](database/20261225_monnify_payments.sql), even when online payment is disabled, to enable order and payment tracking. Local development prepares these tables automatically when the project's local database is available.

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
2. Open phpMyAdmin, select the database, and import [`database.sql`](database.sql) followed by the marketplace, accounts, seller workspace, seller verification, seller onboarding, password reset, chat, order management, and Monnify payment migrations listed above, in that order.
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
