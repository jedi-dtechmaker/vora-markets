# Vora Market

The public landing page is a Vite/React build. Production on DirectAdmin uses PHP and MySQL, so it does not require Laravel or Node on the server.

## DirectAdmin setup

1. Create a MySQL database and database user in DirectAdmin. Grant the user all privileges on that database.
2. Open phpMyAdmin, select the database, and import [`database.sql`](database.sql).
3. Pull the `site-build` branch into `~/domains/voramarkets.com.ng/public_html` as described below. It includes the static site, PHP API, and `/admin/` page.
4. On the server, copy `public/api/config.example.php` to `public/api/config.php` and fill in the DirectAdmin database values. Set a long random `ip_salt` and `admin_token`. This file is intentionally ignored by Git.
5. Copy `public/admin/config.example.php` to `public/admin/config.local.php`, fill in the same database values, choose an admin username, and add a password hash. Generate a hash with `php -r "echo password_hash('YOUR_PASSWORD', PASSWORD_DEFAULT), PHP_EOL;"`.
6. Confirm PHP has PDO MySQL enabled. Open `https://voramarkets.com.ng/admin/` and sign in.

The signup endpoint is `/api/waitlist` and stores waitlist entries in MySQL. `/api/track` records page views; the admin dashboard groups views by country when DirectAdmin, Cloudflare, or a reverse proxy provides a country header. Visitors are represented by a salted hash rather than a raw IP.

## Updating the live site

GitHub Actions builds the frontend whenever `main` changes and publishes the result to `site-build`. On DirectAdmin:

```bash
cd ~/vora-market
git fetch origin site-build
git archive FETCH_HEAD | tar -x -C ~/domains/voramarkets.com.ng/public_html
```

The archive contains the PHP files, but it cannot contain your ignored `config.php` or `config.local.php`; those remain on the server across updates. Apache rewrite rules in `.htaccess` map `/api/waitlist` and `/api/track` to their PHP handlers.
