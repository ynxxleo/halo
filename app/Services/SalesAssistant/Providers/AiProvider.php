<?php

namespace App\Services\SalesAssistant\Providers;

interface AiProvider
{
    public function respond(array $input, array $tools, string $instructions): array;
}
