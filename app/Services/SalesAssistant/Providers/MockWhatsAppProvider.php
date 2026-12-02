<?php

namespace App\Services\SalesAssistant\Providers;

use App\Models\SalesAssistant\Connection;
use App\Services\SalesAssistant\Access;

class MockWhatsAppProvider implements WhatsAppProvider
{
    public function send(Connection $connection, array $payload): string
    {
        abort_unless(app(Access::class)->simulatorEnabled() && $connection->provider === 'mock', 403);
        if (str_contains((string) data_get($payload, 'text.body'), '[simulate-failure]')) {
            throw new ProviderFailure('simulated_outage', true);
        }

        return 'mock.'.hash('sha256', $connection->id.json_encode($payload));
    }

    public function health(Connection $connection): array
    {
        return ['display_phone' => $connection->display_phone, 'status' => 'connected'];
    }

    public function templates(Connection $connection): array
    {
        return [];
    }
}
