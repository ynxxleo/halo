<?php

namespace App\Console\Commands;

use App\Jobs\SalesAssistant\ProcessConversation;
use App\Jobs\SalesAssistant\ProcessEvent;
use App\Jobs\SalesAssistant\SendAdminAlert;
use App\Jobs\SalesAssistant\SendNotification;
use App\Jobs\SalesAssistant\VerifyUsagePurchase;
use App\Models\SalesAssistant\Alert;
use App\Models\SalesAssistant\Conversation;
use App\Models\SalesAssistant\Message;
use App\Models\SalesAssistant\Notification;
use App\Models\SalesAssistant\UsagePurchase;
use App\Models\SalesAssistant\WebhookEvent;
use App\Services\SalesAssistant\ConversationControl;
use App\Services\SalesAssistant\UsagePurchases;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class SalesRecover extends Command
{
    protected $signature = 'sales:recover';

    protected $description = 'Recover durable inbox events and pending WhatsApp AI conversations';

    public function handle(): int
    {
        if (! Schema::hasTable('sales_messages')) {
            return self::SUCCESS;
        }
        foreach (UsagePurchase::whereIn('status', ['initializing', 'unknown'])->whereNull('verification_requested_at')->where('updated_at', '<', now()->subMinutes(3))->limit(50)->get() as $purchase) {
            UsagePurchase::whereKey($purchase->id)->where('status', 'initializing')->update(['status' => 'unknown', 'error_code' => 'payment_initialization_interrupted']);
            app(UsagePurchases::class)->requestVerification($purchase);
        }
        if (config('sales_assistant.admin_alerts')) {
            foreach (Alert::where('status', 'pending')->limit(100)->get() as $alert) {
                SendAdminAlert::dispatch($alert->id)->onConnection(config('sales_assistant.queue_connection'))->onQueue(config('sales_assistant.queue'));
            }
        }
        Alert::where('status', 'sending')->where('updated_at', '<', now()->subMinutes(3))->update(['status' => 'unknown']);
        foreach (UsagePurchase::where('verification_status', 'pending')->limit(100)->get() as $purchase) {
            VerifyUsagePurchase::dispatch($purchase->id)->onConnection(config('sales_assistant.queue_connection'))->onQueue(config('sales_assistant.queue'));
        }
        foreach (Notification::where('status', 'pending')->limit(100)->get() as $notification) {
            SendNotification::dispatch($notification->id)->onConnection(config('sales_assistant.queue_connection'))->onQueue(config('sales_assistant.queue'));
        }
        Notification::where('status', 'sending')->where('updated_at', '<', now()->subMinutes(3))->update(['status' => 'unknown', 'error_code' => 'email_worker_interrupted']);
        foreach (WebhookEvent::where('status', 'pending')->where('attempts', '<', config('sales_assistant.max_attempts'))->oldest()->limit(100)->get() as $event) {
            if (config('sales_assistant.enabled') || data_get($event->payload, 'sales_payment_reference')) {
                ProcessEvent::dispatch($event->id)->onConnection(config('sales_assistant.queue_connection'))->onQueue(config('sales_assistant.queue'));
            }
        }
        foreach (Message::where('status', 'sending')->where('updated_at', '<', now()->subSeconds(180))->limit(100)->get() as $message) {
            $message->update(['status' => 'unknown', 'error_code' => 'send_interrupted']);
            if ($c = $message->conversation) {
                app(ConversationControl::class)->pause($c, 'delivery_unknown');
            }
        }
        $ids = Conversation::whereHas('messages', fn ($q) => $q->where(fn ($q) => $q->where('direction', 'inbound')->whereNull('processed_at'))->orWhere(fn ($q) => $q->where('direction', 'outbound')->where('status', 'queued')))->limit(100)->pluck('id');
        if (config('sales_assistant.enabled')) {
            foreach ($ids as $id) {
                ProcessConversation::dispatch($id)->onConnection(config('sales_assistant.queue_connection'))->onQueue(config('sales_assistant.queue'));
            }
        }
        $this->info('Durable inbox and conversations scheduled for recovery.');

        return self::SUCCESS;
    }
}
