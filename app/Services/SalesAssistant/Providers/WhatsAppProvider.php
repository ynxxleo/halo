<?php

namespace App\Services\SalesAssistant\Providers;

use App\Models\SalesAssistant\Connection;

interface WhatsAppProvider
{
    public function send(Connection $connection, array $payload): string;

    public function health(Connection $connection): array;

    public function templates(Connection $connection): array;
}
