# MyGee verification, policy and assistant update — 28 December 2026

Email and WhatsApp verification, WhatsApp sign-in, Terms of Service, Legal and Copyright now share the public workspace layout. Green panels, rounded reading surfaces, the floating icon navigation, shared footer and light/dark themes match the newer public pages. All existing policy paragraphs, headings and their last-updated date are preserved. Email verification and resend remain separate POST forms with CSRF protection; WhatsApp uses its existing verification and code-request routes. One-time codes are never rendered from old input.

The dashboard assistant now recognizes recent sale/order questions and service/booking setup requests. Sale replies use the signed-in seller’s paid orders; order replies identify unpaid orders explicitly. Replies include recorded item quantities, currency, totals, date and statuses. No currency conversion is invented. Booking requests open the native service form with setup guidance, and users without the bookings feature see the plan link. The assistant does not claim to have created a booking service. These requests do not overwrite an active product draft, and product publishing retains its existing confirmation flow.

The configured model and provider remain unchanged. Provider requests include stored owner-scoped messages in ID order and the current question once. The text-message history approach was checked against the official [OpenAI conversation-state documentation](https://developers.openai.com/api/docs/guides/conversation-state). Provider integration tests use HTTP fakes; no live model quality or account configuration claim is made.

## Validation

- 37 application feature tests / 587 assertions passed: assistant, owned sales and bookings intents, product publication, provider history, verification/authentication, policy pages and existing public marketing behavior.
- 23 disposable installer scenarios passed: 14 utility-page scenarios and 9 assistant scenarios, including checksum/dependency guards, unknown edits, shared locks, private backups, idempotence and rollback.
- 24 real-browser cases passed across 1440, 768, 390 and 320 pixel widths for six utility routes. Additional checks cover dark mode, signup heading, six-digit validation and the separate email resend form.
- Local dashboard checks confirmed both reported questions receive specific responses and the persisted service action reaches the native booking-service form. External HTTP calls were blocked/faked throughout.

## Installation

The existing public workspace update is a prerequisite for the utility-page design. `scripts/apply-utility-pages.php` installs six presentation files, backs up known preceding versions privately, and compiles views. `scripts/apply-assistant-intents.php` installs only the new account intent service and its controller, after checking owner/plan dependencies and PHP syntax with the built-in parser. The helper works when PHP subprocess functions are disabled. Both use the shared deployment lock, reject unknown server changes, and preserve the environment, cached configuration, persistent storage and Git revision. Neither requires a schema migration or customer-data reset.

A pinned combined shell command is supplied with this release. Run it in the hosting terminal; remote hosting installation has not been performed by this workspace. Actual host execution, trusted HTTPS and live provider configuration remain separate acceptance checks.


## Assistant voice and revenue-question interruption — 30 December 2026

New dashboard and full-chat replies address the creator as “my gee.” The provider instructions use the same address, and a reply formatter covers local account facts, product prompts, booking guidance and fallback responses. An existing address is retained without adding a duplicate. The formatter runs only on chat reply text: product fields, monetary values, URLs, CSV headers and transaction records keep their existing data formats. Example wording: “You’ve made ₦31,000 in the last 30 days, my gee.” This amount is an example, not a statement about a live account.

The screenshot also exposed a product-wizard interruption bug. Clear revenue questions now run before the wizard and preserve its current step and payload. Paid order totals use the signed-in seller’s orders, filter by an inclusive reporting window through now, exclude future/unpaid/refunded records, and keep each currency separate. Reporting uses order creation dates and states this in the reply. Supported periods include rolling last N days/weeks/months, today/this week/this month and all time. Unsupported, future or compound date requests ask for clarification. Product creation or copywriting requests containing words such as “revenue” are allowed through to the existing workflow.

Validation covers 32 application tests, including voice persistence, unchanged product fields and downloads, configured-provider instruction/duplicate handling, exact date boundaries, month-end periods, seller isolation, multiple currencies, product-draft interruption and resumed product publishing. Ten disposable installer scenarios cover upgrades both before and after the preceding assistant release, unknown edits, lint, idempotency, private backups, shared locks and rollback with PHP subprocess functions disabled. All providers in tests are fake or blocked; live model configuration and live hosting execution are not asserted.

The existing two-file assistant installer accepts both known preceding controller versions and the preceding intent service. No schema or presentation update is required for this follow-up. Tone guidance was checked against the official [OpenAI prompt engineering documentation](https://developers.openai.com/api/docs/guides/prompt-engineering). The configured model/provider remains unchanged.
