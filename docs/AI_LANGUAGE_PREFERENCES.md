# Business assistant language preferences

Status: published to Git. The owner requested a hosting deployment command; no production server deployment has been performed by this workspace.

## Business settings

Open **WhatsApp AI → AI settings → Conversation language**. The existing dashboard form now offers:

| Label | Stored value | Behaviour |
| --- | --- | --- |
| English | `en` | English replies, including when the customer writes Pidgin. Default for new businesses. |
| Nigerian Pidgin | `pcm` | Natural, restrained Nigerian Pidgin replies, including when the customer writes English. |
| Automatic language detection | `auto` | Match the latest substantive English/Pidgin request and adapt to language switches. Understand mixed messages. |

The preference is stored on the existing unique `sales_settings.user_id` record. The settings controller uses the authenticated business ID and ignores submitted identity fields. Tone, instructions, length and capabilities remain separate. Older clients that omit the new field preserve the saved preference.

Migration `2026_12_30_000001_add_language_preference_to_sales_settings` adds a default-English column. Businesses that previously selected the legacy `pidgin` tone are backfilled to `pcm`; their stored tone and instructions are retained. The assistant treats the old language-as-tone value as a friendly style, while the new language field controls output language independently.

## Runtime behaviour

`LanguagePolicy` supplies compact dynamic system instructions to the existing `Assistant` and `OpenAiProvider`. The configured OpenAI model, provider, tools, output limit, request limits and existing history limit remain unchanged. Language detection does not introduce a second API request or translation pass. The model understands natural and mixed text; a bounded local language hint selects deterministic backend wording. Auto mode uses the latest substantive inbound text, retains preceding language for short acknowledgements and checkout commands, and defaults to English when the recent context is ambiguous. Backend history is limited to eight inbound text/button messages; it is scoped by both conversation and business, and synchronous replies exclude messages newer than their source turn.

The same policy applies to product enquiries/recommendations, inventory, business policies, support and the existing cart/order/payment tools. `CustomerMessages` localizes deterministic checkout, order, verified payment, validation and human-handoff replies without sending them through the model. Product names, quantities, monetary values, order IDs, references, checkout commands, URLs and stored fields retain their authoritative values. Confirmation codes, payment verification, reservations and idempotency guards are unchanged. Private checkout details are redacted from model history for both language variants.

Merchant-written replies and Meta-approved follow-up templates retain their exact text. Templates keep their provider-approved language; they are not silently translated. No voice-note, transcription or speech-generation features were added or enabled.

## Existing channel boundaries

The live customer conversation engine is the WhatsApp sales assistant. Its local simulator also follows the preference. The current storefront has product and checkout pages but no live AI chat widget or customer-chat endpoint, so there is no existing storefront conversation path to modify. The owner confirmed that this upgrade is limited to the existing chat channels; no new storefront widget is included. The owner's dashboard analytics/product-creation assistant is a separate controller; this business-customer preference does not alter that interface.

## Verification

Automated tests use isolated SQLite databases, HTTP fakes and blocked stray requests. They cover all three preferences, persistence/validation, business isolation, legacy migration, fixed-language instructions, automatic switches, mixed text, source-turn boundaries, simulator replies, recommendations, stock, private-history redaction, order confirmation, payment links, verified amounts and support handoffs. Existing sales-assistant regression tests also cover delivery, templates, transport, worker fencing, consent and payment failures.

Browser verification uses a disposable database and a separate local browser profile: 1440, 768, 390 and 320 pixel layouts; all three save/reload options; a second business with an independent preference; and dark mode. No provider calls or real customer messages are made. Screenshots and a machine-readable result are in `output/contactless-preview/ai-language-*`.

HTTP fixtures verify the integration contract, not live model fluency. Before production approval, review these representative conversations in staging with the existing configured model and a native Pidgin speaker:

| Preference | Customer messages | Expected result |
| --- | --- | --- |
| English | “Abeg, Blue Guide dey available?” | English answer based on the inventory tool. |
| Nigerian Pidgin | “Can you recommend a product under NGN 31,000?” | Clear Pidgin explanation; product names and exact tool prices retained. |
| Automatic | “Abeg wetin una get?” → “Could you explain delivery?” → “I wan buy this one.” | Pidgin → English → Pidgin, using the same conversation. |
| Automatic | “Abeg can you check if Blue Guide dey available?” → `CHECKOUT` → exact confirmation | Understand the mixed request; retain language for commands; preserve order and payment safeguards. |
| Any | Unavailable product, wrong quantity, payment claimed without verification, refund/support request | Accurate availability and payment state; appropriate human handoff. |

## Deployment review

The owner requested a hosting deployment command after Git publication. The prepared CLI helper `scripts/apply-ai-language.php` backs up the affected files and business settings privately, applies only the language migration before runtime publication, compiles views, clears routes and signals existing workers to restart. It preserves the installed environment, cached configuration, storage and Git revision. No production server execution has been performed by this workspace. Do not drop the column while the updated worker code is still running. A rollback should restore the preceding code and workers before removing the column; removing it discards saved language choices.

Reference: OpenAI's [prompt engineering guide](https://developers.openai.com/api/docs/guides/prompt-engineering) describes using system instructions to control goals, tone and response behaviour. This implementation reuses that instruction mechanism and the existing model.


## Hosting command helper

Use a separate payload extracted from the pinned published Git commit, then run:

```bash
php PAYLOAD/scripts/apply-ai-language.php "$HOME/domains/mygee.ng/halo-release-20261202" PAYLOAD
```

The helper accepts only known preceding or already-installed runtime hashes and checks unchanged ownership, provider and worker dependencies. It runs Laravel commands in process, so PHP subprocess functions are not required. A shared deployment lock and the existing `sales:cron-worker` lock protect the file swap. If a worker is active, it stops before modifying application files and asks the operator to retry. Normal module cron resumes automatically after the lock is released. A preexisting maintenance state is preserved.

On a failed file/view update, preceding runtime files are restored, compiled views are cleared and the installer releases its own worker lock. Additive schema and migration records are retained. A column without its migration record stops for review rather than attempting another ALTER or dropping data. The private settings snapshot is scoped to the table changed by this migration; it is not a substitute for the site's regular full database backups.

Twelve disposable real-Laravel deployment scenarios pass with PHP subprocess functions disabled and HTTP requests blocked. They verify migration-before-runtime ordering, English/Pidgin backfill, saved-choice preservation on repeat runs, rollback with immediate retry, both deployment/worker locks, maintenance-state preservation, unknown/corrupt files, dependency/link guards and partial-schema refusal.
