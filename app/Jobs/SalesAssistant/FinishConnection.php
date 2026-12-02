<?php

namespace App\Jobs\SalesAssistant;

use App\Models\SalesAssistant\Connection;
use App\Services\SalesAssistant\Connections;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class FinishConnection implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 110;

    public function __construct(public int $connectionId, private ?string $pin = null, private ?string $authorizationId = null)
    {
        $this->timeout = config('sales_assistant.job_timeout');
    }

    public function handle(Connections $connections): void
    {
        $connection = Connection::find($this->connectionId);
        if (! $connection || $connection->status !== 'pending') {
            return;
        }
        if ($this->authorizationId !== data_get($connection->metadata, 'authorization_id')) {
            return;
        }
        try {
            $connections->finish($connection, $this->pin);
        } catch (\Throwable) {
            if (data_get($connection->fresh()?->metadata, 'authorization_id') === $this->authorizationId && $connection->fresh()?->status === 'pending') {
                $connection->update(['status' => 'error', 'error_code' => 'onboarding_incomplete_reconnect']);
            }
        }
    }

    public function failed(?\Throwable $e): void
    {
        if (($c = Connection::find($this->connectionId)) && $c->status === 'pending' && data_get($c->metadata, 'authorization_id') === $this->authorizationId) {
            $c->update(['status' => 'error', 'error_code' => 'onboarding_job_failed']);
        }
    }
}
