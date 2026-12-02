<?php

namespace App\Jobs\SalesAssistant;

use App\Models\SalesAssistant\UsagePurchase;
use App\Services\SalesAssistant\UsagePurchases;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class VerifyUsagePurchase implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public int $timeout = 110;

    public function __construct(public int $purchaseId)
    {
        $this->timeout = config('sales_assistant.job_timeout');
        $this->tries = config('sales_assistant.max_attempts');
    }

    public function backoff(): array
    {
        return [30, 120, 600];
    }

    public function handle(UsagePurchases $service): void
    {
        if ($purchase = UsagePurchase::find($this->purchaseId)) {
            $service->verify($purchase);
        }
    }

    public function failed(?\Throwable $e): void
    {
        UsagePurchase::whereKey($this->purchaseId)->where('status', '!=', 'paid')->update(['verification_status' => 'failed', 'error_code' => 'verification_failed']);
    }
}
