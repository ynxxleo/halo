<?php

namespace App\Services\SalesAssistant\Providers;

use App\Models\SalesAssistant\Connection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class MetaWhatsAppProvider implements WhatsAppProvider
{
    public function request(Connection $connection, string $method, string $path, array $data = []): array
    {
        if (! $connection->access_token || $connection->expires_at?->isPast()) {
            throw new ProviderFailure('authorization_expired');
        }
        try {
            $response = Http::withToken($connection->access_token)->acceptJson()->timeout(config('sales_assistant.http_timeout'))
                ->withOptions(['allow_redirects' => false])->$method('https://graph.facebook.com/'.config('sales_assistant.meta.graph_version').'/'.$path, $data);
        } catch (ConnectionException) {
            throw new ProviderFailure('meta_connection_failed', $method === 'get', $method !== 'get');
        }
        if ($response->failed()) {
            $code = (string) data_get($response->json(), 'error.code', $response->status());
            throw new ProviderFailure('meta_'.$code, $response->status() === 429 || $response->serverError());
        }

        return (array) $response->json();
    }

    public function send(Connection $connection, array $payload): string
    {
        $result = $this->request($connection, 'post', $connection->phone_number_id.'/messages', $payload);
        $id = data_get($result, 'messages.0.id');
        if (! $id) {
            throw new ProviderFailure('meta_missing_message_id', false, true);
        }

        return $id;
    }

    public function health(Connection $connection): array
    {
        $result = $this->request($connection, 'get', $connection->phone_number_id, ['fields' => 'id,display_phone_number,verified_name,quality_rating']);

        return ['display_phone' => $result['display_phone_number'] ?? null, 'status' => 'connected'];
    }

    public function templates(Connection $connection): array
    {
        // Bounded pagination; request cursors only, never fetch a provider-supplied URL.
        $all = [];
        $after = null;
        for ($page = 0; $page < 10; $page++) {
            $result = $this->request($connection, 'get', $connection->waba_id.'/message_templates', array_filter(['limit' => 100, 'after' => $after]));
            $all = array_merge($all, $result['data'] ?? []);
            $after = data_get($result, 'paging.cursors.after');
            if (! data_get($result, 'paging.next') || ! $after) {
                break;
            }
        }

        return $all;
    }
}
