# MyGee monthly and annual subscriptions

Monthly paid plans offer monthly and annual checkout. Annual totals initially equal 12 times the existing monthly price. Admin → Plans can edit each total; prices are whole Nigerian naira. Existing yearly and one-time plans retain their original meaning. Free remains link-in-bio only.

During onboarding, plan selection saves a draft choice without opening Paystack or granting paid access. Users finish their page and first product or booking, then review the full selected amount and agree to automatic renewal at the final payment step. The Free plan publishes without payment. Paystack creates a card subscription after the first successful payment. Existing one-time payments are never enrolled automatically. Admin price changes affect new checkouts; existing Paystack subscriptions retain their agreed price. New prices create separate immutable provider plans.

## Hosting setup and test

1. Apply `scripts/apply-onboarding-final-payment.php` with its exact checksummed payload using the supplied hosting command. It applies only the three scoped additive migration paths (two subscription migrations when missing, plus the saved onboarding selection columns), backs up current files and plan settings, and preserves environment, configuration cache, storage, accounts and Git HEAD.
2. Keep the existing Paystack payment driver and secret configuration. In the Paystack dashboard for the matching test or live mode, set the webhook URL to `https://mygee.ng/webhooks/paystack`. Keep the callback URL at `https://mygee.ng/payments/paystack/callback`. Never paste keys in chat or issue reports.
3. With the test key, select Monthly or Annually, finish the onboarding forms, confirm the recurring amount on the final review, complete a Paystack test card checkout, and check `/billing`. Confirm the initial paid period and subscription status. A pending subscription may briefly wait for `subscription.create`.
4. Confirm the dashboard's signed `subscription.create` and paid `invoice.update` deliveries receive HTTP 200. Only independently verified successful renewal transactions extend access. Test failure and duplicate delivery without changing the secret or inventing a successful charge.
5. In Settings → Billing, test payment management and cancellation. Renewal must turn off while the existing paid period remains. Repeat in the appropriate live environment only when ready to accept real payments.

The application and deployment tests fake provider requests. They do not prove dashboard webhook configuration or a real provider checkout. Hosting installation and an actual Paystack test checkout remain separate verification steps.

## Billing behavior

- Billing is available during onboarding, including on mobile. Owners can view only their own records, manage payment details through Paystack, and cancel renewal.
- Failed cancellation is shown as unconfirmed; local billing is not falsely marked cancelled. A retry can reconcile a provider cancellation whose first acknowledgement was lost.
- A delayed paid invoice still grants its verified period on the current plan without re-enabling cancelled renewal. If the owner already changed plans, a unique `renewal_review` receipt is retained and Billing links the owner to support for review. Support must reconcile that payment; no automatic refund is performed.
- A verified invoice uses its bounded provider period, including month-end and leap-year dates. Repeated invoice or transaction references do not add another term.
- Active renewal or an unresolved checkout blocks plan changes and account deactivation. Account deletion first confirms provider cancellation; unresolved billing or provider failure keeps the account intact. The bulk test-account reset command also stops before deleting users with active or unresolved automatic billing.
- An uncertain provider plan/checkout creation requires support reconciliation. Do not retry remote creation manually or delete billing rows while a checkout may still be payable.

## Social onboarding

The six social fields are always visible before important links: Instagram, X, TikTok, LinkedIn, YouTube and Facebook. They accept a username, @handle or full HTTP(S) profile link, show a live icon preview, and save canonical links into the public profile. Existing users can open Settings → Edit social handles without restarting onboarding.

## Validation

The full isolated application suite passes 284 tests / 2,795 assertions. Twenty-four real Laravel/SQLite installer scenarios cover scoped migration, unchanged prices/accounts, failure recovery, idempotency, private permissions and deployment guards. Browser checks cover native six-platform save/public icons, monthly and annual totals, required consent, cancellation, review notices, admin pricing, light/dark styling and 1440/768/390/320-pixel layouts. All fixtures and provider credentials used in these checks are disposable test data.

Provider references: [Subscriptions](https://paystack.com/docs/payments/subscriptions/), [Plans API](https://paystack.com/docs/api/plan/), [Subscriptions API](https://paystack.com/docs/api/subscription/), [Webhooks](https://paystack.com/docs/payments/webhooks/).
