<?php

namespace App\Jobs\SalesAssistant;

use App\Mail\HaloMail;
use App\Models\SalesAssistant\Alert;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

class SendAdminAlert implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public int $alertId) {}

    public function handle(): void
    {
        if (! config('sales_assistant.admin_alerts') || ! ($alert = Alert::find($this->alertId))) {
            return;
        }
        if ($alert->status !== 'pending') {
            return;
        }
        $admin = User::whereKey($alert->user_id)->where('is_active', true)->whereIn('role', ['admin', 'super_admin'])->first();
        if (! $admin) {
            $alert->update(['status' => 'cancelled']);

            return;
        }
        if (! Alert::whereKey($alert->id)->where('status', 'pending')->update(['status' => 'sending'])) {
            return;
        }
        try {
            Mail::to($admin)->send(new HaloMail('WhatsApp AI needs attention', 'sales-alert', ['summary' => $alert->summary]));
            $alert->update(['status' => 'sent']);
        } catch (\Throwable) {
            $alert->update(['status' => 'unknown']);
        }
    }

    public function failed(?\Throwable $e): void
    {
        Alert::whereKey($this->alertId)->where('status', 'sending')->update(['status' => 'unknown']);
    }
}
