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

This is a tested Git candidate, not confirmation of a live deployment. The production server account, application path and pull/deployment mechanism still need to be confirmed. No production command, migration or feature activation has been performed while preparing it.

`SALES_ASSISTANT_ENABLED` and `SALES_SIMULATOR_ENABLED` remain false by default. Provider credentials and hosting acceptance must be configured deliberately. The simulator remains blocked in production. Do not enable live automation merely by pulling this branch.

After an authorized deployment connection is available, inspect the server's current Git revision, dirty state, PHP/runtime, migration status and backups. Deploy the exact reviewed commit, apply only reviewed additive migrations, rebuild caches, verify recovery/cron and smoke-test the existing application and new authenticated routes. Preserve APP_KEY, production environment, uploads, queues and financial records. Never run database resets or seed production data.

See [DirectAdmin rollout](WHATSAPP_AI_DIRECTADMIN.md), [provider setup](WHATSAPP_AI_PROVIDERS.md) and [rollback](WHATSAPP_AI_VPS.md).
