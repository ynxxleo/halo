# WhatsApp AI on DirectAdmin

Use this with [the application installation guide](DIRECTADMIN_INSTALLATION.md). Start on a separate staging subdomain, database, private storage, encryption key and fictional merchant accounts. Do not point staging at the production database or copy customer conversations into it. Production deployment/migration remains a separately approved operation.

## Hosting checks

Confirm with the hosting provider:

- PHP CLI and web PHP are compatible with this Laravel 12 app (PHP 8.2+); identify the **actual absolute CLI executable path**. Do not assume `/usr/bin/php` or `/usr/local/bin/php`.
- MySQL 8+/compatible MariaDB with InnoDB transactions, foreign keys, JSON support and `utf8mb4`.
- `curl`, OpenSSL, Fileinfo, mbstring, PDO MySQL and Laravel-required extensions; outgoing HTTPS to Meta, OpenAI and Paystack and allowed Meta media hosts.
- Cron every minute, maximum process runtime, CLI memory allowance, simultaneous processes, database connections and disk quota. Web PHP's limits do not prove the CLI limits.
- `storage` and `bootstrap/cache` writable by the hosting account, with the document root pointing only to `public/`.
- SMTP timeout/reliability and private log rotation/backups.

`php artisan sales:diagnose` prints PHP_BINARY, memory/execution limits, extension/database/schema/private-storage/lock checks and `pcntl` availability without credentials or provider calls. Its local atomic-lock check is not a multi-process MySQL concurrency test. It cannot establish cron frequency or provider egress. Avoid sharing a full config dump because unrelated settings can include secrets.

No Redis, Node server, Docker, root, Supervisor, shell `flock`, GPU or persistent process is needed. If SSH/Composer is unavailable, use DirectAdmin Terminal or a provider-run install. A compatible release artifact may be built with `composer install --no-dev --prefer-dist --optimize-autoloader` against the target PHP platform and uploaded; verify extensions/platform requirements on the host. Do not expose an HTTP endpoint that runs Artisan or accepts shell commands.

## Isolated mock staging

1. Prepare the staging database and document root using the existing installation guide. Back up any existing staging data. Use a new staging APP_KEY; never regenerate an existing production key.
2. Install the development branch and compatible dependencies. Review `php artisan migrate:status` and the pending migration SQL on staging. The sales migration only creates new tables, but other pending repository migrations also need review.
3. Set the normal staging database/session/email configuration, then add:

```dotenv
APP_ENV=staging
APP_DEBUG=false
APP_URL=https://staging.YOUR-DOMAIN
DB_CONNECTION=mysql
QUEUE_CONNECTION=database
CACHE_STORE=database
SALES_ASSISTANT_ENABLED=true
SALES_SIMULATOR_ENABLED=true
SALES_WHATSAPP_PROVIDER=mock
SALES_AI_PROVIDER=mock
SALES_SIMULATOR_AI_PROVIDER=mock
SALES_PAYMENT_PROVIDER=mock
SALES_QUEUE_CONNECTION=database
PAYMENT_DRIVER=manual
MAIL_MAILER=log
SALES_MONTHLY_VOICE=5
SALES_MONTHLY_IMAGES=5
SALES_ADMIN_ALERTS_ENABLED=false
DB_QUEUE_RETRY_AFTER=240
SALES_HTTP_TIMEOUT=20
SALES_JOB_TIMEOUT=110
SALES_MAX_ATTEMPTS=4
SALES_MEDIA_DISK=local
```

Keep all provider keys empty for this first pass. Staging mail must use a controlled test transport; log mail can contain order/customer content, so restrict and rotate its logs. The disposable smoke script uses array mail instead.

4. On the selected staging install only:

```bash
php artisan optimize:clear
php artisan migrate --force
php artisan storage:link
php artisan config:cache
php artisan sales:diagnose
```

Replace `php` with the detected executable when using DirectAdmin. Do not run `migrate:fresh`, `reset`, production seeders or generate a new key during an upgrade.

5. Register fictional merchants normally. Use the simulator walkthrough in [the module guide](WHATSAPP_AI.md). Run `php artisan sales:work` for immediate local processing, or wait for cron. Test two merchants and verify that each inbox/catalogue/export is isolated.

## Minute cron and bounded processing

When PHP `proc_open`/process execution is allowed, configure a single DirectAdmin cron every minute:

```cron
* * * * * /ABSOLUTE/HOST/PHP /home/ACCOUNT/domains/STAGING-DOMAIN/halo/artisan schedule:run >> /home/ACCOUNT/halo-scheduler.log 2>&1
```

Replace both absolute paths. The log must be outside the public web root and rotated. DirectAdmin often supplies minute/hour/day fields separately: enter the five schedule fields there and only the executable/arguments in its command box.

Laravel 12 loads `routes/console.php`: it schedules `sales:work` every minute and `sales:maintain` hourly. Existing application schedules continue. Do not also schedule another worker for the `sales-assistant` queue.

If PHP subprocess/shell execution is disabled but DirectAdmin can execute PHP CLI cron commands, bypass `schedule:run` **for this module**:

```cron
* * * * * /ABSOLUTE/HOST/PHP /home/ACCOUNT/domains/STAGING-DOMAIN/halo/artisan sales:work --max-time=45 >> /home/ACCOUNT/halo-sales-worker.log 2>&1
7 * * * * /ABSOLUTE/HOST/PHP /home/ACCOUNT/domains/STAGING-DOMAIN/halo/artisan sales:maintain >> /home/ACCOUNT/halo-sales-maintain.log 2>&1
```

`sales:work` calls Laravel commands in the same PHP process; it does not invoke a shell or `flock`. Use this pair **instead of** scheduling those module commands through `schedule:run`. Arrange any unrelated application schedules separately with the provider. If CLI cron itself is unavailable, manual worker runs permit staging testing; unattended live messaging is blocked until the host provides a supported execution mechanism.

Worker defaults and relationships:

| Setting | Default / behavior |
| --- | --- |
| Worker launch lock | Database cache lock, 240 seconds; duplicate launch exits successfully |
| Scheduler overlap lock | 4 minutes for worker launch; 10 minutes for maintenance |
| Conversation lock | 180 seconds, shared by all workers; durable fencing protects stale AI work |
| Worker max-time | 45 seconds, capped at 60; checked **between jobs**, not a hard process deadline |
| Worker max-jobs | 20 per launch; memory threshold 128 MB |
| Provider HTTP timeout | 20 seconds; environment range 5–20 for Meta/OpenAI calls |
| Job timeout | 110 seconds; environment range 90–120 |
| Queue retry_after | 240 seconds; must exceed the longest job timeout |
| Retries | Up to 4; backoff 30, 120, 600 seconds; rich sends avoid ambiguous replay |
| Media preparation | Separate job pass before AI composition |

A worker can run approximately max-time plus one job timeout (155 seconds by default), with startup/recovery overhead. Ask the provider to permit at least a 180-second CLI process window and adequate memory, then measure it. This is a starting compatibility target, not a capacity guarantee. One worker processes jobs serially; high traffic can exceed shared-hosting capacity. For a media-enabled pilot, allow room beyond the worker’s 128 MB recycling threshold (for example a 256 MB PHP limit) and measure peak memory on your real files. This is an implementation sizing estimate, not a tested hosting guarantee. Ten incoming files per day at the 8 MB maximum retained for seven days require about 560 MB just for media; add database, product files, logs and backup space. No local AI inference or GPU is used.

Without `pcntl_alarm`, Laravel cannot enforce its usual hard job alarm. Bounded HTTP calls and assistant deadlines reduce work, but do not prove a process cannot hang in DNS, storage, SMTP or database operations. Test the real host's kill limits. If it kills jobs too early or cannot keep the retry/lock windows safe, keep live AI disabled and use mock/manual testing until the provider changes the limits or move to a VPS.

With minute cron, the first response can wait up to the cron interval plus backlog and provider latency. A checkout can span several jobs; a backlog, retry, overlap hold or long job can add multiple minutes. This is not a real-time messaging guarantee.

## Recovery and diagnostics

```bash
php artisan sales:diagnose
php artisan sales:recover
php artisan sales:work --max-time=45
php artisan sales:maintain
php artisan queue:failed
```

Recovery scans durable pending events, pending notification/verification intents and conversation work. Lost queue dispatch does not lose the source event. Interrupted sends/email become `unknown`; they require reconciliation and are not blindly resent. Terminal failed webhook events have an authenticated administrator retry action and audit record. For native Laravel failed jobs, inspect the sanitized failure and original source state before an explicit `queue:retry <uuid>`; do not retry every job indiscriminately or delete the failed-job history as a recovery step.

The feature switch disables new AI/customer activity. Reconciliation workers must keep running for existing payments even while messaging is paused. `sales:maintain` continues reservation release and retention with the feature disabled. Turning cron off can strand payments, reservations and deletions until it resumes.

Troubleshooting:

| Symptom | Check / action |
| --- | --- |
| Simulator missing | Non-production APP_ENV, simulator flag, feature flag, active account and configuration cache |
| No reply | Enabled settings, latest customer timestamp/window, opt-out/human hold, plan entitlement, usage quota, pending jobs, cron and failed events |
| Repeated worker overlap message | Verify previous worker/process is still active; allow TTL recovery after a crash. Do not clear live locks globally |
| Wrong CLI PHP | Use the provider's absolute compatible binary for Composer, cron and Artisan |
| Queue retries too soon | Keep database/Redis retry_after above job timeout; verify loaded configuration after cache rebuild |
| Unknown send or payment initialization | Inspect original reference/provider delivery evidence; resolve deliberately. No new send/payment is generated automatically |
| Media rejected | Private disk, supported MIME/hash/size, Meta host allowlist, quotas and OpenAI configuration |
| Voice blocked with USD cap | Transcription has no configured supported cost estimator; review pricing/control policy before changing the cap |
| No follow-up | Explicit OPT IN, active rule, owned approved static text template, no hold/opt-out, due time, daily cap and relevant cart/payment/stock state |
| Connection health error | Token expiry/revocation, permissions, app configuration and reconnect; never paste tokens into support logs |

## Staging acceptance before production approval

- [ ] Backups of the selected MySQL database and private files can be restored; APP_KEY custody is documented.
- [ ] Additive migration applies on the actual host without changing existing accounts/products/orders; inspect indexes/foreign keys.
- [ ] Cron executes one bounded worker, overlap attempts exit, jobs drain, deliberate failures appear and recovery works.
- [ ] Two independent worker processes cannot duplicate a final-unit purchase, confirmed order, payment receipt or usage credit. Verify MySQL lock behavior, not only SQLite tests.
- [ ] Malformed signatures, duplicates, timestamp/history cases, tenant crossing, STOP and takeover behave as documented.
- [ ] Full product/order/payment flow passes with official Meta test assets and Paystack test keys; no live funds or customer PII.
- [ ] Mobile/tablet/desktop, dark mode, keyboard access, errors, inbox scroll, signup popup, manual reply and export/delete are checked in a browser.
- [ ] Provider configuration and approvals pass [the live-provider checklist](WHATSAPP_AI_PROVIDERS.md).
- [ ] Privacy, consent, retention, digital delivery, support ownership, monitoring and invoice reconciliation are approved operationally.
- [ ] An operator reviews the exact code, migrations, environment changes, rollback and planned production action; user approval is obtained before deployment.

No host-side acceptance checkbox above was performed by the local implementation session.
