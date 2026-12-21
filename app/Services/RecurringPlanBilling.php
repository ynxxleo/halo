<?php

namespace App\Services;

use App\Models\Plan;
use App\Models\PlanSubscription;
use App\Models\RecurringSubscription;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Paystack owns the charging schedule. Only verified, receipted charges extend access. */
class RecurringPlanBilling
{
    private function client(): PendingRequest
    {
        $key = (string) config('services.paystack.secret_key');
        if (!preg_match('/^sk_(test|live)_/', $key)) throw new RuntimeException('Paystack recurring billing is not configured.');
        return Http::baseUrl(config('services.paystack.base_url', 'https://api.paystack.co'))->acceptJson()->asJson()->withToken($key)->connectTimeout(3)->timeout(8);
    }

    private function fingerprint(): string
    {
        return hash('sha256', (string) config('services.paystack.base_url', 'https://api.paystack.co').'|'.(string) config('services.paystack.secret_key'));
    }

    private function data($response): array
    {
        $response->throw();
        if ($response->json('status') !== true) throw new RuntimeException('Paystack could not complete the subscription request.');
        return (array) $response->json('data', []);
    }

    private function interval(string $interval): string
    {
        return match ($interval) { 'month', 'monthly' => 'month', 'year', 'annual', 'annually' => 'year', default => throw new RuntimeException('Choose monthly or annual billing.') };
    }

    private function remoteInterval(string $interval): string { return $interval === 'year' ? 'annually' : 'monthly'; }
    private function code(mixed $value, string $prefix): ?string { return is_string($value) && preg_match('/^'.preg_quote($prefix, '/').'[A-Za-z0-9_]+$/D', $value) ? $value : null; }
    private function planCode(array $data): ?string { return $this->code(data_get($data, 'plan.plan_code', data_get($data, 'plan_object.plan_code', is_string($data['plan'] ?? null) ? $data['plan'] : null)), 'PLN_'); }
    private function customerCode(array $data): ?string { return $this->code(data_get($data, 'customer.customer_code'), 'CUS_'); }
    private function subscriptionCode(array $data): ?string { return $this->code(data_get($data, 'subscription.subscription_code', data_get($data, 'subscription_code')), 'SUB_'); }
    private function at(mixed $value): ?CarbonImmutable { try { return is_string($value) && $value !== '' ? CarbonImmutable::parse($value)->timezone(config('app.timezone', 'UTC')) : null; } catch (\Throwable) { return null; } }
    private function end(CarbonImmutable $start, string $interval): CarbonImmutable { return $interval === 'year' ? $start->addYearNoOverflow() : $start->addMonthNoOverflow(); }

    public function assertCanChange(User $user, ?int $exceptPlanSubscriptionId = null): void
    {
        $query = RecurringSubscription::where('user_id', $user->id)->whereIn('status', ['initializing', 'pending', 'awaiting_subscription', 'active', 'past_due']);
        if ($exceptPlanSubscriptionId) $query->where('plan_subscription_id', '!=', $exceptPlanSubscriptionId);
        $pending = PlanSubscription::where('user_id', $user->id)->where('status', 'pending')->where('metadata->recurring', true);
        if ($exceptPlanSubscriptionId) $pending->whereKeyNot($exceptPlanSubscriptionId);
        if ($query->exists() || $pending->exists()) throw ValidationException::withMessages(['plan' => 'Cancel your current automatic renewal before changing plans or billing periods. If checkout is still open, finish that checkout first.']);
    }

    public function assertCanDeactivatePlan(Plan $plan): void
    {
        if (PlanSubscription::where('plan_id', $plan->id)->where('status', 'pending')->where('metadata->recurring', true)->exists() || RecurringSubscription::where('plan_id', $plan->id)->where(fn ($query) => $query->whereIn('status', ['initializing', 'pending', 'awaiting_subscription', 'active', 'past_due'])->orWhereHas('localSubscription', fn ($local) => $local->where('status', 'active')->where('ends_at', '>', now())))->exists()) {
            throw ValidationException::withMessages(['plan' => 'This plan has automatic renewals, an open checkout, or remaining prepaid access. Keep it active until those subscriptions finish.']);
        }
    }

    public function cancelForAccountDeletion(User $user): void
    {
        $records = RecurringSubscription::where('user_id', $user->id)->whereIn('status', ['initializing', 'pending', 'awaiting_subscription', 'active', 'past_due'])->get();
        // Do not cancel some subscriptions then discover an unmanageable checkout.
        if ($records->contains(fn ($record) => !$record->provider_subscription_code) || PlanSubscription::where('user_id', $user->id)->where('status', 'pending')->where('metadata->recurring', true)->exists()) throw ValidationException::withMessages(['account' => 'An open Paystack checkout is still being reconciled. Contact support before deleting this account.']);
        foreach ($records as $record) $this->cancel($user, $record);
    }

    public function initialize(User $user, Plan $plan, PlanSubscription $subscription, string $interval): array
    {
        $interval = $this->interval($interval);
        if ($subscription->user_id !== $user->id || $subscription->plan_id !== $plan->id || $subscription->status !== 'pending' || $subscription->amount < 1 || $subscription->currency !== 'NGN') throw new RuntimeException('Invalid subscription checkout.');
        $this->assertCanChange($user, $subscription->id);
        // A price is immutable and versioned by amount, interval, currency and credentials.
        // An uncertain POST must be reconciled by an operator, never retried into duplicate plans.
        $identity = hash('sha256', implode('|', [$plan->id, $interval, $subscription->amount, 'NGN', $this->fingerprint()]));
        [$price, $create] = DB::transaction(function () use ($plan, $subscription, $interval, $identity) {
            Plan::whereKey($plan->id)->lockForUpdate()->firstOrFail();
            $price = DB::table('recurring_plan_prices')->where('identity', $identity)->lockForUpdate()->first();
            if ($price) return [$price, false];
            $id = DB::table('recurring_plan_prices')->insertGetId(['plan_id' => $plan->id, 'identity' => $identity, 'credential_fingerprint' => $this->fingerprint(), 'billing_interval' => $interval, 'amount' => $subscription->amount, 'currency' => 'NGN', 'status' => 'creating', 'created_at' => now(), 'updated_at' => now()]);
            return [DB::table('recurring_plan_prices')->find($id), true];
        });
        if ($create) {
            try {
                $remote = $this->data($this->client()->post('/plan', ['name' => $plan->name.' '.($interval === 'year' ? 'annual' : 'monthly').' '.substr($identity, 0, 10), 'interval' => $this->remoteInterval($interval), 'amount' => $subscription->amount * 100, 'currency' => 'NGN', 'send_invoices' => true]));
                $this->checkRemotePrice($remote, $subscription->amount, $interval);
                DB::table('recurring_plan_prices')->where('id', $price->id)->update(['provider_plan_code' => $remote['plan_code'], 'provider_plan_id' => $remote['id'] ?? null, 'status' => 'ready', 'updated_at' => now()]);
            } catch (\Throwable $exception) {
                DB::table('recurring_plan_prices')->where('id', $price->id)->update(['status' => 'uncertain', 'updated_at' => now()]);
                throw $exception;
            }
            $price = DB::table('recurring_plan_prices')->find($price->id);
        }
        if ($price->status !== 'ready') throw new RuntimeException('This billing price is being reconciled. Please contact support before retrying.');
        // Fetch before every checkout: the provider plan overrides amount at initialization.
        $remote = $this->data($this->client()->get('/plan/'.rawurlencode($price->provider_plan_code)));
        $this->checkRemotePrice($remote, $subscription->amount, $interval, $price->provider_plan_code);
        $recurring = DB::transaction(function () use ($user, $plan, $subscription, $interval, $price) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $this->assertCanChange($user, $subscription->id);
            if (RecurringSubscription::where('plan_subscription_id', $subscription->id)->exists()) throw new RuntimeException('This checkout has already been initialized.');
            return RecurringSubscription::create(['user_id' => $user->id, 'plan_id' => $plan->id, 'plan_subscription_id' => $subscription->id, 'recurring_plan_price_id' => $price->id, 'credential_fingerprint' => $this->fingerprint(), 'checkout_reference' => $subscription->payment_reference, 'billing_interval' => $interval, 'amount' => $subscription->amount, 'currency' => 'NGN', 'status' => 'initializing', 'provider_plan_code' => $price->provider_plan_code]);
        });
        $subscription->update(['metadata' => array_merge($subscription->metadata ?? [], ['recurring' => true, 'recurring_subscription_id' => $recurring->id, 'billing_interval' => $interval])]);
        try {
            $result = $this->data($this->client()->post('/transaction/initialize', ['email' => $user->email, 'amount' => $subscription->amount * 100, 'currency' => 'NGN', 'plan' => $price->provider_plan_code, 'reference' => $subscription->payment_reference, 'callback_url' => route('paystack.callback'), 'channels' => ['card'], 'metadata' => json_encode(['type' => 'plan', 'subscription_id' => $subscription->id, 'recurring_subscription_id' => $recurring->id, 'user_id' => $user->id, 'billing_interval' => $interval, 'onboarding' => (bool) data_get($subscription->metadata, 'onboarding')])]));
            if (!is_string($result['authorization_url'] ?? null) || !str_starts_with($result['authorization_url'], 'https://checkout.paystack.com/') || (isset($result['reference']) && $result['reference'] !== $subscription->payment_reference)) throw new RuntimeException('Paystack returned an invalid checkout.');
            $recurring->update(['status' => 'pending']);
            return $result;
        } catch (\Throwable $exception) {
            // Even a timeout may have created checkout. Block another until safely reconciled.
            $recurring->update(['status' => 'initializing']);
            throw $exception;
        }
    }

    private function checkRemotePrice(array $data, int $amount, string $interval, ?string $code = null): void
    {
        if (!$this->code($data['plan_code'] ?? null, 'PLN_') || ($code !== null && $data['plan_code'] !== $code) || ($data['currency'] ?? null) !== 'NGN' || (int) ($data['amount'] ?? -1) !== $amount * 100 || ($data['interval'] ?? null) !== $this->remoteInterval($interval)) throw new RuntimeException('Paystack plan does not match the selected price or billing period.');
        $domain = str_starts_with((string) config('services.paystack.secret_key'), 'sk_test_') ? 'test' : 'live';
        if (isset($data['domain']) && $data['domain'] !== $domain) throw new RuntimeException('Paystack plan belongs to another payment mode.');
    }

    public function attachInitialPayment(PlanSubscription $subscription, array $data): void
    {
        $recurring = RecurringSubscription::where('plan_subscription_id', $subscription->id)->first();
        if (!$recurring) {
            if (data_get($subscription->metadata, 'recurring')) throw new RuntimeException('Recurring checkout could not be found.');
            return; // Existing one-time payments never become auto-renewing.
        }
        $this->checkCharge($recurring, $data, true);
        DB::transaction(function () use ($recurring, $subscription, $data) {
            $recurring = RecurringSubscription::lockForUpdate()->findOrFail($recurring->id);
            if ($recurring->initial_paid_at) return;
            $customer = $this->customerCode($data);
            if (!$customer) throw new RuntimeException('Paystack customer was not returned.');
            $recurring->forceFill(['customer_code' => $customer, 'initial_paid_at' => $this->at($data['paid_at'] ?? null) ?? now(), 'paid_through_at' => $subscription->fresh()->ends_at, 'status' => 'awaiting_subscription'])->save();
            DB::table('recurring_billing_receipts')->insertOrIgnore(['recurring_subscription_id' => $recurring->id, 'credential_fingerprint' => $this->fingerprint(), 'kind' => 'initial', 'transaction_reference' => $subscription->payment_reference, 'amount' => $recurring->amount, 'currency' => 'NGN', 'created_at' => now(), 'updated_at' => now()]);
            if ($code = $this->subscriptionCode($data)) $this->bind($recurring, $code);
            else {
                $observations = DB::table('recurring_billing_receipts')->where('credential_fingerprint', $this->fingerprint())->where('kind', 'subscription_create')->where('customer_code', $customer)->where('provider_plan_code', $recurring->provider_plan_code)->where('amount', $recurring->amount)->where('created_at', '>=', $recurring->created_at)->whereNull('recurring_subscription_id')->get();
                if ($observations->count() === 1) {
                    $observation = $observations->first();
                    $this->bind($recurring, $observation->provider_subscription_code);
                    DB::table('recurring_billing_receipts')->where('id', $observation->id)->update(['recurring_subscription_id' => $recurring->id]);
                }
            }
        });
    }

    private function checkCharge(RecurringSubscription $recurring, array $data, bool $initial = false): void
    {
        if ($recurring->credential_fingerprint !== $this->fingerprint() || ($data['status'] ?? null) !== 'success' || ($data['currency'] ?? null) !== $recurring->currency || (int) ($data['amount'] ?? -1) !== $recurring->amount * 100 || ($initial && ($data['reference'] ?? null) !== $recurring->checkout_reference)) throw new RuntimeException('Subscription payment does not match the checkout.');
        if (($plan = $this->planCode($data)) && $plan !== $recurring->provider_plan_code) throw new RuntimeException('Subscription payment belongs to a different plan.');
        if ($recurring->customer_code && $this->customerCode($data) !== $recurring->customer_code) throw new RuntimeException('Subscription customer does not match.');
        if (($code = $this->subscriptionCode($data)) && $recurring->provider_subscription_code && $code !== $recurring->provider_subscription_code) throw new RuntimeException('Subscription payment belongs to another subscription.');
        $domain = str_starts_with((string) config('services.paystack.secret_key'), 'sk_test_') ? 'test' : 'live';
        if (isset($data['domain']) && $data['domain'] !== $domain) throw new RuntimeException('Subscription payment mode does not match.');
    }

    private function bind(RecurringSubscription $recurring, string $code): void
    {
        if ($recurring->provider_subscription_code && $recurring->provider_subscription_code !== $code) throw new RuntimeException('Subscription is already bound.');
        $stopped = DB::table('recurring_billing_receipts')->where('credential_fingerprint', $this->fingerprint())->where('kind', 'subscription_stop')->where('provider_subscription_code', $code)->exists();
        $attributes = ['provider_subscription_code' => $code];
        if ($stopped || $recurring->cancelled_at) $attributes += ['status' => 'not_renewing', 'cancelled_at' => $recurring->cancelled_at ?? now()];
        elseif ($recurring->initial_paid_at) $attributes['status'] = 'active';
        $recurring->forceFill($attributes)->save();
    }

    /** Only call for a webhook whose signature was checked against the current secret. */
    public function processEvent(string $event, array $data): bool
    {
        // A renewal charge can arrive before invoice.update. Acknowledge known billing
        // references, but let the paid invoice supply the authoritative billing period.
        if ($event === 'charge.success') {
            if (PlanSubscription::where('payment_reference', (string) ($data['reference'] ?? ''))->exists()) return false;
            $query = RecurringSubscription::where('credential_fingerprint', $this->fingerprint());
            if ($code = $this->subscriptionCode($data)) return $query->where('provider_subscription_code', $code)->exists();
            $customer = $this->customerCode($data); $plan = $this->planCode($data);
            return $customer && $plan && $query->where('customer_code', $customer)->where('provider_plan_code', $plan)->exists();
        }
        if (!in_array($event, ['subscription.create', 'subscription.not_renew', 'subscription.disable', 'invoice.create', 'invoice.payment_failed', 'invoice.update'], true)) return false;
        $code = $this->subscriptionCode($data);
        if (!$code) return true;
        $recurring = RecurringSubscription::where('credential_fingerprint', $this->fingerprint())->where('provider_subscription_code', $code)->first();
        if ($event === 'subscription.create') {
            $customer = $this->customerCode($data); $plan = $this->planCode($data);
            if (!$customer || !$plan) return true;
            $price = DB::table('recurring_plan_prices')->where('credential_fingerprint', $this->fingerprint())->where('provider_plan_code', $plan)->where('status', 'ready')->first();
            if (!$price) return true;
            if ((int) ($data['amount'] ?? -1) !== $price->amount * 100 || (data_get($data, 'plan.currency') && data_get($data, 'plan.currency') !== $price->currency) || (data_get($data, 'plan.interval') && data_get($data, 'plan.interval') !== $this->remoteInterval($price->billing_interval))) throw new RuntimeException('Paystack subscription does not match the immutable price.');
            if (!$recurring) {
                $matches = RecurringSubscription::where('credential_fingerprint', $this->fingerprint())->where('customer_code', $customer)->where('provider_plan_code', $plan)->whereNotNull('initial_paid_at')->whereNull('provider_subscription_code')->get();
                if ($matches->count() === 1) $recurring = $matches->first();
            }
            if ($recurring && ($recurring->customer_code !== $customer || $recurring->provider_plan_code !== $plan || (int) ($data['amount'] ?? -1) !== $recurring->amount * 100)) throw new RuntimeException('Paystack subscription details do not match.');
            DB::table('recurring_billing_receipts')->insertOrIgnore(['credential_fingerprint' => $this->fingerprint(), 'kind' => 'subscription_create', 'provider_subscription_code' => $code, 'customer_code' => $customer, 'provider_plan_code' => $plan, 'amount' => (int) ($data['amount'] ?? 0) / 100, 'provider_status' => (string) ($data['status'] ?? ''), 'created_at' => now(), 'updated_at' => now()]);
            if ($recurring) DB::transaction(function () use ($recurring, $code) { $this->bind(RecurringSubscription::lockForUpdate()->findOrFail($recurring->id), $code); });
            return true;
        }
        if (in_array($event, ['subscription.not_renew', 'subscription.disable'], true)) {
            DB::table('recurring_billing_receipts')->insertOrIgnore(['credential_fingerprint' => $this->fingerprint(), 'kind' => 'subscription_stop', 'provider_subscription_code' => $code, 'created_at' => now(), 'updated_at' => now()]);
            if ($recurring) $recurring->update(['status' => $event === 'subscription.disable' ? 'disabled' : 'not_renewing', 'cancelled_at' => $recurring->cancelled_at ?? now()]);
            return true;
        }
        if (!$recurring) return true;
        if ($event === 'invoice.payment_failed') {
            if ($recurring->status === 'active') $recurring->update(['status' => 'past_due']);
            return true;
        }
        if ($event !== 'invoice.update' || !in_array($data['paid'] ?? false, [true, 1], true) || ($data['status'] ?? null) !== 'success') return true;
        $this->renew($recurring, $data);
        return true;
    }

    private function renew(RecurringSubscription $recurring, array $invoice): void
    {
        if (!$recurring->initial_paid_at) return;
        $reference = data_get($invoice, 'transaction.reference');
        $invoiceCode = $this->code($invoice['invoice_code'] ?? null, 'INV_');
        if (!$invoiceCode || !is_string($reference) || $reference === '' || strlen($reference) > 190 || $this->customerCode($invoice) !== $recurring->customer_code || (int) ($invoice['amount'] ?? -1) !== $recurring->amount * 100) throw new RuntimeException('Recurring invoice does not match the subscription.');
        if (DB::table('recurring_billing_receipts')->where('credential_fingerprint', $this->fingerprint())->where(fn ($q) => $q->where('transaction_reference', $reference)->orWhere('invoice_code', $invoiceCode))->exists()) return;
        $transaction = $this->data($this->client()->get('/transaction/verify/'.rawurlencode($reference)));
        if (($transaction['reference'] ?? null) !== $reference) throw new RuntimeException('Recurring payment reference does not match.');
        $this->checkCharge($recurring, $transaction);
        $start = $this->at($invoice['period_start'] ?? null); $end = $this->at($invoice['period_end'] ?? null);
        $duration = $start && $end ? $start->diffInSeconds($end, false) : 0;
        $annual = $recurring->billing_interval === 'year';
        // Use the paid provider period, including month-end and leap-year dates,
        // while bounding one invoice to at most 31 days or 366 days.
        if (!$start || !$end || $start->gt(now()->addDay()) || $start->lt($recurring->initial_paid_at->copy()->subDay()) || $duration < ($annual ? 364 : 27) * 86400 || $duration > ($annual ? 366 : 31) * 86400) throw new RuntimeException('Recurring invoice has an invalid billing period.');
        DB::transaction(function () use ($recurring, $invoiceCode, $reference, $start, $end) {
            $user = User::whereKey($recurring->user_id)->lockForUpdate()->firstOrFail();
            $local = PlanSubscription::whereKey($recurring->plan_subscription_id)->lockForUpdate()->firstOrFail();
            $recurring = RecurringSubscription::lockForUpdate()->findOrFail($recurring->id);
            // Webhooks can be delayed beyond cancellation. A verified paid term still
            // belongs to the customer; applying it must never turn renewal back on.
            $currentPlan = $local->status === 'active' && $user->plan_id === $recurring->plan_id;
            $inserted = DB::table('recurring_billing_receipts')->insertOrIgnore(['recurring_subscription_id' => $recurring->id, 'credential_fingerprint' => $this->fingerprint(), 'kind' => $currentPlan ? 'renewal' : 'renewal_review', 'invoice_code' => $invoiceCode, 'transaction_reference' => $reference, 'amount' => $recurring->amount, 'currency' => $recurring->currency, 'provider_status' => $currentPlan ? 'paid' : 'needs_review', 'period_start' => $start, 'period_end' => $end, 'created_at' => now(), 'updated_at' => now()]);
            if (!$inserted) return;
            // Keep a reconciliation receipt when the owner already chose another
            // plan. Never silently restore the previous plan or discard a payment.
            if (!$currentPlan) return;
            if (!$local->ends_at || $end->gt($local->ends_at)) $local->update(['ends_at' => $end]);
            $attributes = ['paid_through_at' => $local->fresh()->ends_at];
            if (!$recurring->cancelled_at && in_array($recurring->status, ['active', 'past_due'], true)) $attributes += ['status' => 'active', 'next_payment_at' => $end];
            $recurring->update($attributes);
        });
    }

    private function owned(User $user, RecurringSubscription $subscription): RecurringSubscription
    {
        abort_unless($subscription->user_id === $user->id, 404);
        if ($subscription->credential_fingerprint !== $this->fingerprint()) throw new RuntimeException('This subscription uses different Paystack credentials. Contact support before changing it.');
        if (!$subscription->provider_subscription_code) throw new RuntimeException('Your subscription is still syncing with Paystack. Please try again shortly.');
        return $subscription;
    }

    public function cancel(User $user, RecurringSubscription $subscription): void
    {
        $subscription = $this->owned($user, $subscription->fresh());
        if (in_array($subscription->status, ['not_renewing', 'disabled'], true)) return;
        $remote = $this->data($this->client()->get('/subscription/'.rawurlencode($subscription->provider_subscription_code)));
        if ($this->subscriptionCode($remote) !== $subscription->provider_subscription_code || $this->customerCode($remote) !== $subscription->customer_code || $this->planCode($remote) !== $subscription->provider_plan_code || (int) ($remote['amount'] ?? -1) !== $subscription->amount * 100) throw new RuntimeException('Paystack subscription could not be safely cancelled.');
        // If the previous disable succeeded but its acknowledgement was lost, fetching
        // the exact owned subscription confirms cancellation without a second POST.
        if (in_array($remote['status'] ?? null, ['non-renewing', 'non_renewing', 'cancelled', 'complete', 'disabled'], true)) {
            $subscription->update(['status' => 'not_renewing', 'cancelled_at' => $subscription->cancelled_at ?? now()]);
            return;
        }
        if (!is_string($remote['email_token'] ?? null) || $remote['email_token'] === '') throw new RuntimeException('Paystack subscription could not be safely cancelled.');
        $this->data($this->client()->post('/subscription/disable', ['code' => $subscription->provider_subscription_code, 'token' => $remote['email_token']]));
        // Remaining prepaid access is intentionally untouched. The token is never persisted.
        $subscription->update(['status' => 'not_renewing', 'cancelled_at' => now()]);
    }

    public function managementLink(User $user, RecurringSubscription $subscription): string
    {
        $subscription = $this->owned($user, $subscription->fresh());
        $data = $this->data($this->client()->get('/subscription/'.rawurlencode($subscription->provider_subscription_code).'/manage/link'));
        $url = $data['link'] ?? null;
        if (!is_string($url) || !str_starts_with($url, 'https://paystack.com/manage/subscriptions/')) throw new RuntimeException('Paystack returned an invalid management link.');
        return $url;
    }
}
