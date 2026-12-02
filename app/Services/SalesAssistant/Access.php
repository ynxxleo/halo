<?php

namespace App\Services\SalesAssistant;

use App\Models\SalesAssistant\Connection;
use App\Models\SalesAssistant\Conversation;
use App\Models\SalesAssistant\PlatformSettings;
use App\Models\SalesAssistant\Settings;
use App\Models\User;

class Access
{
    public function simulatorEnabled(): bool
    {
        return config('sales_assistant.simulator') && app()->environment('local', 'testing', 'staging');
    }

    public function merchant(User $user): void
    {
        abort_unless(config('sales_assistant.enabled') && $user->is_active, 403, 'WhatsApp AI is unavailable.');
        abort_if((bool) data_get(PlatformSettings::find(1)?->values, 'paused', false), 403, 'WhatsApp AI is paused.');
        abort_if(Settings::where('user_id', $user->id)->value('suspended'), 403, 'This integration is suspended.');
    }

    public function connection(Connection $connection): void
    {
        $this->merchant($connection->merchant);
        abort_unless($connection->status === 'connected', 403, 'WhatsApp connection is inactive.');
        if ($connection->provider === 'mock') {
            abort_unless($this->simulatorEnabled(), 403, 'Simulator is disabled.');

            return;
        }
        abort_unless($connection->provider === 'meta' && config('sales_assistant.whatsapp_provider') === 'meta', 403);
        abort_unless($this->entitled($connection->merchant, 'whatsapp_ai'), 403, 'Your active plan does not include WhatsApp AI.');
        abort_if($connection->expires_at?->isPast(), 403, 'Reconnect WhatsApp to renew authorization.');
    }

    public function conversation(Conversation $conversation): void
    {
        abort_unless($conversation->connection->user_id === $conversation->user_id, 403);
        $this->connection($conversation->connection);
    }

    public function limit(User $user, string $kind): int
    {
        return max(0, (int) data_get($user->planRecord?->limits, 'whatsapp_'.$kind, config('sales_assistant.limits.'.$kind, 0))) + app(UsagePurchases::class)->credits($user, $kind);
    }

    public function entitled(User $user, string $feature): bool
    {
        if (! $user->planRecord?->is_active || ! $user->planRecord->hasFeature($feature)) {
            return false;
        }
        $subscriptions = $user->planSubscriptions()->where('plan_id', $user->plan_id);
        // Explicit admin plan assignments have no subscription row in the existing platform.
        if (! (clone $subscriptions)->exists()) {
            return true;
        }

        return (clone $subscriptions)->where('status', 'active')->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))->exists();
    }
}
