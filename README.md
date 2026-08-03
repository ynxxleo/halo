# Halo / Contactless

Laravel 12 application for AI-assisted link-in-bio profiles, creator commerce, Contactless NFC cards, and platform administration.

## Requirements

- PHP 8.2+
- Composer 2
- MySQL 8.0+ or MariaDB 10.6+ (application default)
- SQLite is still available for isolated local tests

## Local setup

```bash
cp .env.example .env
composer install
php artisan key:generate
php artisan migrate --seed
php artisan storage:link
php artisan serve
```

Create the MySQL database and user first, then set their credentials in `.env`. Server administrators can adapt `database/mysql/create_database.sql.example`; shared-hosting users should create them through their hosting control panel.

Open `http://127.0.0.1:8000`.

## DirectAdmin deployment

For production installation, domain document-root configuration, MySQL setup, cron jobs, permissions, SSL, updates, and troubleshooting, see [Installing on DirectAdmin](docs/DIRECTADMIN_INSTALLATION.md).

Seeded accounts:

- Creator: `maya@halo.test` / `password`
- Administrator: `admin@halo.test` / `password`

Change both passwords outside local development.

## Implemented backend

- Session authentication, registration, logout, and password-reset email flow
- Role-gated admin middleware
- Profiles, themes, publishing, and ordered profile links
- Persisted Halo AI onboarding conversation and deterministic local draft generation
- Public profiles, link-click tracking, and email subscriptions
- Creator product CRUD with images, protected digital files, stock, and NGN integer pricing
- Storefront product routes, transactional order creation, line items, and inventory decrement
- Contactless card reservations, account association, activation, destination updates, tap counting, and NFC redirect URLs
- Admin reads and audited mutations for users, products, orders, cards, and support cases
- WhatsApp Cloud API onboarding, existing-user recognition, Halo account assistance, link updates, protected transaction documents, and single-use WhatsApp login OTPs
- MySQL-compatible migrations, factories, seed data, and feature-test scaffolding

All monetary values are stored as integer naira amounts. For example, `38500` represents `₦38,500`.

## Frontend conversion

- Blade views: `resources/views`
- Public CSS: `public/css`
- Public JavaScript: `public/js`
- Images: `public/assets`
- Original static source snapshot: `legacy-static`

Compatibility routes redirect old `.html` URLs to the Laravel routes where applicable.

## Paystack payments and creator withdrawals

Set `PAYMENT_DRIVER=paystack`, add the Paystack keys, and configure the signed webhook URL shown below. Halo then uses Paystack for paid plan upgrades, storefront orders, Nigerian bank resolution, transfer-recipient creation, and creator withdrawals. `PAYMENT_DRIVER=manual` remains available for local testing.

```dotenv
PAYMENT_DRIVER=paystack
PAYSTACK_PUBLIC_KEY=pk_test_replace_me
PAYSTACK_SECRET_KEY=sk_test_replace_me
PAYSTACK_BASE_URL=https://api.paystack.co
PAYSTACK_MINIMUM_WITHDRAWAL=1000
```

Set the Paystack dashboard webhook URL to `https://your-domain.example/webhooks/paystack`. Automatic creator transfers require a registered Paystack business with Transfers enabled, a sufficient Paystack balance, and transfer OTP disabled. Start with test keys before changing to live keys.

The application also defaults to `HALO_AI_DRIVER=local`. The onboarding flow is fully persisted and produces a deterministic draft without sending user data to a third party. A hosted AI provider can be connected behind that driver after its privacy, model, and cost requirements are chosen.

## WhatsApp Cloud API

Add these values to `.env`:

```dotenv
WHATSAPP_ACCESS_TOKEN=your_permanent_system_user_token
WHATSAPP_PHONE_NUMBER_ID=your_phone_number_id
WHATSAPP_VERIFY_TOKEN=choose_a_long_random_verification_secret
WHATSAPP_APP_SECRET=your_meta_app_secret
WHATSAPP_GRAPH_VERSION=v23.0
WHATSAPP_OTP_TEMPLATE=halo_login_otp
WHATSAPP_TEMPLATE_LANGUAGE=en_US
```

In the Meta app dashboard, configure the WhatsApp webhook callback as:

```text
https://your-domain.example/webhooks/whatsapp
```

Use the exact value of `WHATSAPP_VERIFY_TOKEN` as the webhook verification token and subscribe the webhook to `messages`. The production site must have HTTPS. Create and receive approval for an Authentication template named `halo_login_otp`; its code placeholder and copy-code button must accept the same OTP value.

Run the migrations and clear cached configuration after changing `.env`:

```bash
php artisan migrate --force
php artisan optimize:clear
php artisan config:cache
```

Users can then:

- message the business number to be recognized from their saved profile phone number;
- complete name, email, and bio onboarding over WhatsApp and receive a published Halo link;
- send a URL with an instruction such as “add my link” to update their profile;
- ask account, audience, order, revenue, and product questions through Halo;
- request a transaction document and receive a private, signed 30-minute CSV download;
- open `/login/whatsapp` on the web and receive a single-use, expiring OTP in WhatsApp.

Never expose the access token or app secret in browser JavaScript, logs, screenshots, or source control. Use a permanent system-user token in production and rotate it if it is ever disclosed.

## Production checklist

- Set `APP_ENV=production`, `APP_DEBUG=false`, and a strong `APP_KEY`
- Use PostgreSQL or MySQL and durable Redis-backed queues/cache
- Configure SMTP or a transactional email service
- Add the selected payment gateway and webhook signature verification
- Move private digital products to object storage with signed downloads
- Run queue workers and the scheduler under a process manager
- Enforce HTTPS, secure cookies, rate limits, backups, monitoring, and centralized logs
- Replace seeded credentials and configure administrator MFA/SSO
- Run `php artisan optimize` during deployment

## Verification status

The XAMPP PHP environment has run the migrations and full PHPUnit suite successfully. To verify another deployment, run:

```bash
composer install
php artisan migrate --force
php artisan test
php artisan route:list
```

Current result: **30 tests passed with 184 assertions**.
