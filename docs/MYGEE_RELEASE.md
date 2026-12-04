# mygee.ng Git release candidate — 2 December 2026

Branch: `release/whatsapp-ai-mygee-20261202`.
Verified GitHub main baseline: `fbe9db57f2e507c725028f9c5c0ded82cf60b1e4`.

This candidate contains the native WhatsApp AI sales assistant, its additive migration, dashboard and administrator interfaces, provider adapters, tests and operating guides. Pre-existing discovery, taxonomy, KYC, profile and withdrawal edits are excluded. No environment file, private key, local database, uploaded customer file or dependency directory is included.

## Validation of this isolated candidate

- PHPUnit: **115 tests, 588 assertions passed**.
- Disposable database-queue staging smoke: passed, including migrations, catalogue, voice/image fixtures, cart, exact confirmation, mock payment isolation and opt-out.
- Signup JavaScript syntax: passed.
- Source credential/file scan and tracked whitespace checks: passed.
- Added `tests/Unit/.gitkeep` so the empty directory referenced by PHPUnit exists in fresh Git checkouts.

The earlier development workspace record includes four tests from unrelated work, so its historical total of 119 tests / 606 assertions differs from this isolated release.

## Deployment state

The tested implementation was pushed to GitHub at commit `3c5da7d7a097351f101470b6e63dd3c7f09be1ee` on the release branch above. The user authorized deployment to `mygee.ng` through Git.

Production terminal output reviewed on 4 December 2026 confirms deployment of `e12909f4da6f45979b7b86f0e849dcedd4e89411`: all source/runtime preservation groups passed, route and view caches built, the single sales-assistant migration completed, and the new domain's public directory switched to the release's public directory. Existing database settings, encryption key, services, mail, cache, queues, sessions and persistent storage were preserved. The original installation remains in place. Direct SSH access has not been established.

All `sales:diagnose` checks passed on the actual PHP 8.3 host, including extensions, migrations, database, durable queue/cache, private storage and atomic cache locking. CLI `pcntl` is available; subprocess support is unavailable. The CLI memory limit is 128 MB. Provider egress, sustained process limits, real queue delivery and cron execution remain unverified.

External HTTP checks confirmed home, `/up`, `/login` and module assets return 200; the guest assistant route redirects to login. Requests for `.env` and Git metadata return 403; deployment scripts and application logs return 404. The original Halo site's HTTPS health endpoint still returns 200 with certificate verification enabled.

The latest HTTPS check for `mygee.ng` fails because the server presents a self-signed certificate. Issue a trusted certificate covering this domain and verify HTTPS and its redirect before launch acceptance. Certificate verification was not bypassed for application requests. Authenticated/browser acceptance and registration/observation of the direct cron remain outstanding.

`SALES_ASSISTANT_ENABLED` and `SALES_SIMULATOR_ENABLED` remain false by default. Provider credentials and hosting acceptance must be configured deliberately. The simulator remains blocked in production. Do not enable live automation merely by pulling this branch.

Continue with certificate issuance, direct-cron setup and authenticated smoke checks. For later upgrades, inspect the server's current Git revision, dirty state, PHP/runtime, migration status and backups. Deploy the exact reviewed commit, apply only reviewed additive migrations, rebuild caches and verify recovery/cron. Preserve APP_KEY, production environment, uploads, queues and financial records. Never run database resets or seed production data.

See [DirectAdmin rollout](WHATSAPP_AI_DIRECTADMIN.md), [provider setup](WHATSAPP_AI_PROVIDERS.md) and [rollback](WHATSAPP_AI_VPS.md).

## MyGee branding update

The subsequent branding commit changes the platform's visible name to **MyGee** and installs both original logo images supplied by the user. Shared logo markup covers navigation, authentication, dashboards, preloaders, chat avatars, footers and favicons, with light/dark variants; transactional email uses the dark mark with an absolute asset URL. User-facing assistant text, messages and download names are updated. Existing customer/merchant content, routes, database/cache/payment identifiers and historical migrations are retained. New merchant assistant settings default to MyGee through the model, without updating existing records.

`php scripts/rebrand-mygee.php prepare` targets only the deployed production domain. It saves a private environment backup and expected continuity hashes, changes the application and sender display names, and pins the active cache, Redis and session namespaces. After `config:cache`, `verify` requires unchanged runtime identity except the authorized sender name. `restore` restores the saved environment if verification fails; rebuild configuration afterward. No migration, cache flush, key generation or legacy environment update is required. Rebuild route/view caches for the changed pages and response text.

Validation: 132 PHPUnit tests / 623 assertions passed with a disposable key; all Blade templates compiled; home, login and error templates rendered with both original logo URLs; changed PHP/JavaScript syntax and whitespace checks passed. A disposable application/SQLite integration run verified branding and namespace preservation, rejection of an unexpected database change, exact environment restoration and private backup permissions. Browser visual QA remains unavailable because the browser connection fails during initialization. The branding update still requires the hosting terminal pull and cache/configuration steps before it can be confirmed live; trusted HTTPS and observed cron remain outstanding.

## Existing-installation preparation helper

scripts/prepare-existing-release.sh takes EXISTING_APP, NEW_RELEASE and HTTPS_ORIGIN arguments. It prepares a separate checkout from an existing Halo installation. It validates Git ancestry and application code, compares the effective encryption key to the environment, requires standard local storage and transactional MySQL tables, and creates private database and source/upload backups outside the application. Credentials stay in an owner-only temporary client option file, removed on exit. It then prepares a private production environment, shares existing persistent storage, isolates compiled views, and checks runtime continuity in a separate PHP process. It does not run migrations or switch a web root.

Focused validation: 17 PHPUnit tests / 35 assertions cover environment preservation, option-file escaping, private file permissions, changed database/encryption detection, persistent-path continuity and guarded mail-template path comparison. Two disposable shell integration scenarios cover successful preparation, interrupted dump cleanup and prevention of configuration after dump failure. The existing application suite remains the separately recorded validation of the feature itself.

After the mail-path fix, the full isolated application suite passed: **132 tests / 623 assertions**, using a disposable test encryption key supplied to PHPUnit. No production environment or data was used.

Laravel's default `mail.markdown.paths.0` contains the absolute release directory. When this is the only mail difference, verification can map that single default path back to the source path in its comparison copy. The runtime configuration and original baseline hashes remain unchanged. This requires the same installed Laravel version/reference and identical published and fallback template manifests. Custom/additional paths, changed mail credentials/sender/theme, changed template content, unreadable directories and template symlinks still block verification. Private deployment files are written atomically with owner-only permissions.

If an earlier preparation stopped at the mail continuity check after creating the release environment and storage links, do not rerun preparation. From the new checkout, use `php scripts/release-continuity.php source-reference EXISTING_APP PRIVATE_BACKUP` followed by `php scripts/release-continuity.php verify NEW_RELEASE PRIVATE_BACKUP` in separate processes. The first command requires all current source runtime hashes to match the original private backup before adding the source/framework reference. A successful verification permits continuing the already-authorized reviewed additive migration and domain switch; it does not perform either operation itself.

These are online backups: the database snapshot and file archive are not a coordinated point-in-time snapshot while the existing site continues accepting writes. Archive/compression validation is not a restore test. A coordinated hosting snapshot is preferable when a full rollback involving database/files restoration is required; an additive module rollout preserves the existing application, database and live persistent files in place. Never automatically restore an old database snapshot after new financial records have arrived. Dumps made with --databases contain database-selection statements and require deliberate target review before any restore.

The client options follow the official [MySQL dump manual](https://dev.mysql.com/doc/refman/8.4/en/mysqldump.html) and [MariaDB dump manual](https://mariadb.com/docs/server/clients-and-utilities/backup-restore-and-import-clients/mariadb-dump). Host execution and actual restore acceptance remain separate checks.

## WhatsApp AI marketing redesign — 5 December 2026

The public home, assistant, pricing and contact pages now use the new MyGee visual system and three original generated campaign images. Existing prices, plan forms, contact handling and authenticated destinations are preserved. Both development and clean-release pages/assets were backed up before editing. The guarded updater archives the actual current server pages before checkout, supports automatic failure recovery, and creates a private page-only restore command. See [brand assets, deployment and validation](MYGEE_NEXTGEN_BRAND.md) and [exact image prompts](mygee-nextgen-prompts.json).

Validation remains 132 application tests / 623 assertions passed; all views compile and the homepage's asset references resolve. Three additional disposable shell integration tests passed for page backups, manual restore, forced-failure recovery and dirty-state refusal. Browser and actual server execution remain unconfirmed. No automation flag, database migration or provider setup is changed.

The latest hosting diagnostics confirm the preceding MyGee branding commit is active. The marketing updater stopped before checkout because Git reports seven storage housekeeping files deleted beneath the intentionally shared storage symlink. Its follow-up guard now recognizes only this exact layout, verifies the destination against the original private backup, rejects staged/other changes and incoming storage-tree changes, and rechecks the link around checkout/recovery. Ten disposable shell integration tests pass, including preserved upload/session/log sentinels during update, manual page restore and forced-failure recovery. Actual marketing deployment still awaits the hosting terminal rerun.

## Marketing rollout verification and host compatibility

Production output confirms marketing commit `4a0cb841f6f91a4145bce87fda6f07cc4bbe18c9` was applied, with validated page/environment/runtime archives and preserved runtime identity. The public home, assistant, pricing, contact, login and health endpoints return HTTP 200. The original Halo HTTPS health check still passes. The new CSS/JS/WebP assets initially return 403 because checkout inherited the private umask; the installer now publishes only these public files with standard read/traversal modes and restores original archived modes during recovery. A standalone CLI repair fixes the existing deployment and its saved page restore without a Git checkout or data/configuration changes.

A jailed-shell `/dev/fd` error skipped the incoming-path precheck in the deployed helper; the replacement uses a checked, private NUL-delimited file. Eighteen disposable integration checks cover the host compatibility fixes, failure recovery, private/public modes and symlink rejection. Trusted HTTPS still fails because the presented certificate covers the server hostname rather than the domain. The live permission repair, browser acceptance and cron/provider acceptance remain outstanding.

The standalone permission repair subsequently passed on the actual host, including the private restore-script correction, without changing the active application revision or environment/database/storage link. External checks now confirm all four marketing pages, login and health return HTTP 200. The CSS, JavaScript and three WebP images also return 200 with correct content types and exact source SHA-256 matches. Trusted HTTPS still fails the hostname check; certificate installation and browser/cron/provider acceptance remain pending.

## Requested marketing-page revert

The user requested reverting the recent public redesign. The home, product, pricing and contact view sources are restored exactly to the preceding MyGee branding release (`f09a1dbb20148193c103eb711d898839be466937`), preserving the earlier G logo and application naming. Unused campaign/layout files remain available; no application logic, environment, schema, persistent storage or customer records are reverted. The local development copies of those four pages are restored from the verified pre-redesign workspace archive so their earlier local edits are preserved.

The existing private page-restore script is the server rollback path. Its checksum checks, shared-storage guard, permission-preserving archive extraction and compiled-view rebuild were validated previously. This page-only restore leaves the active server revision unchanged and creates intentional local view differences; review these before the next Git update. Hosting restore execution and subsequent HTTP checks remain pending.
