# WhatsApp AI sales: implementation and migration plan

## Inspection (2026-11-27)

The application is Laravel 12.64.0 (`^12.0`), PHP `^8.2`; the local CLI is PHP 8.3.33. The frontend is server-rendered Blade with existing public CSS/JavaScript, with no Node build. First-party source inventory: 188 PHP/JS/CSS files across app, routes, config, database, resources, tests and public assets. No project AGENTS.md was found. The working tree already contains unrelated, uncommitted work; preserve it. Never use migrate:fresh, reset, production seeders or production deployment in this task.

### Reuse and boundaries

| Existing component | Use |
| --- | --- |
| User/session authentication and admin middleware | Merchant identity comes from authenticated user; admin control is role gated |
| Profile and Product | Live business identity and authoritative catalogue; integer naira, NGN |
| Order and OrderItem | Real WhatsApp sales appear in normal merchant sales; metadata stores source and conversation |
| PaystackService and PaystackPaymentProcessor | Existing authorized payment/settlement flow; no new wallet |
| Plan.features and Plan.limits | Explicit WhatsApp entitlement and configurable quotas |
| AuditLog | Administrative and takeover audit without credentials or transcript copies |
| Database queue/jobs/failed_jobs/cache_locks | Durable asynchronous work and locks on DirectAdmin |
| layouts.dashboard/admin and app.css | Native responsive merchant and administrator interfaces |

The existing `whatsapp_conversations` table is platform onboarding/account assistance, uniquely keyed by phone. It cannot safely store merchant/customer sales conversations. Keep its route, credentials and OTPs intact. Add a separate signed sales webhook and merchant-owned connections. Existing catalogue has no structured product-variant or delivery-rate subsystem; do not invent sizes, colours, delivery charges, virtual accounts, team memberships or stock. Missing facts require merchant configuration or human attention. Existing checkout decrements stock without a row lock; the new sales adapter must lock and revalidate products. Existing Paystack verification handles payment amount/currency, but new sales reconciliation must additionally bind reference to conversation and prevent mock settlement.

## Architecture decisions

1. Add a namespaced `SalesAssistant` module inside Laravel, using built-in HTTP/validation/encryption/queues only. Default feature off; mock providers and simulator restricted to local/testing/staging. Simulator orders remain in isolated module cart data and never alter normal orders, balances or inventory.
2. Store encrypted merchant tokens on connections; hide secrets from serialization. Resolve live merchant using both verified WABA/Messaging account ID and phone-number ID, including business-scoped customer IDs. No model/customer supplied tenant selector.
3. Signed webhook reception stores immutable encrypted event payloads and a SHA-256 deduplication key before acknowledging. Periodic recovery dispatches unprocessed events if queue insertion fails. Deduplicate each provider message separately too.
4. Database cache locks serialize a conversation. Persist generation/revision and recheck it after external computation. Human takeover invalidates pending AI work. Never hold a database transaction across an AI/Meta/Paystack request. Outbound intents are persisted before sending. Ambiguous timeouts are held for review, never blindly resent.
5. Strict AI tool allowlist, server validation and tenant-scoped queries. AI cannot confirm orders or payments. A backend-produced immutable quote and exact `CONFIRM <code>` customer message authorize checkout. Price/cart/stock changes invalidate the quote. Lock inventory and create the order in one transaction. Use integer naira throughout, converting to kobo only in Paystack.
6. Conversation context is bounded; knowledge uses limited relevant records. Treat knowledge, documents and all messages as data, never privileged instructions. Do not expose arbitrary SQL, URLs, scripts, provider credentials or customer email/address to AI unnecessarily.
7. Subscription limits fail closed for live access. Reserve request/token budget before external calls; record actual usage. Costs require configured rates, never fabricated pricing. Respect opt-outs, 24-hour window and approved templates.
8. DirectAdmin cron starts a bounded worker with a database-backed overlap lock. HTTP timeout < job timeout < database retry_after. No Redis, root, flock or daemon required. Future Redis support is configuration plus required PHP client dependency.

## Additive database migration plan

Use new `sales_*` tables with tenant foreign keys, unique provider message IDs, connection/customer identity uniqueness and indexed status/time fields: connections, assistant settings, knowledge/FAQ/documents, conversations, messages (including delivery state), webhook events, carts/quotes, usage, tool executions, templates, followups, explicit restock requests, identity aliases, verified payment receipts, durable notifications, operations alerts, usage-purchase snapshots and integration settings. Sessions, consent and human takeover state live on conversations; media metadata lives on messages. Reuse existing orders/items/products/plans/audit. No backfill or edits to existing rows are required. Order attribution lives in existing JSON metadata (`source=whatsapp_ai`, `sales_conversation_id`). A separate unique cart-to-order binding prevents duplicate orders.

Before staging migration: back up database and private files, preserve APP_KEY, run tests on isolated SQLite and migration SQL review; run actual MySQL checks on staging before live cutover. Apply `php artisan migrate --force` only on the selected staging install. Rollback only the new feature migration when it contains no records to retain; otherwise disable the feature and leave tables intact. Production migration is a separately authorized operation.

## Phases and validation gates

- [x] Inspect application, document reuse and additive schema plan.
- [x] Foundation: flags, schema, provider contracts, explicit tenant context; migration and isolation tests.
- [x] WhatsApp: connection/onboarding adapters, signed durable ingestion, delivery/outbox, simulator; signature/replay/window tests.
- [x] AI: mock and OpenAI Responses tools, settings and knowledge; injection/usage/tool tests.
- [x] Commerce: live catalogue, carts/quotes, confirmed orders and verified payments; price/stock/idempotency/mock isolation tests.
- [x] Dashboard: overview, inbox/manual takeover, knowledge, settings, analytics, staging simulator; authorization/render tests.
- [x] Advanced: bounded media, consent followups, plan/admin controls, retention/export; validation and access tests.
- [x] Local delivery: regression suite, isolated durable-queue smoke, DirectAdmin/Meta/OpenAI/payment runbooks, health diagnostics, VPS cutover/rollback.
- [ ] External release: real DirectAdmin/MySQL multi-process checks, browser QA, approved Meta assets/coexistence and live-provider acceptance, then separately authorized deployment.

## External acceptance gates

Live Meta signup/coexistence needs the user's approved app/configuration, Tech Provider eligibility, business verification, advanced permission access, HTTPS webhook configuration, merchant authorization and provider tests. Code cannot confer approval or eligibility. Live OpenAI and Paystack calls require credentials, configured model/rates and sandbox acceptance. DirectAdmin CLI path, extensions, cron frequency, MySQL locking, limits and outbound HTTPS must be measured on the real host. Shared hosting cron response latency is typically up to the cron interval plus backlog/provider time, not real time. Document any unfinished behavior explicitly in the delivery record.

## Additional decisions recorded during implementation

9. Keep context generation (human/cart consent invalidation) separate from worker fencing. A newly claimed worker must not invalidate an otherwise current confirmation quote; an expired worker still cannot mutate or send under a newer fence.
10. Preserve all ordered carts rather than reusing a single cart row. Repeated purchases get a fresh quote/reference while late callbacks retain the original order binding.
11. Treat ambiguous provider POST outcomes as operator holds. Read/status callbacks reconcile known attempts; no speculative second order/payment/send is created. Incoming STOP/echo revocations are applied on durable receipt ahead of older queued replies.
12. Resolve BSUID/phone aliases only from verified integration events, retaining opt-out state. Invalid live timestamps never substitute receipt time to open a service window. Historical imports remain processed/no-action records.
13. Voice/image preparation is a separate bounded queue pass. The assistant has a bounded provider/tool loop and deadline; long-lived workers and Redis remain optional. The direct cron alternative does not require PHP shell/process spawning.
14. Reconcile existing funds even after messaging/plan access is disabled. Persist a unique verified provider receipt and durable customer/merchant notification intents; late paid orders with expired inventory holds require review.
15. Sell optional admin-configured usage through the existing Paystack billing account, using immutable purchase snapshots and idempotent grants. Credits expire at the next calendar-month boundary, do not carry over or bypass entitlement/spend controls, and are separated by test/live provider mode. No wallet or payment custody subsystem is added.
16. Static approved templates and explicit customer consent gate automated follow-ups. Requested product-specific restock subscriptions are checked after stock returns and again before sending. Dynamic components, unsupported product variants, team assignment, dedicated virtual accounts and full coexistence edit/revoke synchronization are not claimed.
17. Keep private checkout details out of model history and erase duplicate cart details with configured history retention. Preserve minimum financial bindings for late reconciliation; existing order/legal retention requires an operational policy.

For the final implementation status, verification record, known limitations and source documentation, see [WHATSAPP_AI.md](WHATSAPP_AI.md). Checkbox completion above refers to implemented/local-tested phases, not live-provider approval.

18. Verification triggers distinguish an early browser return, a later signed charge-success event and a new customer verification request. Processing an unpaid return must not deduplicate away a later successful payment. Usage purchase state is monotonic when verification beats initialization, and disputed grants have an audited admin hold.
19. Validate event time against durable receipt time, independently of queue delay. Record provider consent time separately from receipt/audit time; withdrawal wins equal-second ties.
