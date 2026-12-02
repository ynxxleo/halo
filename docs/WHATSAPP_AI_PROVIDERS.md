# Provider setup and acceptance

Official documentation was consulted during implementation on 27–28 November 2026. Recheck the linked pages and the application's supported API version before a live rollout. No credentials or approvals were available for live acceptance in this session.

## Meta application and Embedded Signup

Use your own verified business portfolio and Meta developer application. Complete the applicable Tech Provider/Tech Partner onboarding, business verification, App Review and access verification shown in Meta's dashboard. Configure privacy-policy/data-deletion URLs, app domains and HTTPS login redirect origins. App review may require a screencast and reviewer test accounts demonstrating the actual business use case. Code does not confer approval or merchant eligibility. Follow the current [Embedded Signup overview](https://developers.facebook.com/documentation/business-messaging/whatsapp/embedded-signup/overview) and [Tech Provider onboarding instructions](https://developers.facebook.com/documentation/business-messaging/whatsapp/embedded-signup/onboarding-customers-as-a-tech-provider).

Create a **Facebook Login for Business configuration for Embedded Signup v4**, selecting the WhatsApp product. Meta's v4 guide describes product selection in this configuration; older v2/v3 configurations are deprecated. Put that configuration ID in `SALES_META_CONFIG_ID`. The implementation uses the official JavaScript SDK, requests a code, validates the Facebook message origin and a session/CSRF nonce, then exchanges the code server-side. App secret and merchant token are never sent to browser JavaScript. [Embedded Signup v4](https://developers.facebook.com/documentation/business-messaging/whatsapp/embedded-signup/version-4), [implementation](https://developers.facebook.com/documentation/business-messaging/whatsapp/embedded-signup/implementation).

Request the permissions needed for the approved use case, including `whatsapp_business_management` and `whatsapp_business_messaging`. This code checks both scopes, token validity/app association and that the authorized WABA phone listing contains the selected phone. Other dashboard products/permissions, including business-management access where Meta requires it for the selected onboarding route, must follow the current review instructions; do not request broad unrelated access. Token expiry is recorded, invalid/expired tokens fail closed, and reauthorization is through signup. There is no invented OAuth refresh-token endpoint. [Access tokens](https://developers.facebook.com/documentation/business-messaging/whatsapp/access-tokens), [Tech Provider onboarding](https://developers.facebook.com/documentation/business-messaging/whatsapp/embedded-signup/onboarding-customers-as-a-tech-provider).

Configure, on staging first:

```dotenv
SALES_WHATSAPP_PROVIDER=meta
SALES_META_APP_ID=
SALES_META_APP_SECRET=
SALES_META_VERIFY_TOKEN=
SALES_META_CONFIG_ID=
SALES_META_GRAPH_VERSION=v27.0
SALES_META_COEXISTENCE=false
SALES_SIMULATOR_ENABLED=false
```

Supply real values through secure environment management; the empty entries above are not credentials. Keep feature access and merchant settings disabled until the controlled test is ready. Give the staging merchant an active existing plan with `whatsapp_ai` enabled and explicit quotas. Multiple merchant numbers are supported through owned connections; one WABA cannot belong to two Halo merchants.

The server exchanges the signup code through Graph OAuth, validates it, stores the encrypted business token, and queues registration/subscription work. Standard numbers use the official registration flow when needed, including the merchant's six-digit PIN supplied in an encrypted job. No PIN is stored on a connection. Provider POST timeouts with uncertain outcomes require review/reconnect; onboarding is not retried indefinitely.

## Webhooks and messaging

Configure this separate sales callback and the exact server verification token:

```text
https://STAGING-DOMAIN/webhooks/whatsapp-sales
```

Subscribe the app and authorized WABA to required messaging fields: messages/status callbacks; applicable account updates and template status changes; coexistence history/business-app echo fields when approved and supported. The connection job subscribes the app to the WABA. Validate the field names/settings against your enabled products in Meta's dashboard. Raw request HMAC-SHA256 is mandatory, with the sales app secret; the GET verification token is not a substitute for POST authentication. [Webhook overview](https://developers.facebook.com/documentation/business-messaging/whatsapp/webhooks/overview), [Graph webhook verification](https://developers.facebook.com/docs/graph-api/webhooks/getting-started/).

Customer service free-form sends require a valid 24-hour customer window. Outside it, Halo only schedules approved supported templates with explicit follow-up consent. Business-scoped user IDs are persisted and replies use `recipient` for a BSUID, or `to` for a phone number. Do not normalize BSUIDs into phone numbers. Public product image URLs and short checkout reply-button summaries use official message types; text remains available. [Sending messages](https://developers.facebook.com/documentation/business-messaging/whatsapp/messages/send-messages), [business-scoped IDs](https://developers.facebook.com/documentation/business-messaging/whatsapp/business-scoped-user-ids), [image messages](https://developers.facebook.com/documentation/business-messaging/whatsapp/messages/image-messages), [reply buttons](https://developers.facebook.com/documentation/business-messaging/whatsapp/messages/interactive-reply-buttons-messages).

Create and approve templates in WhatsApp Manager, then use **Sync templates** in Halo. Only static TEXT header/body/footer templates without variables or buttons are eligible for automated follow-ups. A later rejection/pause is enforced before sending. Template category, market and Meta's returned billing metadata are retained when available; prices are not assumed to be flat.

## Eligible WhatsApp Business App coexistence

Enable `SALES_META_COEXISTENCE=true` only after the Meta account/configuration supports it. The signup SDK includes Meta's Business App onboarding extras. The backend checks `is_on_biz_app`/`platform_type`, skips standard registration for coexistence, subscribes and requests supported app-state/history synchronization. Eligibility, supported countries/devices/app version, migration constraints and the sync deadline are external requirements. Read [onboarding Business App users](https://developers.facebook.com/documentation/business-messaging/whatsapp/embedded-signup/onboarding-business-app-users) before offering this to a merchant.

History imports are processed records and never trigger new replies or open a service window. Verified business-app outgoing echoes pause Halo AI. Partner removal/offboarding clears local authorization. Disconnect disables local sends first and attempts WABA unsubscription only when no sibling active connection needs it; it does not claim to deregister or remotely unlink the merchant's Business App. Follow Meta's documented Business App offboarding procedure. Contacts/state synchronization, message edit/revoke reconciliation and every coexistence webhook variation are not fully implemented; these remain explicit live pilot acceptance gaps.

## OpenAI

Set `SALES_AI_PROVIDER=openai`, `OPENAI_API_KEY` and an explicitly chosen `SALES_OPENAI_MODEL` available to the project's account. The text model must support the Responses API, strict function calling and the desired languages; the same configured model must support images to enable vision. Use a restricted project key, provider project budget and actual verified model rates in `SALES_INPUT_USD_PER_MILLION` / `SALES_OUTPUT_USD_PER_MILLION`. The model is intentionally blank by default, rather than assuming availability or a price. Admin model override takes precedence; clear it to use configuration. [Function calling](https://developers.openai.com/api/docs/guides/function-calling), [images/vision](https://developers.openai.com/api/docs/guides/images-vision).

The adapter sends bounded context through `/v1/responses`, with `store=false`, strict schemas and parallel tool calls disabled. Tools execute only through tenant-authorized backend services. A maximum of three model rounds/four calls per round and a wall-clock budget bound the job; this does not make model-generated prose infallible. Test injection, unsupported questions and human escalation with your real catalogue before activation.

Voice uses `/v1/audio/transcriptions` and configurable `SALES_TRANSCRIPTION_MODEL` (current default `gpt-transcribe`). Review model availability/deprecation and supported formats in the official [file transcription guide](https://developers.openai.com/api/docs/guides/speech-to-text). Enable voice/images per merchant and grant nonzero quotas. The secure media flow retrieves only official media IDs, bounds downloads, verifies MIME/provider hash and stores files privately. Review the [Meta media documentation](https://developers.facebook.com/documentation/business-messaging/whatsapp/business-phone-numbers/media). Do not lower privacy requirements to accept an arbitrary customer URL.

## Paystack and usage billing

Reuse the platform Paystack configuration:

```dotenv
PAYMENT_DRIVER=paystack
PAYSTACK_PUBLIC_KEY=
PAYSTACK_SECRET_KEY=
PAYSTACK_BASE_URL=https://api.paystack.co
SALES_PAYMENT_PROVIDER=paystack
```

Start with your own Paystack **test** keys on isolated staging. Existing authorized collection/settlement and withdrawal rules continue; this module creates no wallet/custody system. Customer checkout initializes an immutable order reference. The configured signed Paystack webhook remains:

```text
https://STAGING-DOMAIN/webhooks/paystack
```

Customer return routes are `/payments/whatsapp/callback` and `/payments/whatsapp-usage/callback`. Returns/webhooks queue verification; the reference, amount in kobo, NGN currency and successful status are checked server-side before a receipt or usage credits are committed. Provider transaction IDs and local purchase/order bindings prevent repeated crediting. Keep the worker alive while feature messaging is paused so existing funds can reconcile. [Verify payments](https://paystack.com/docs/payments/verify-payments/), [Paystack webhooks](https://paystack.com/docs/payments/webhooks/).

Test-mode usage purchases are unavailable in production, and their credits are excluded after switching to live keys. Mock simulator payments never call Paystack or modify real orders/balances. Do not use the simulator to test settlement; use an isolated official Paystack test checkout and verify its original reference. Confirm invoices/tax terms for Halo usage packs and define an operator process for disputes/refunds before sale. Use the audited admin credit hold during review; automatic provider-event credit reversal is not implemented.

## Provider pilot acceptance

- [ ] Meta signup popup completes in an actual browser, scopes/asset ownership are correct, encrypted onboarding finishes and unauthorized/shared assets are rejected.
- [ ] Expired/revoked authorization is detected; reconnect, disconnect and app removal behave safely.
- [ ] Real inbound text, BSUID/phone identity, duplicates, statuses arriving before send responses, rich-message fallback and failed/unknown sends are tested.
- [ ] Eligible coexistence echo/history and unsupported account cases are tested; unimplemented sync/edit/revoke behavior is accepted or completed before offering it broadly.
- [ ] Closed service window, template approval changes, explicit opt-in/out and daily frequency limits are tested on a controlled device.
- [ ] OpenAI text/tool behavior, English/Pidgin/required languages, audio/image size/MIME failures and human escalation are reviewed.
- [ ] Paystack test checkout, duplicate webhook, wrong amount/reference, late payment and top-up replay/mode separation pass; merchant order totals and settlement are reconciled.
- [ ] Privacy/commercial terms and provider policies are reviewed and the exact production rollout is approved by the user.
