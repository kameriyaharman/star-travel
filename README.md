# Star Travels CRM

Leads, itineraries, bookings, supplier ledgers and settlement for Star Travels and its brands.
Laravel 13 (PHP 8.3) API, React 19 front end, MySQL. No Node, queue or Redis is needed on the server.

## Run locally

```
composer install && npm ci
cp .env.example .env && php artisan key:generate   # then fill DB_* and ADMIN_*
php artisan migrate --seed && npm run build
php artisan serve
```

`DEMO_DATA=true` loads sample trips, ledgers and logins on an empty database. Tests: `php artisan test`.

## Railway

The `Dockerfile` builds everything. Attach MySQL, mount a volume at `/app/storage/app` (payment proofs, bills, photos) and set `APP_KEY`, `APP_ENV=production`, `APP_URL`, `DB_*`, `ADMIN_*`. Migrations run at every start.

## Shared hosting (cPanel, Hostinger)

Needs PHP 8.3+ with pdo_mysql, gd, intl, mbstring, zip.

1. Build the package: `composer install --no-dev -o && npm ci && npm run build`, then upload everything except `node_modules` and `tests`.
2. Best: point the domain's document root to the `public` folder. If that is not possible, put the whole folder in `public_html`; the root `.htaccess` serves only `public`.
3. Create a MySQL database, copy `.env.example` to `.env`, fill it in. Set `APP_KEY` (`php artisan key:generate --show`) and a long random `SETUP_KEY`.
4. Open `https://your-domain/setup/SETUP_KEY` once, then empty `SETUP_KEY`.
5. Optional cron, every minute: `php /home/USER/path/artisan schedule:run`. Without it, waiting leads and reminders are processed whenever someone uses the CRM.

After changing `.env`, delete `bootstrap/cache/config.php` if it exists.

## Lead sources

Settings, Lead sources gives each website its own private address for enquiry forms and paid bookings. Meta Lead Ads and WhatsApp Cloud API use `/api/hooks/meta` with `META_VERIFY_TOKEN`, `META_APP_SECRET` and `META_PAGE_TOKEN`.
