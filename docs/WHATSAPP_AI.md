# Halo WhatsApp AI sales assistant

Implementation record: 28 November 2026. Branch: `feature/whatsapp-ai-sales`.

This is a native Laravel module using the existing merchant, product, order, plan, Paystack, email and dashboard systems. It defaults to disabled. Nothing in this work deploys to production or migrates the existing application database.

- [Architecture and migration plan](WHATSAPP_AI_PLAN.md)
- [DirectAdmin staging, cron and release checks](WHATSAPP_AI_DIRECTADMIN.md)
- [Meta, OpenAI and Paystack configuration](WHATSAPP_AI_PROVIDERS.md)
- [VPS migration and rollback](WHATSAPP_AI_VPS.md)
- Environment template: [`.env.example`](../.env.example)

## Delivery status

Implemented and exercised with isolated data: additive schema; provider interfaces and mock providers; signed durable webhooks; ordered database queue processing; tenant authorization; merchant connection management; server-side signup adapter; OpenAI Responses tools; bounded business knowledge and conversation context; catalogue/search/images; carts and explicit checkout confirmation; existing Order/OrderItem integration; Paystack initialization and verification adapters; stock reservations and expiry; signed receipts/downloads; human takeover; dashboard settings/inbox/analytics; secure media processing; consented follow-ups and requested restock alerts; subscription quotas; usage purchases; administrator operations, alerts and audit records; privacy export/deletion/retention; recovery/diagnostic commands.

The automated suite tests live adapters with HTTP fakes. The disposable staging smoke uses actual database queue jobs and mock providers, including voice/image fixtures. See the dated verification record below. These checks do **not** establish that a live Meta account, payment account or hosting plan is ready.

Release gates still open:

- Real DirectAdmin MySQL migrations, row locking, worker limits, outbound HTTPS and cron acceptance. Local tests used SQLite; simultaneous independent MySQL processes have not been tested.
- Live Meta app approval, signup, token lifecycle, eligible Business App coexistence/history, real devices, templates, images and delivery callbacks.
- OpenAI project/model availability, language quality, token rates, transcription/vision acceptance and provider privacy settings.
- Paystack test-account end-to-end checkout/webhook/settlement acceptance, then separately approved live cutover.
- Visual, responsive and accessibility QA in a browser. The in-app Browser runtime could not initialize (`Cannot redefine property: process`); no visual browser pass is claimed. Blade route/render tests passed.

Capability boundaries: Halo has no structured variants, sizes/colours, authorized team membership assignment or dedicated virtual-account engine. Those requests return unavailable information or a human handoff. No variant/account/team subsystem has been invented. Knowledge uploads support UTF-8 `.txt` only (64 KB), not PDF/Word ingestion. Image understanding describes uncertain characteristics and uses catalogue tools; it is not a visual similarity index. Voice replies/TTS are not implemented (optional in the brief). Product messages requiring a linked Meta catalogue and dynamic template variables/buttons are not implemented; public catalogue image messages, eligible checkout reply buttons and text fallback are supported. Create/edit templates in WhatsApp Manager, then sync them to Halo. No automatic customer refunds or payment screenshot approval exists.

## Architecture and reused components

Runtime detected: Laravel **12.64.0**, PHP **8.3.33** locally; composer requires PHP `^8.2` and Laravel `^12.0`. Blade, public CSS and vanilla JavaScript require no separate frontend server/build. No new Composer dependency was added.

```mermaid
flowchart LR
    Meta[Signed Meta webhook] --> Inbox[Encrypted durable inbox]
    Inbox --> Queue[Database queue]
    Cron[DirectAdmin minute cron] --> Worker[Bounded Laravel worker]
    Queue --> Worker
    Worker --> Context[Conversation lock and fencing]
    Context --> AI[Mock or OpenAI Responses]
    AI --> Tools[Validated tenant tools]
    Tools --> Store[Existing products and orders]
    Context --> Outbox[Durable outgoing intent]
    Outbox --> Sender[Mock or Meta Cloud API]
    Paystack[Signed Paystack event] --> Verify[Queued authoritative verification]
    Verify --> Store
```

Merchant identity is the authenticated User in dashboard requests and the verified phone-number ID **plus** WABA/Messaging account ID for webhooks. AI arguments never select a merchant. Payment reconciliation uses a persisted order/purchase reference, not webhook metadata as authorization. Existing `/webhooks/whatsapp` remains the separate platform onboarding/login integration; sales uses `/webhooks/whatsapp-sales` and separate app settings.

Services are in `app/Services/SalesAssistant`, queued jobs in `app/Jobs/SalesAssistant`, controllers in `app/Http/Controllers/SalesAssistant`. Existing `PaystackService` gets an optional no-retry mode for sales calls; existing callers keep their behavior. Existing Paystack processing supports a no-email flag so durable module notifications prevent repeated notifications. Sales orders use `metadata.source=whatsapp_ai` and retain the normal merchant order dashboard and settlement path.

## Additive schema

Migration: `2026_11_27_000001_create_sales_assistant_tables.php`. It creates new tables only; no existing account/product/order row is changed or backfilled.

| Table | Purpose and important constraints |
| --- | --- |
| sales_connections | Tenant credentials, phone ID unique, WABA, expiry, connection health; encrypted token hidden from serialization |
| sales_settings | One merchant configuration; assistant, checkout, delivery, business hours and follow-up rules |
| sales_knowledge | Merchant FAQs/policies/instructions and private text documents |
| sales_conversations | Unique connection/customer, human mode, context generation, worker fence, service window and consent |
| sales_customer_aliases | Unique connection/HMAC identity alias linking verified phone and business-scoped IDs |
| sales_messages | Encrypted content/metadata, unique intent key and provider identity, actor, delivery state, response time |
| sales_webhook_events | Encrypted durable event, unique fingerprint, processing status and attempts |
| sales_carts | Versioned items/private checkout details/quote; unique nullable order binding; old carts retained for later reconciliation |
| sales_usage | Unique metering key, response key, request/token reservations, actual usage and configured-rate estimates |
| sales_tool_executions | Unique operation, argument hash, encrypted result, optional owned product reference for analytics |
| sales_templates | Unique connection/name/language, approval status and supported static components |
| sales_followups | Consent-gated schedules, deduplication key and pending/queued/held state |
| sales_restock_subscriptions | Explicit product-specific notification request; unique customer/product |
| sales_platform_settings | Singleton feature pause, model, spend cap and configurable usage packages |
| sales_usage_purchases | Tenant payment snapshot, unique request/reference/provider transaction, verified credit grant and expiry |
| sales_payment_receipts | Unique order/reference/provider transaction; verified NGN amount |
| sales_notifications | Unique order/kind/recipient email delivery intent |
| sales_alerts | At most one operations digest per administrator per day, counts only |

Foreign keys, indexed tenant/status/time fields and unique keys enforce the main replay boundaries. Existing orders/items, subscriptions, audit logs, jobs, failed jobs, cache and lock tables are reused. `APP_KEY` protects encrypted database fields and onboarding job payloads; preserving it is mandatory during moves/restoration.

## Merchant walkthrough

1. On an isolated staging install, enable the feature and simulator; sign in as a fictional merchant and open **WhatsApp AI**.
2. **Connection**: create the mock connection. Live merchants use Meta Embedded Signup after the provider acceptance steps.
3. **AI settings**: enable the assistant, choose tone/name/length/emojis, business hours, human resume policy, automatic orders/payments, media settings and delivery/pickup rules. Resume `0` means manual approval. Uncertain payment/delivery, deletion, disconnection, opt-out and identity conflict holds require manual resolution.
4. **Business knowledge**: add FAQs, policies and UTF-8 text documents. The current profile supplies business identity; product prices, stock and orders are always read from Halo.
5. **Simulator**: use a fictional customer ID. Submit `Show products`, `ADD <product-id> 1`, `DETAILS Fixture Buyer | buyer@example.test | | digital`, then `CHECKOUT`.
6. Review the backend-produced summary. Send its exact `CONFIRM <code>` (or the supported confirmation reply button) within 15 minutes. Quotes are invalidated by cart, price, delivery or takeover changes. Voice/image interpretation cannot authorize checkout.
7. Mock checkout stores a simulated order only. Use **Verified payment** to update that simulated state; it creates no real Order, payment receipt, stock decrement or balance entry.
8. Inspect the inbox, take over and reply manually. The AI pauses automatically. Resume explicitly after resolving any hold. Export/delete controls are merchant-owned.
9. Test duplicate, failed send and expired-window scenarios; audio/image scenarios use named mock fixtures. Enable voice/images in settings and grant nonzero quotas before testing them. Jobs run when the staging worker/cron executes; refresh the inbox afterward.

The simulator is available only when its flag is enabled **and** `APP_ENV` is `local`, `testing` or `staging`. It cannot be enabled in production by its flag alone. Select the merchant by signing in as that staging account; there is no unsafe customer-supplied merchant selector. `SALES_SIMULATOR_AI_PROVIDER=openai` optionally tests paid AI text against fictional mock conversations; the default stays mock, and mock media remains fixture-based.

## Commerce and message safeguards

Cart quantities/prices/totals/delivery fees come from backend records. Physical orders require an explicitly configured delivery zone or configured pickup. Addresses remain customer-supplied; no geocoding/deliverability promise is made. An exact later inbound confirmation binds the owned conversation, delivered summary, quote revision, context generation, current stock and price. Product rows lock in ID order and the existing Order/items and stock decrement commit together. Replayed confirmation cannot create another order. A subsequent purchase creates a new cart and retains old payment bindings.

Unpaid stock reservations expire after `SALES_RESERVATION_HOURS` (24 by default); hourly maintenance restores stock once. A verified late payment becomes paid with `needs_attention`, and automatic digital delivery is held for merchant review. Payment reference, NGN amount/currency and provider transaction ID are checked before receipt creation. No message, screenshot or model output can mark a payment paid.

Outgoing intents are committed before HTTP calls. Each claim rechecks entitlement, consent, service window, human state and generation. An unknown delivery outcome pauses automation without blind resending. A message already accepted/in flight before takeover cannot be recalled. Later callback statuses can reconcile it without downgrading read/delivered state. Definite unsupported rich-message errors use a persisted text fallback; ambiguous failures do not create a second send. Public product images must be fetchable by Meta; long checkout summaries use text.

Only valid integer customer event timestamps, validated against durable webhook receipt time, open the 24-hour window. Up to five minutes of future clock skew is clamped to receipt time. Missing/malformed/larger-future live timestamps are retained and held; history/statuses/merchant echoes never open the window. Old arrivals cannot move activity backward. STOP revokes automation conservatively at durable reception, and an older OPT IN cannot undo a newer consent change. Provider event time orders consent separately from receipt/audit time; withdrawal wins when events share a second, so a new opt-in must have a later timestamp.

## Quotas, spending and analytics

Administrators configure existing plan prices/features and WhatsApp allowances. Live messaging needs an active plan with `whatsapp_ai` and a current active subscription when subscription records exist (explicit admin plan assignments can have no subscription row); analytics needs `whatsapp_analytics`. Supported monthly limits are responses, tokens, voice requests, image requests, automated orders and connected numbers. Explicit zero grants no included allowance. No subscription prices are seeded/hardcoded.

A distinct response key counts one customer reply across tool rounds; each provider request and its tokens remain recorded separately. Budget reservations include uncertain requests, so failures cannot silently overrun limits. Usage shows an 80% response warning in the merchant overview. Admin token rates must match the selected model. Estimates are not invoices. A configured platform USD cap blocks unpriced live calls; voice calls are blocked under that cap because the implementation does not estimate transcription charges from unsupported rates. Apply provider project budgets as a separate operational control. Changing models requires updating rates.

Administrators can offer up to three usage packages, with a server-selected naira price and response/token/voice/image/order credits. No package is active by default. A paid purchase is the unique positive credit record and usage/order records track consumption under the merchant lock. Credits expire at the start of the next calendar month after successful verification; they do not carry over and do not enable an expired plan or bypass platform controls. Changing a package leaves paid snapshots intact. Test-key credits are excluded when switching to live keys; test purchases are not available in production. Unknown initialization is scheduled once for read-only verification after a three-minute recovery delay and can be explicitly rechecked against the original reference. It is never automatically initialized again. Refunds/chargebacks for usage purchases require an operator review. Administrators can hold/release verified credits with an audit reason; held grants are excluded from future allowance calculations while consumed usage and payment evidence remain intact. Automatic provider refund/chargeback reversal is not implemented.

Analytics uses live connections/orders only for sales: paid-customer conversion, orders/revenue by creation date, successful product-specific tool demand, paid item best sellers, inactive carts, accepted AI reply time including queue delay, current human escalation share and usage estimates. Usage includes recorded simulator requests. Meta billing markers/categories are stored when supplied; no monetary Meta rate is invented. Reconcile the provider invoice separately. Historical imports and retention can affect report coverage; these are operational reports, not an immutable accounting ledger.

## Follow-ups and notifications

The customer must send `OPT IN`/`START`; a dashboard checkbox or AI tool cannot invent consent. STOP/UNSUBSCRIBE/OPT OUT revokes it. Opt-in does not clear an unresolved human/unknown-send hold. Merchant-approved automatic rules cover abandoned carts, pending payments, order confirmation, delivery updates, completion, feedback and requested restock alerts. A stock notification additionally requires an explicit request tied to an out-of-stock owned product. Maintenance notices restored stock, then queues the configured approved static template. Approval, ownership, consent, AI mode and stock/payment/cart relevance are rechecked. At most one follow-up is queued per conversation per day. Configure generic template wording appropriately because variable substitution is not supported.

Order/payment email intents are durable. Ambiguous email delivery is held rather than retried blindly. With `SALES_ADMIN_ALERTS_ENABLED=true`, hourly maintenance schedules a daily digest to active admin/super-admin accounts for failed connections/events/jobs, unknown sends and usage payments requiring review. Mail defaults to off/log in local setup; use array/fake mail for tests. The digest contains counts and an authenticated dashboard link, never transcripts or credentials.

## Privacy and operational review

Credentials, messages, raw events, checkout details and tool results use Laravel encryption. Media and documents remain in private storage; do not configure a public media disk. HTTPS, restricted backups, correct filesystem ownership and preserving/rotating encryption keys safely remain operator responsibilities. Digital download links are signed, short-lived bearer links; they are not cryptographically signed PDF receipts.

AI input uses bounded context (eight messages, bounded knowledge snippets and tool rounds). Private DETAILS messages, checkout summaries and confirmation codes are omitted/redacted from AI history; phone/email patterns are redacted. Free-form customer text or media may still contain personal information. Disclose provider processing, obtain a lawful basis, configure retention and handle data-subject requests operationally. `store=false` does not itself promise zero provider retention.

Default media retention is 7 days and processed conversation/event/tool content 90 days. Unresolved sends/events remain for investigation. Customer deletion removes messages/media/aliases/follow-ups/restock requests and scrubs matching raw event identities, including phone aliases and history threads. A tombstone and minimal financial bindings remain to reconcile paid orders. Existing order/email/shipping data remains governed by Halo's financial retention policy; conversation deletion is not a whole-account legal erasure. Backup deletion and provider-side deletion require separate processes.

Before release, review Nigerian data-protection obligations, controller/processor roles, privacy notices, international transfers, vendor agreements, consent evidence, retention, access requests, breach response, marketing/template policies, regulated goods and consumer/refund terms with the responsible legal/operations team. This implementation does not certify compliance.

## Verification

Run from the development checkout with the isolated `phpunit.xml` configuration:

```bash
vendor/bin/phpunit
python3 scripts/test-sales-staging.py
node --check public/js/whatsapp-signup.js
```

The smoke script creates a fresh temporary SQLite database/key, explicitly disables live credentials/providers, applies migrations, seeds fictional data, runs actual `sales:work` database jobs and removes the temporary database. It refuses an existing/non-staging database. It does not change the current `.env` or application database. Do not run `RefreshDatabase` tests against a production database or copy production PII into staging.

Verification record — 28 November 2026:

| Check | Result |
| --- | --- |
| Full PHPUnit regression | **119 tests, 606 assertions passed** (68 sales-assistant tests plus the existing suite) |
| Disposable staging smoke | Passed: additive migrations, durable events, actual database queue worker, catalogue, voice/image fixtures, cart, exact confirmation, mock payment isolation and opt-out |
| PHP syntax | Passed across 80 relevant PHP files |
| Signup JavaScript syntax | `node --check` passed |
| Routes | Sales, usage, receipt/download and separate existing WhatsApp routes registered successfully |
| Formatting / whitespace | New module formatted with Laravel Pint; tracked diff whitespace check passed |
| Local documentation links | Verified |
| Visual browser QA | Blocked by browser runtime initialization; no visual pass claimed |
| Real MySQL/DirectAdmin and live providers | Not executed; external acceptance remains required |

No existing application database migration, real provider transaction, production deployment or commit of unrelated work was performed. The development branch retains the pre-existing working-tree changes. Live and hosting gates above remain open regardless of local test results.
