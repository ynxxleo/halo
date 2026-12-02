<?php

namespace App\Services\SalesAssistant;

use App\Jobs\SalesAssistant\SendNotification;
use App\Models\Order;
use App\Models\SalesAssistant\Notification;

class Notifications
{
    public function order(Order $order, string $kind): void
    {
        foreach (['customer', 'merchant'] as $recipient) {
            $n = Notification::firstOrCreate(['order_id' => $order->id, 'kind' => $kind, 'recipient' => $recipient], ['user_id' => $order->seller_id]);
            if ($n->status === 'pending') {
                SendNotification::dispatch($n->id)->onConnection(config('sales_assistant.queue_connection'))->onQueue(config('sales_assistant.queue'))->afterCommit();
            }
        }
    }
}
