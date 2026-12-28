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
