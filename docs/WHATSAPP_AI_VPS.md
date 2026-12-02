# VPS deployment, cutover and rollback

The module remains in the existing Laravel app. A VPS is optional later infrastructure; no separate AI service or rewrite is required. Commands below describe a future approved deployment, not actions performed in this implementation session.

## Prepare the target

Use a supported Ubuntu LTS, Nginx, PHP-FPM/CLI compatible with composer.lock, MySQL, HTTPS certificates, restricted environment files, backups and log/host monitoring. Install the required PHP extensions and Composer dependencies against the target runtime. Point Nginx only at Laravel's `public/`; deny dotfiles and source/config files. Match upload/time limits to the documented bounded media settings. Secure SMTP, firewall, application/database users and provider credentials through the hosting administrator.

Start the VPS with the **database queue/cache** first. This avoids combining a host move with a queue migration. Preserve the exact release, PHP dependencies, APP_KEY, all encryption-key history if used, connection tokens, database and private files. Verify the [DirectAdmin acceptance checks](WHATSAPP_AI_DIRECTADMIN.md) on the target too.

## Consistent state and webhook cutover

Preserve together:

- Existing users/merchants/plans/subscriptions/products/orders/items/payment records and all `sales_*` tables.
- Conversation generations/fences, consent and customer aliases; webhook fingerprints, provider IDs and outgoing intent keys.
- Pending/failed database jobs and notification/verification intents; cache lock state or an explicitly quiesced restart.
- `.env`/original APP_KEY/provider settings, `storage/app/private`, `storage/app/public` and other existing uploads. Recreate the public storage symlink without exposing private files.

Before the move, lower DNS TTL where applicable, provision the destination certificate and verify access through a controlled test hostname. Rehearse backup restoration and measure transfer/restore time. Document who owns reconciliation and when rollback becomes unsafe.

1. Back up and verify the full database, private/public files and key/config custody. Keep a release manifest and counts of pending events/jobs, unknown sends, unpaid/paid orders and usage purchases. Never print credentials in the manifest.
2. Choose one authoritative writable database during transition. Disable the old worker-launch cron and stop any persistent workers gracefully. Wait for in-flight jobs/HTTP sends to finish; reconcile interrupted `sending` intents as unknown rather than resending.
3. Quiesce merchant/storefront writes for the final snapshot. Coordinate webhook intake explicitly: use an existing controlled HTTPS ingress that can route to the single authoritative receiver/database during the move, or a short maintenance response that causes providers to retry within their documented delivery window. Keep the original receiver available until routing is verified. Do not acknowledge an event that was not durably saved. Provider retry behavior is not an unlimited buffer: if the outage may exceed it, establish durable intake before proceeding.
4. Copy the final consistent database and uploads after writers stop; restore them on the target with the **same APP_KEY**. If the old receiver still accepted writes after the snapshot, transfer/reconcile that durable delta before allowing target workers. A snapshot alone cannot preserve later incoming events.
5. Configure the original public domain/HTTPS/webhook URL to reach the target. Verify the old host cannot continue writing or processing independently. DNS caches can still reach it; keep a deliberate retry/forwarding strategy until they expire. Do not operate two independent copies of the database.
6. Review pending migrations, run only approved additive migrations, rebuild configuration/view caches and verify database/private files/queue settings. Do not restore stale lock cache over active workers or clear locks while old workers may run.
7. Start one target worker and process controlled events. Confirm durable receipt, signature rejection, a pending payment reconciliation, consent/window behavior and no duplicate order/message/credit. Compare order/payment totals and pending-event/job counts with the manifest.
8. Enable normal target workers and merchant traffic after acceptance. Retain the old host stopped/read-only for the agreed rollback period. Monitor failures, unknown sends, queue age and provider callback delivery throughout.

## Optional Redis and Supervisor

After the database-backed VPS move is stable, install and secure Redis plus the PHP Redis extension matching CLI and FPM (`phpredis` is the configured default). A Predis package is not installed; choosing it requires an explicit compatible dependency installation. Redis persistence/backups and a shared lock store are required. Queue/cache/Redis connection definitions are already included in configuration.

Pause processing, drain the database sales queue, inspect failed jobs and durable pending intents, and stop old workers before changing drivers. Pending `jobs` rows do **not** automatically move into Redis. Drain or deliberately transfer them under an audited procedure, or keep the database driver until they are resolved.

```dotenv
QUEUE_CONNECTION=redis
SALES_QUEUE_CONNECTION=redis
CACHE_STORE=redis
SALES_CRON_WORKER=false
REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
REDIS_PASSWORD=
REDIS_QUEUE_RETRY_AFTER=240
SALES_JOB_TIMEOUT=110
```

`SALES_CRON_WORKER=false` prevents the scheduler from launching short sales workers. Keep the scheduler for hourly maintenance and unrelated app tasks. Remove any direct `sales:work` cron used on restricted hosting. Rebuild config caches before starting persistent workers; all workers must share the same database, Redis lock store, cache prefix, release and keys.

Example Supervisor program (replace paths and account; protect logs outside `public/`):

```ini
[program:halo-sales]
command=/ABSOLUTE/PHP /srv/halo/artisan queue:work redis --queue=sales-assistant --sleep=1 --tries=4 --timeout=110 --max-time=3600 --memory=256
directory=/srv/halo
user=HALO_APP_USER
numprocs=2
process_name=%(program_name)s_%(process_num)02d
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
stopwaitsecs=180
redirect_stderr=true
stdout_logfile=/var/log/halo/sales-worker.log
```

Two workers are an initial example, not a capacity recommendation. Increase only after MySQL/Redis multi-process tests and measured provider limits. Conversation cache locks serialize customers, database fencing invalidates expired AI workers, unique intents protect replays and unknown network outcomes remain held. This design does not promise exactly-once delivery across an external provider.

Monitor queue age/depth, failed jobs/events, token expiry, HTTP errors/rate limits, unknown sends, reservation expiry, payment reconciliation, disk growth, backups and provider invoices. The daily admin digest is supplemental; it is not uptime monitoring. Test restore and alert delivery periodically.

## Rollback

Prefer disabling messaging/automation while retaining the current database, payment reconciliation workers and additive schema. Keep the verified state intact.

- **Before target writes:** stop target workers, restore the verified snapshot/config/files to the old host if necessary, restore routing, confirm only old workers run and reconcile retried webhooks before resuming traffic.
- **After target writes/payments:** do not restore an old snapshot. It would discard paid orders, new consents, deduplication keys and pending jobs. Quiesce the target, export the latest authoritative state/delta, reconcile provider references, restore that current state on the rollback host, then switch routing and workers once.
- **Redis rollback:** stop writers/workers, drain or deliberately preserve pending Redis jobs, then switch to database. Reconcile durable inbox/outbox/verification intents. Simply changing the environment loses access to pending Redis work; recovery does not justify discarding it.
- Preserve APP_KEY and encrypted files/records. Do not run the sales migration `down` against retained data or use `migrate:fresh`. Leave new tables in place during a code rollback unless a reviewed archival/migration procedure explicitly removes them.

Validate webhook intake, paid totals, usage grants, original references, outgoing unknown holds and no double workers before reopening. Keep incident notes and audit records of manual reconciliation.
