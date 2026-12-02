<?php

namespace App\Jobs\SalesAssistant;

use App\Mail\HaloMail;
use App\Models\Order;
use App\Models\SalesAssistant\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

class SendNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public int $notificationId) {}

    public function handle(): void
    {
        $n = Notification::find($this->notificationId);
        if (! $n || $n->status !== 'pending') {
            return;
        }
        $order = Order::where('seller_id', $n->user_id)->with(['items', 'seller'])->find($n->order_id);
        if (! $order) {
            $n->update(['status' => 'failed', 'error_code' => 'order_unavailable']);

            return;
        }
        if (! Notification::whereKey($n->id)->where('status', 'pending')->update(['status' => 'sending'])) {
            return;
        }
        try {
            $seller = $n->recipient === 'merchant';
            $to = $seller ? $order->seller : $order->email;
            if ($to) {
                Mail::to($to)->send(new HaloMail(($n->kind === 'payment_confirmed' ? 'Payment confirmed: ' : 'WhatsApp order: ').$order->number, 'order', ['order' => $order, 'seller' => $seller]));
            }
            $n->update(['status' => 'sent']);
        } catch (\Throwable) {
            $n->update(['status' => 'unknown', 'error_code' => 'email_delivery_unconfirmed']);
        }
    }

    public function failed(?\Throwable $e): void
    {
        Notification::whereKey($this->notificationId)->where('status', 'sending')->update(['status' => 'unknown', 'error_code' => 'email_worker_interrupted']);
    }
}
