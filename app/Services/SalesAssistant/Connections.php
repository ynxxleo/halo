<?php

namespace App\Services\SalesAssistant;

use App\Jobs\SalesAssistant\FinishConnection;
use App\Models\SalesAssistant\Connection;
use App\Models\SalesAssistant\Conversation;
use App\Models\SalesAssistant\PlatformSettings;
use App\Models\User;
use App\Services\SalesAssistant\Providers\MetaWhatsAppProvider;
use App\Services\SalesAssistant\Providers\ProviderFailure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class Connections
{
    public function mock(User $user, ?string $phone = null): Connection
    {
        app(Access::class)->merchant($user);
        abort_unless(app(Access::class)->simulatorEnabled(), 404);

        return Connection::updateOrCreate(['user_id' => $user->id, 'phone_number_id' => 'mock-'.$user->id],
            ['provider' => 'mock', 'waba_id' => 'mock-'.$user->id, 'display_phone' => $phone ?: 'Simulator', 'status' => 'connected']);
    }

    public function exchange(User $user, array $data): Connection
    {
        app(Access::class)->merchant($user);
        abort_unless(config('sales_assistant.whatsapp_provider') === 'meta' && app(Access::class)->entitled($user, 'whatsapp_ai'), 403);
        foreach (['app_id', 'app_secret', 'config_id'] as $field) {
            if (! config('sales_assistant.meta.'.$field)) {
                throw new ProviderFailure('meta_configuration_missing');
            }
        }
        $base = 'https://graph.facebook.com/'.config('sales_assistant.meta.graph_version');
        try {
            $response = Http::acceptJson()->timeout(20)->get($base.'/oauth/access_token', [
                'client_id' => config('sales_assistant.meta.app_id'), 'client_secret' => config('sales_assistant.meta.app_secret'), 'code' => $data['code']]);
            if ($response->failed() || ! $token = $response->json('access_token')) {
                throw new ProviderFailure('signup_code_exchange_failed');
            }
            $debug = Http::withToken(config('sales_assistant.meta.app_id').'|'.config('sales_assistant.meta.app_secret'))->timeout(20)->get($base.'/debug_token', ['input_token' => $token]);
        } catch (ConnectionException) {
            throw new ProviderFailure('signup_network_error');
        }
        $info = $debug->json('data');
        if ($debug->failed() || ! data_get($info, 'is_valid') || (string) data_get($info, 'app_id') !== (string) config('sales_assistant.meta.app_id')) {
            throw new ProviderFailure('signup_token_validation_failed');
        }
        foreach (['whatsapp_business_management', 'whatsapp_business_messaging'] as $permission) {
            if (! in_array($permission, (array) data_get($info, 'scopes'), true)) {
                throw new ProviderFailure('signup_permission_missing');
            }
        }
        foreach (['expires_at', 'data_access_expires_at'] as $expiryField) {
            if (($expiry = (int) data_get($info, $expiryField)) > 0 && $expiry <= now()->timestamp) {
                throw new ProviderFailure('signup_token_expired');
            }
        }
        $candidate = new Connection(['user_id' => $user->id, 'provider' => 'meta', 'access_token' => $token, 'phone_number_id' => $data['phone_number_id'], 'waba_id' => $data['waba_id']]);
        $meta = app(MetaWhatsAppProvider::class);
        $phones = $meta->request($candidate, 'get', $candidate->waba_id.'/phone_numbers', ['fields' => 'id,display_phone_number', 'limit' => 100]);
        $phone = collect($phones['data'] ?? [])->first(fn ($p) => (string) $p['id'] === $candidate->phone_number_id);
        if (! $phone) {
            throw new ProviderFailure('phone_not_authorized_for_account');
        }
        $connection = DB::transaction(function () use ($user, $candidate, $phone, $info) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            PlatformSettings::whereKey(1)->lockForUpdate()->firstOrFail();
            $existing = Connection::where('phone_number_id', $candidate->phone_number_id)->first();
            abort_if($existing && $existing->user_id !== $user->id, 422, 'This number already has a MyGee connection.');
            abort_if(Connection::where('waba_id', $candidate->waba_id)->where('user_id', '!=', $user->id)->exists(), 422, 'This business account already has a MyGee owner.');
            if (Connection::where('user_id', $user->id)->where('provider', 'meta')->where('phone_number_id', '!=', $candidate->phone_number_id)->where('status', '!=', 'disconnected')->count() >= app(Access::class)->limit($user, 'connections')) {
                abort(422, 'WhatsApp number allowance reached.');
            }
            $expiry = (int) data_get($info, 'expires_at');

            return Connection::updateOrCreate(['phone_number_id' => $candidate->phone_number_id], [
                'user_id' => $user->id, 'provider' => 'meta', 'waba_id' => $candidate->waba_id, 'access_token' => $candidate->access_token,
                'display_phone' => $phone['display_phone_number'] ?? null, 'status' => 'pending', 'expires_at' => $expiry ? now()->setTimestamp($expiry) : null, 'error_code' => null, 'metadata' => ['authorization_id' => (string) str()->uuid()]]);
        });
        // Never persist the registration PIN; encrypted job payload supported by Laravel.
        FinishConnection::dispatch($connection->id, $data['pin'] ?? null, data_get($connection->metadata, 'authorization_id'))->onConnection(config('sales_assistant.queue_connection'))->onQueue(config('sales_assistant.queue'));

        return $connection;
    }

    public function finish(Connection $connection, ?string $pin): void
    {
        if ($connection->status !== 'pending') {
            return;
        }
        $meta = app(MetaWhatsAppProvider::class);
        $state = $meta->request($connection, 'get', $connection->phone_number_id, ['fields' => 'is_on_biz_app,platform_type']);
        $coexist = (bool) ($state['is_on_biz_app'] ?? false);
        if ($coexist && ! config('sales_assistant.meta.coexistence')) {
            throw new ProviderFailure('coexistence_not_enabled');
        }
        if (! $coexist && ($state['platform_type'] ?? '') !== 'CLOUD_API') {
            if (! preg_match('/^\d{6}$/D', (string) $pin)) {
                throw new ProviderFailure('registration_pin_required');
            }
            $meta->request($connection, 'post', $connection->phone_number_id.'/register', ['messaging_product' => 'whatsapp', 'pin' => $pin]);
        }
        $meta->request($connection, 'post', $connection->waba_id.'/subscribed_apps');
        $authorizationId = data_get($connection->metadata, 'authorization_id');
        $changed = Connection::whereKey($connection->id)->where('status', 'pending')->when($authorizationId, fn ($q) => $q->where('metadata->authorization_id', $authorizationId))->update(['status' => 'connected', 'coexistence' => $coexist, 'last_checked_at' => now(), 'error_code' => null]);
        if (! $changed) {
            return;
        }
        if ($coexist) {
            $requests = [];
            foreach (['smb_app_state_sync', 'history'] as $kind) {
                $result = $meta->request($connection, 'post', $connection->phone_number_id.'/smb_app_data', ['messaging_product' => 'whatsapp', 'sync_type' => $kind]);
                $requests[$kind] = $result['request_id'] ?? null;
            }
            Connection::whereKey($connection->id)->where('status', 'connected')->when($authorizationId, fn ($q) => $q->where('metadata->authorization_id', $authorizationId))->update(['metadata' => json_encode(array_merge($connection->metadata ?? [], ['sync_requests' => $requests, 'history_status' => 'requested']))]);
        }
    }

    public function disconnect(Connection $connection): void
    {
        // Disable locally first, even if provider revocation fails. Keep encrypted history.
        $connection->update(['status' => 'disconnected']);
        foreach (Conversation::where('connection_id', $connection->id)->get() as $c) {
            app(ConversationControl::class)->pause($c, 'disconnected');
        }
        if ($connection->provider === 'meta' && $connection->access_token && ! Connection::where('waba_id', $connection->waba_id)->where('id', '!=', $connection->id)->where('status', 'connected')->exists()) {
            try {
                app(MetaWhatsAppProvider::class)->request($connection, 'delete', $connection->waba_id.'/subscribed_apps');
            } catch (\Throwable) {
                $connection->update(['error_code' => 'remote_unsubscribe_failed']);
            }
        }
        $connection->update(['access_token' => null]);
    }
}
