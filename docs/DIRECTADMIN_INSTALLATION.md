# Installing Halo / Contactless on DirectAdmin

This guide deploys the Halo / Contactless Laravel 12 application to a DirectAdmin hosting account.

The application is configured to use MySQL by default. Its connection is defined in `config/database.php`, while credentials are read exclusively from environment variables. MySQL stores accounts, profiles, Halo conversations, products, orders, Contactless cards, sessions, cache data, queued jobs, support tickets, and audit logs.

## 1. Server requirements

Before uploading the application, confirm that the hosting plan provides:

- PHP 8.2 or newer (PHP 8.3 is recommended)
- MySQL 8.0+ or MariaDB 10.6+
- Composer 2
- SSH access (recommended)
- PHP extensions: `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `filter`, `hash`, `mbstring`, `openssl`, `pdo`, `pdo_mysql`, `session`, `tokenizer`, and `xml`
- Permission to run cron jobs

In DirectAdmin, open **Account Manager → PHP Settings** or **Select PHP Version** and choose PHP 8.2 or 8.3. Enable the extensions listed above.

If Composer or SSH is unavailable, ask the hosting provider to enable them. A vendor folder generated on a computer with a different operating system or PHP version should not be uploaded as a substitute.

## 2. Prepare the domain and SSL

1. Add the domain or subdomain in **Account Manager → Domain Setup**.
2. Open **Account Manager → SSL Certificates**.
3. Select **Get automatic certificate from ACME Provider** (Let's Encrypt).
4. Include the domain and `www` hostname if both will be used.
5. Enable **Force SSL with HTTPS redirect** after the certificate is issued.

Examples in this guide use:

```text
https://yourdomain.com
```

Replace `yourdomain.com` and `USERNAME` with the actual values for the DirectAdmin account.

## 3. Create the production database

1. Open **Account Manager → MySQL Management**.
2. Select **Create New Database**.
3. Create a database and database user with a strong, unique password.
4. Save the complete names shown by DirectAdmin. They are commonly prefixed with the account username, for example:

```text
Database: USERNAME_halo
User:     USERNAME_halo
Host:     127.0.0.1
Port:     3306
```

DirectAdmin may use `localhost` instead of `127.0.0.1`. Use the host value displayed by the panel or supplied by the hosting provider.

Do not import application tables manually. Laravel migrations create and version the complete schema later.

The repository includes `database/mysql/create_database.sql.example` for VPS or dedicated-server administrators who have MySQL `CREATE DATABASE` and `CREATE USER` privileges. Replace its example password before running it:

```bash
mysql -u root -p < database/mysql/create_database.sql.example
```

Do **not** run that script on normal DirectAdmin shared hosting. DirectAdmin must create the prefixed database and user through **MySQL Management**.

## 4. Upload the application

The preferred application location is outside `public_html`:

```text
/home/USERNAME/domains/yourdomain.com/halo
```

Upload the project there using SFTP, Git, or DirectAdmin File Manager. The uploaded folder must contain `artisan`, `composer.json`, `app`, `bootstrap`, `config`, `database`, `public`, `resources`, `routes`, and `storage`.

Do not upload local-only or sensitive files:

```text
.env
.git
node_modules
storage/logs/*
```

If deploying with Git over SSH:

```bash
cd /home/USERNAME/domains/yourdomain.com
git clone YOUR_REPOSITORY_URL halo
cd halo
```

## 5. Point the domain to Laravel's public folder

Only the contents of Laravel's `public` directory may be web-accessible. The application source and `.env` file must not be exposed.

### Preferred method: custom document root

Ask the server administrator or hosting provider to set the domain's document root to:

```text
/home/USERNAME/domains/yourdomain.com/halo/public
```

Some DirectAdmin installations expose this setting under **Domain Setup → Document Root Override**. The exact label depends on the host's DirectAdmin configuration.

### Alternative method: symbolic link

If custom document roots are unavailable and SSH symbolic links are permitted:

1. Ensure `public_html` contains no files that need to be preserved.
2. Rename the existing directory as a backup:

```bash
cd /home/USERNAME/domains/yourdomain.com
mv public_html public_html_backup
ln -s halo/public public_html
```

Do not copy the complete Laravel project into `public_html`.

### Restricted-hosting fallback

If the provider allows neither a custom document root nor a symbolic link:

1. Keep the Laravel project in `/home/USERNAME/domains/yourdomain.com/halo`.
2. Copy only the contents of `halo/public` into `public_html`.
3. Edit `public_html/index.php`. Change all project-relative paths so the maintenance file, Composer autoloader, and Laravel bootstrap file resolve through the `halo` directory.

Replace:

```php
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) require $maintenance;
require __DIR__.'/../vendor/autoload.php';

(require_once __DIR__.'/../bootstrap/app.php')
    ->handleRequest(Request::capture());
```

with:

```php
if (file_exists($maintenance = __DIR__.'/../halo/storage/framework/maintenance.php')) require $maintenance;
require __DIR__.'/../halo/vendor/autoload.php';

(require_once __DIR__.'/../halo/bootstrap/app.php')
    ->handleRequest(Request::capture());
```

Preserve the rest of the original `index.php`, including the `use Illuminate\Http\Request;` statement and `LARAVEL_START` definition.

Keep `public_html/.htaccess` from the application's `public` folder. This fallback requires copying newly added public assets into `public_html` after every deployment.

## 6. Install Composer dependencies

Connect over SSH and run:

```bash
cd /home/USERNAME/domains/yourdomain.com/halo
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
```

If `composer` is not in the command path, DirectAdmin commonly provides one of these alternatives:

```bash
php /usr/local/bin/composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
php composer.phar install --no-dev --prefer-dist --optimize-autoloader --no-interaction
```

Use the host's PHP 8.2/8.3 binary if plain `php` selects an older version. The exact command varies by provider; examples include `php83`, `/usr/local/php83/bin/php`, or `/usr/local/php83/bin/php-cli`.

## 7. Create the production environment file

Create `.env` from the provided example:

```bash
cd /home/USERNAME/domains/yourdomain.com/halo
cp .env.example .env
```

Edit `.env` and use production values:

```dotenv
APP_NAME="Halo"
APP_ENV=production
APP_KEY=
APP_DEBUG=false
APP_URL=https://yourdomain.com

APP_LOCALE=en
APP_FALLBACK_LOCALE=en
APP_FAKER_LOCALE=en_NG

LOG_CHANNEL=stack
LOG_STACK=single
LOG_LEVEL=warning

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=USERNAME_halo
DB_USERNAME=USERNAME_halo
DB_PASSWORD="REPLACE_WITH_THE_DATABASE_PASSWORD"
DB_CHARSET=utf8mb4
DB_COLLATION=utf8mb4_unicode_ci
DB_TIMEOUT=10

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_ENCRYPT=true
SESSION_PATH=/
SESSION_DOMAIN=null
SESSION_SECURE_COOKIE=true

CACHE_STORE=database
QUEUE_CONNECTION=database
FILESYSTEM_DISK=public

MAIL_MAILER=smtp
MAIL_HOST=mail.yourdomain.com
MAIL_PORT=465
MAIL_USERNAME=hello@yourdomain.com
MAIL_PASSWORD="REPLACE_WITH_THE_EMAIL_PASSWORD"
MAIL_ENCRYPTION=ssl
MAIL_FROM_ADDRESS=hello@yourdomain.com
MAIL_FROM_NAME="${APP_NAME}"

HALO_AI_DRIVER=local
PAYMENT_DRIVER=paystack
PLATFORM_CURRENCY=NGN
PAYSTACK_PUBLIC_KEY=pk_test_replace_me
PAYSTACK_SECRET_KEY=sk_test_replace_me
PAYSTACK_BASE_URL=https://api.paystack.co
PAYSTACK_MINIMUM_WITHDRAWAL=1000
```

Important:

- Never commit or place `.env` inside `public_html`.
- Keep `APP_DEBUG=false` in production.
- Quote passwords containing spaces, `#`, or other special characters.
- Copy the complete database and username values shown by DirectAdmin; do not remove the `USERNAME_` prefix.
- `DB_CONNECTION=mysql` selects the MySQL connection in `config/database.php`.
- `utf8mb4` supports full Unicode, including emoji used in creator profiles.
- Keep `DB_SOCKET` and `MYSQL_ATTR_SSL_CA` unset unless the hosting provider supplies those values.
- `PAYMENT_DRIVER=paystack` enables paid plans, storefront checkout, bank verification, and creator transfers. Use Paystack test keys until the entire flow has been tested.
- `HALO_AI_DRIVER=local` uses the built-in deterministic onboarding flow and does not contact a hosted AI provider.

In the Paystack dashboard, configure the webhook URL as `https://YOUR-DOMAIN/webhooks/paystack`. Keep the secret key server-side. For automatic creator withdrawals, the Paystack business must be registered, Transfers must be enabled and funded, and **Transfer OTP** must be disabled under Paystack transfer preferences. Halo validates the webhook HMAC signature before changing any payment or withdrawal record.

Generate the application encryption key:

```bash
php artisan key:generate --force
```

## 8. Set writable permissions

Laravel must be able to write to `storage` and `bootstrap/cache`:

```bash
cd /home/USERNAME/domains/yourdomain.com/halo
chmod -R 775 storage bootstrap/cache
```

On shared hosting, files should normally remain owned by the DirectAdmin account user. Do not use `chmod -R 777`.

If permission errors continue, ask the host which web-server group is used rather than changing ownership blindly.

## 9. Test MySQL, create the schema, and link storage

Clear any configuration copied or cached during deployment:

```bash
php artisan config:clear
```

Confirm that Laravel can reach the DirectAdmin MySQL database:

```bash
php artisan db:show --database=mysql
```

The output should identify the expected MySQL database. If this command reports `Access denied`, `Connection refused`, or `could not find driver`, stop and correct the database settings before migrating.

Run the migrations:

```bash
php artisan migrate --force
```

Create the public storage link for uploaded product images:

```bash
php artisan storage:link
```

The normal production migration command intentionally does not seed demo accounts. If this is a private staging installation and demo data is required, use:

```bash
php artisan migrate --seed --force
```

The included seed data creates these test-only accounts:

```text
Creator:       maya@halo.test / password
Administrator: admin@halo.test / password
```

Never deploy those credentials to a public production site. If seeding was used, immediately change or remove the demo accounts.

## 10. Cache the production configuration

After `.env` is complete and migrations succeed:

```bash
php artisan optimize:clear
php artisan optimize
```

Run these commands again whenever routes, configuration, or Blade views change.

## 11. Configure scheduled tasks

In DirectAdmin, open **Advanced Features → Cron Jobs** and add a job that runs every minute:

```cron
* * * * * cd /home/USERNAME/domains/yourdomain.com/halo && /usr/local/bin/php artisan schedule:run >> /dev/null 2>&1
```

Replace `/usr/local/bin/php` with the PHP 8.2/8.3 CLI path supplied by the host.

The merchant WhatsApp sales module schedules its own bounded, locked `sales:work` worker through the scheduler. Follow [its staging and cron guide](WHATSAPP_AI_DIRECTADMIN.md), including the direct-cron alternative when PHP subprocess execution is unavailable. Do not add a second worker cron for the `sales-assistant` queue.

If unrelated application jobs use the default queue, a separate bounded worker can process only that queue:

```cron
* * * * * cd /home/USERNAME/domains/yourdomain.com/halo && /usr/local/bin/php artisan queue:work --queue=default --stop-when-empty --max-time=45 --max-jobs=20 --tries=3 --timeout=90 >> /dev/null 2>&1
```

Confirm the host’s execution limits before enabling cron. The sales module requires no persistent process manager; higher traffic can move to the documented VPS queue setup.

## 12. Verify the installation

Run the following checks over SSH:

```bash
php artisan about
php artisan db:show --database=mysql
php artisan migrate:status
php artisan route:list
php artisan config:show database
```

Verify that `config:show database` reports `mysql` as the default connection. In **DirectAdmin → MySQL Management → phpMyAdmin**, the selected database should contain tables including:

```text
users
profiles
links
products
orders
order_items
contactless_cards
onboarding_messages
sessions
cache
jobs
migrations
```

Then test these browser flows:

1. Open `https://yourdomain.com`.
2. Register a new creator account.
3. Complete the Halo onboarding conversation.
4. Publish the generated link-in-bio page.
5. Add, edit, and remove a product.
6. Open the public storefront in a private browser window.
7. Create a test order and confirm it is marked pending while the manual payment driver is active.
8. Reserve a Contactless NFC card and confirm it appears in the dashboard.
9. Sign in through `/admin/login` with a real administrator account.
10. Request a password reset and confirm that the email arrives.

Run automated application tests before a production release:

```bash
php artisan test
```

Tests may temporarily clear or create data in their configured test database. Confirm that `phpunit.xml` uses a separate testing database before running them on a production server.

## 13. Updating the application

Put the site into maintenance mode:

```bash
cd /home/USERNAME/domains/yourdomain.com/halo
php artisan down --retry=60
```

Deploy the new source using Git or SFTP, then run:

```bash
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
php artisan migrate --force
php artisan storage:link
php artisan optimize:clear
php artisan optimize
php artisan up
```

If deployment fails, run `php artisan up` to make the previous application accessible before troubleshooting.

## 14. Backups

Configure DirectAdmin backups for:

- The MySQL database
- The `.env` file
- `storage/app`, including uploaded product and profile files
- Any user-uploaded content stored outside the application directory

Test restoration periodically. A backup that has never been restored should not be considered verified.

## 15. Troubleshooting

### HTTP 500 error

Check:

```bash
tail -n 100 storage/logs/laravel.log
php artisan about
```

Confirm that `.env` exists, `APP_KEY` is set, dependencies are installed, and `storage` plus `bootstrap/cache` are writable.

### HTTP 403 or directory listing

The domain is probably pointing to the project root rather than `halo/public`, or `public/.htaccess` is missing. Correct the document root and confirm that Apache rewrite rules are enabled.

### Routes return 404

Confirm that `public/.htaccess` was uploaded and that the domain uses Laravel's `public` directory. Then run:

```bash
php artisan optimize:clear
php artisan route:list
```

### `Vite manifest not found`

This project currently serves its frontend assets directly from `public/css`, `public/js`, and `public/assets`; it does not require an npm/Vite build for the current frontend. Confirm that all three directories were uploaded.

### `could not find driver`

Enable the PHP `pdo_mysql` extension for the same PHP version used by the website and CLI.

### Database connection refused or access denied

Recheck `DB_HOST`, the prefixed DirectAdmin database/user names, and the database password. On some DirectAdmin hosts, change `DB_HOST=127.0.0.1` to `DB_HOST=localhost`. Clear cached configuration after changing `.env`:

```bash
php artisan config:clear
php artisan config:cache
```

Then retry:

```bash
php artisan db:show --database=mysql
```

### Laravel still reports SQLite

The application default is now MySQL, so this normally means old configuration is cached or the wrong `.env` file is being read:

```bash
php artisan optimize:clear
php artisan config:show database
```

Confirm that the production `.env` contains `DB_CONNECTION=mysql` and that `.env` is in the same directory as `artisan`.

### Unknown database

The database has not been created in DirectAdmin, or `DB_DATABASE` is missing the account prefix. Create it in **MySQL Management**, copy the exact displayed name into `.env`, and clear the configuration cache.

### MySQL character or emoji errors

Keep these settings in `.env`:

```dotenv
DB_CHARSET=utf8mb4
DB_COLLATION=utf8mb4_unicode_ci
```

New migrations will then create compatible tables. Existing incorrectly encoded tables must be converted by a database administrator before production data is added.

### Uploaded images do not load

Run:

```bash
php artisan storage:link
```

Confirm that the web root contains a working `storage` symbolic link to `storage/app/public`. Some restricted shared hosts require the provider to enable symbolic links.

### CSS or JavaScript does not load

Confirm `APP_URL` uses the correct HTTPS domain and that `public/css`, `public/js`, and `public/assets` are present. Clear browser and Laravel caches.

### Composer reports the wrong PHP version

The SSH shell and website may use different PHP versions. Use the host's PHP 8.2/8.3 CLI executable explicitly for both Composer and Artisan commands.

## Production readiness notes

The application structure supports production deployment, but the following integrations must be completed before processing real customer transactions:

- Live Paystack keys, a registered Transfers-enabled business, and a tested signed webhook
- Production SMTP or a transactional email service
- A hosted AI provider if the local Halo onboarding driver is insufficient
- Private object storage and signed URLs for paid digital downloads
- Monitoring, error reporting, rate limiting, and off-server backups
- Administrator MFA or SSO
