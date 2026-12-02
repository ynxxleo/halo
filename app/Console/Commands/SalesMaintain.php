<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Models\Product;
use App\Models\SalesAssistant\Alert;
use App\Models\SalesAssistant\Cart;
use App\Models\SalesAssistant\Message;
use App\Models\SalesAssistant\ToolExecution;
use App\Models\SalesAssistant\WebhookEvent;
use App\Services\SalesAssistant\Alerts;
use App\Services\SalesAssistant\Followups;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class SalesMaintain extends Command
{
    protected $signature = 'sales:maintain';

    protected $description = 'Send consented follow-ups and enforce WhatsApp media/history retention';

    public function handle(Followups $followups): int
    {
        if (! Schema::hasTable('sales_messages')) {
            return self::SUCCESS;
        }
        if (config('sales_assistant.enabled')) {
            $followups->scheduleRestocks();
        }
        $sent = config('sales_assistant.enabled') ? $followups->sendDue() : 0;
        // Existing commerce reserves stock by decrementing at order creation. Release once on expiry.
        Order::where('metadata->source', 'whatsapp_ai')->where('payment_status', '!=', 'paid')->where('created_at', '<', now()->subHours(max(1, config('sales_assistant.reservation_hours'))))->chunkById(100, function ($orders) {
            foreach ($orders as $candidate) {
                \DB::transaction(function () use ($candidate) {
                    $order = Order::whereKey($candidate->id)->lockForUpdate()->firstOrFail();
                    if ($order->payment_status === 'paid' || data_get($order->metadata, 'inventory_released_at')) {
                        return;
                    }
                    $items = $order->items()->orderBy('product_id')->get();
                    foreach ($items as $item) {
                        $p = Product::withTrashed()->where('user_id', $order->seller_id)->whereKey($item->product_id)->lockForUpdate()->first();
                        if ($p && $p->stock !== null) {
                            $p->increment('stock', $item->quantity);
                        }
                    }
                    $order->update(['status' => 'expired', 'metadata' => array_merge($order->metadata ?? [], ['inventory_released_at' => now()->toIso8601String()])]);
                });
            }
        });
        Message::where('created_at', '<', now()->subDays(max(1, config('sales_assistant.media_days'))))->chunkById(100, function ($rows) {
            foreach ($rows as $m) {
                if ($path = data_get($m->metadata, 'private_path')) {
                    Storage::disk(config('sales_assistant.media_disk'))->delete($path);
                    $meta = $m->metadata;
                    unset($meta['private_path']);
                    $m->update(['metadata' => $meta]);
                }
            }
        });
        $cutoff = now()->subDays(max(1, config('sales_assistant.history_days')));
        Message::where('created_at', '<', $cutoff)->whereNotNull('processed_at')->delete();
        Message::where('created_at', '<', $cutoff)->where('direction', 'outbound')->whereIn('status', ['accepted', 'sent', 'delivered', 'read', 'failed', 'cancelled'])->delete();
        WebhookEvent::whereNotNull('processed_at')->where('created_at', '<', $cutoff)->delete();
        ToolExecution::where('created_at', '<', $cutoff)->delete();
        Cart::where('updated_at', '<', $cutoff)->chunkById(100, function ($carts) {
            foreach ($carts as $cart) {
                $details = $cart->order?->payment_status === 'paid' ? null : array_intersect_key($cart->details ?? [], array_flip(['payment_state', 'payment_url']));
                $cart->update(['details' => $details, 'quote' => null]);
            }
        });
        Alert::where('created_at', '<', $cutoff)->whereIn('status', ['sent', 'cancelled'])->delete();
        app(Alerts::class)->schedule();
        $this->info('Maintenance completed; '.$sent.' consented follow-ups queued.');

        return self::SUCCESS;
    }
}
