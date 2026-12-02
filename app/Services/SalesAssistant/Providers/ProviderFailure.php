<?php

namespace App\Services\SalesAssistant\Providers;

class ProviderFailure extends \RuntimeException
{
    public function __construct(public string $reason, public bool $retryable = false, public bool $ambiguous = false)
    {
        parent::__construct($reason);
    }
}
