<?php

namespace App\Services\SalesAssistant;

use App\Jobs\SalesAssistant\SendAdminAlert;
use App\Models\SalesAssistant\Alert;
use App\Models\SalesAssistant\Connection;
use App\Models\SalesAssistant\Message;
use App\Models\SalesAssistant\UsagePurchase;
use App\Models\SalesAssistant\WebhookEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class Alerts
{
    public function schedule(): void
    {
        if (! config('sales_assistant.admin_alerts')) {
            return;
        }
        $summary = ['Failed connections' => Connection::where('provider', 'meta')->where('status', 'error')->count(),
            'Unknown outbound sends' => Message::where('status', 'unknown')->count(),
            'Failed webhook events' => WebhookEvent::where('status', 'failed')->count(),
            'Failed background jobs' => DB::table('failed_jobs')->where('queue', config('sales_assistant.queue'))->count(),
            'Usage payments needing review' => UsagePurchase::where('status', 'unknown')->orWhere('verification_status', 'failed')->count()];
        if (! array_sum($summary)) {
            return;
        }
        foreach (User::where('is_active', true)->whereIn('role', ['admin', 'super_admin'])->get(['id']) as $admin) {
            $alert = Alert::firstOrCreate(['dedup_key' => 'operations:'.now()->toDateString().':'.$admin->id], ['user_id' => $admin->id, 'summary' => $summary]);
            if ($alert->wasRecentlyCreated) {
                Log::warning('sales.operations_attention', ['alert_id' => $alert->id, 'counts' => $summary]);
            }
            if ($alert->status === 'pending') {
                try {
                    SendAdminAlert::dispatch($alert->id)->onConnection(config('sales_assistant.queue_connection'))->onQueue(config('sales_assistant.queue'));
                } catch (\Throwable) {
                }
            }
        }
    }
}
