<?php

namespace App\Services\SalesAssistant;

use App\Jobs\SalesAssistant\VerifyUsagePurchase;
use App\Models\AuditLog;
use App\Models\SalesAssistant\PlatformSettings;
use App\Models\SalesAssistant\UsagePurchase;
use App\Models\User;
use App\Services\PaystackService;
use App\Services\SalesAssistant\Providers\PaystackProvider;
use App\Services\SalesAssistant\Providers\ProviderFailure;
use Illuminate\Support\Facades\DB;

class UsagePurchases
{
    public function mode(): ?string
    {
        if (config('sales_assistant.payment_provider') !== 'paystack' || config('services.payments.driver') !== 'paystack') {
            return null;
        }
        $key = (string) config('services.paystack.secret_key');
        if (str_starts_with($key, 'sk_live_')) {
            return 'live';
        }
        if (str_starts_with($key, 'sk_test_') && app()->environment('local', 'staging', 'testing')) {
            return 'test';
        }

        return null;
    }

    public function packages(): array
    {
        return array_filter((array) data_get(PlatformSettings::find(1)?->values, 'usage_packages', []), fn ($p) => ! empty($p['active']) && ($p['amount'] ?? 0) > 0 && array_sum($p['credits'] ?? []) > 0);
    }

    public function initialize(User $user, string $packageKey, string $requestKey): UsagePurchase
    {
        app(Access::class)->merchant($user);
        $mode = $this->mode();
        abort_unless(app(Access::class)->entitled($user, 'whatsapp_ai') && $mode, 403);
        $package = $this->packages()[$packageKey] ?? null;
        abort_unless($package, 422, 'This usage package is unavailable.');
        [$purchase,$created] = DB::transaction(function () use ($user, $package, $requestKey, $mode) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            abort_unless(app(Access::class)->entitled($user, 'whatsapp_ai'), 403);
            if ($existing = UsagePurchase::where('request_key', $requestKey)->first()) {
                abort_unless($existing->user_id === $user->id, 403);

                return [$existing, false];
            }

            return [UsagePurchase::create(['user_id' => $user->id, 'request_key' => $requestKey, 'reference' => 'halo_usage_'.str()->uuid(),
                'name' => $package['name'], 'amount' => $package['amount'], 'credits' => $package['credits'], 'provider_mode' => $mode]), true];
        });
        if (! $created) {
            return $purchase;
        }
        try {
            $data = app(PaystackService::class)->initialize($user->email, $purchase->amount, $purchase->reference, route('sales.usage.callback'), ['purpose' => 'whatsapp_usage', 'purchase_id' => $purchase->id], false);
            $url = (string) ($data['authorization_url'] ?? '');
            if (($data['reference'] ?? '') !== $purchase->reference || parse_url($url, PHP_URL_SCHEME) !== 'https' || ! in_array(parse_url($url, PHP_URL_HOST), ['checkout.paystack.com', 'paystack.com'], true) || parse_url($url, PHP_URL_USER) || parse_url($url, PHP_URL_PASS)) {
                throw new ProviderFailure('invalid_payment_response');
            }
            UsagePurchase::whereKey($purchase->id)->where('status', 'initializing')->update(['status' => 'pending', 'payment_url' => encrypt($url, false)]);
        } catch (\Throwable) {
            UsagePurchase::whereKey($purchase->id)->where('status', 'initializing')->update(['status' => 'unknown', 'error_code' => 'payment_initialization_unknown']);
        }

        return $purchase->fresh();
    }

    public function requestVerification(UsagePurchase $purchase): void
    {
        if ($purchase->status === 'paid') {
            return;
        }
        if (! UsagePurchase::whereKey($purchase->id)->where('status', '!=', 'paid')->update(['verification_status' => 'pending', 'verification_requested_at' => now(), 'error_code' => null])) {
            return;
        }
        try {
            VerifyUsagePurchase::dispatch($purchase->id)->onConnection(config('sales_assistant.queue_connection'))->onQueue(config('sales_assistant.queue'));
        } catch (\Throwable) {/* Durable pending row is recovered by cron. */
        }
    }

    public function verify(UsagePurchase $purchase): void
    {
        if ($purchase->status === 'paid') {
            return;
        }
        if ($this->mode() !== $purchase->provider_mode) {
            throw new ProviderFailure('payment_mode_mismatch');
        }
        $data = app(PaystackProvider::class)->verify($purchase->reference);
        if (($data['reference'] ?? '') !== $purchase->reference || ($data['currency'] ?? '') !== 'NGN' || (int) ($data['amount'] ?? -1) !== $purchase->amount * 100) {
            throw new ProviderFailure('payment_association_mismatch');
        }
        if (($data['status'] ?? '') !== 'success') {
            UsagePurchase::whereKey($purchase->id)->where('status', '!=', 'paid')->update(['verification_status' => 'idle']);

            return;
        }
        if (! preg_match('/^[1-9]\d{0,30}$/D', (string) ($data['id'] ?? ''))) {
            throw new ProviderFailure('payment_transaction_id_missing');
        }
        DB::transaction(function () use ($purchase, $data) {
            User::whereKey($purchase->user_id)->lockForUpdate()->firstOrFail();
            $row = UsagePurchase::whereKey($purchase->id)->lockForUpdate()->firstOrFail();
            if ($row->status === 'paid') {
                return;
            }
            // The paid purchase is the unique credit grant; existing usage rows are the debit ledger.
            $creditedAt = now();
            $row->update(['status' => 'paid', 'verification_status' => 'completed', 'provider_transaction_id' => (string) $data['id'],
                'paid_at' => $creditedAt, 'expires_at' => $creditedAt->copy()->startOfMonth()->addMonth(), 'error_code' => null]);
            AuditLog::create(['user_id' => $row->user_id, 'action' => 'sales.usage.purchased', 'auditable_type' => UsagePurchase::class, 'auditable_id' => $row->id,
                'new_values' => ['amount' => $row->amount, 'credits' => $row->credits, 'mode' => $row->provider_mode, 'expires_at' => $row->expires_at->toIso8601String()], 'created_at' => now()]);
        });
    }

    public function credits(User $user, string $kind): int
    {
        $mode = $this->mode();
        if (! in_array($kind, ['responses', 'tokens', 'voice', 'images', 'orders'], true) || ! $mode) {
            return 0;
        }

        return (int) UsagePurchase::where('user_id', $user->id)->where('status', 'paid')->whereNull('held_at')->where('provider_mode', $mode)
            ->where('paid_at', '>=', now()->startOfMonth())->where('expires_at', '>', now())->get(['credits'])->sum(fn ($p) => (int) ($p->credits[$kind] ?? 0));
    }
}
