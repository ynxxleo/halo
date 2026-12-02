<?php

namespace App\Services\SalesAssistant;

use App\Jobs\SalesAssistant\ProcessConversation;
use App\Models\Product;
use App\Models\SalesAssistant\Cart;
use App\Models\SalesAssistant\Conversation;
use App\Models\SalesAssistant\Followup;
use App\Models\SalesAssistant\Message;
use App\Models\SalesAssistant\RestockSubscription;
use App\Models\SalesAssistant\Settings;
use App\Models\SalesAssistant\Template;
use Illuminate\Support\Facades\DB;

class Followups
{
    public function restock(Conversation $c, Product $product, Message $source): array
    {
        if (! $c->followup_consent || $c->opted_out || $source->direction !== 'inbound' || $source->actor !== 'customer' || ! preg_match('/\b(notify|alert|restock)\b/i', (string) $source->body)) {
            return ['error' => 'Explicit customer notification request and OPT IN consent are required.'];
        }
        if ($product->stock === null || $product->stock > 0) {
            return ['error' => 'This product is currently available.'];
        }
        $rule = data_get(Settings::where('user_id', $c->user_id)->first()?->followup_rules, 'restock');
        $template = Template::where('user_id', $c->user_id)->where('connection_id', $c->connection_id)->where('status', 'APPROVED')->find(data_get($rule, 'template_id'));
        if (! data_get($rule, 'enabled') || ! $template?->supportsStaticText()) {
            return ['error' => 'Restock notifications are not configured. Ask the merchant.'];
        }
        RestockSubscription::updateOrCreate(['conversation_id' => $c->id, 'product_id' => $product->id], ['user_id' => $c->user_id, 'status' => 'waiting']);

        return ['status' => 'subscribed', 'product' => $product->name, 'message' => 'A consented template notification can be scheduled after stock returns. Send STOP to opt out.'];
    }

    public function scheduleRestocks(): void
    {
        foreach (RestockSubscription::where('status', 'waiting')->orderBy('id')->limit(200)->get() as $subscription) {
            $c = Conversation::where('user_id', $subscription->user_id)->find($subscription->conversation_id);
            $product = Product::where('user_id', $subscription->user_id)->where('is_active', true)->find($subscription->product_id);
            if (! $c || ! $product || ! $c->followup_consent || $c->opted_out) {
                $subscription->update(['status' => 'cancelled']);

                continue;
            }
            if ($product->stock !== null && $product->stock <= 0) {
                continue;
            }
            $subject = 'restock:'.$subscription->id.':'.$subscription->updated_at->timestamp;
            $this->schedule($c, 'restock', $subject);
            if (Followup::where('conversation_id', $c->id)->where('kind', 'restock')->where('subject', $subject)->exists()) {
                $subscription->update(['status' => 'scheduled']);
            }
        }
    }

    public function schedule(Conversation $c, string $kind, string $subject): void
    {
        $rule = data_get(Settings::where('user_id', $c->user_id)->first()?->followup_rules, $kind);
        if (! $c->followup_consent || $c->opted_out || ! data_get($rule, 'enabled')) {
            return;
        }
        $template = Template::where('user_id', $c->user_id)->where('connection_id', $c->connection_id)->where('status', 'APPROVED')->find(data_get($rule, 'template_id'));
        if (! $template || ! $template->supportsStaticText()) {
            return;
        }
        if ($kind === 'abandoned_cart') {
            Followup::where('conversation_id', $c->id)->where('kind', $kind)->where('status', 'pending')->update(['status' => 'superseded']);
        }
        Followup::firstOrCreate(['dedup_key' => hash('sha256', $c->id.':'.$kind.':'.$subject)], ['user_id' => $c->user_id, 'conversation_id' => $c->id, 'template_id' => $template->id, 'kind' => $kind, 'subject' => $subject, 'due_at' => now()->addHours(max(1, (int) data_get($rule, 'delay_hours', 24)))]);
    }

    public function sendDue(): int
    {
        $count = 0;
        foreach (Followup::where('status', 'pending')->where('due_at', '<=', now())->orderBy('id')->limit(50)->get() as $followup) {
            DB::transaction(function () use ($followup, &$count) {
                $f = Followup::whereKey($followup->id)->lockForUpdate()->firstOrFail();
                if ($f->status !== 'pending') {
                    return;
                }
                $c = Conversation::where('user_id', $f->user_id)->whereKey($f->conversation_id)->lockForUpdate()->first();
                $template = Template::where('user_id', $f->user_id)->whereKey($f->template_id)->where('status', 'APPROVED')->first();
                if (! $c || ! $template || $template->connection_id !== $c->connection_id || ! $c->followup_consent || $c->opted_out) {
                    $f->update(['status' => 'cancelled']);

                    return;
                }
                try {
                    app(Access::class)->conversation($c);
                } catch (\Throwable) {
                    $f->update(['status' => 'cancelled']);

                    return;
                }
                if (! $template->supportsStaticText() || $c->mode !== 'ai') {
                    $f->update(['status' => 'needs_attention']);

                    return;
                }
                if ($f->kind === 'restock' && preg_match('/^restock:(\d+):/', $f->subject ?? '', $match)) {
                    $subscription = RestockSubscription::where('user_id', $c->user_id)->where('conversation_id', $c->id)->find($match[1]);
                    $product = $subscription ? Product::where('user_id', $c->user_id)->where('is_active', true)->find($subscription->product_id) : null;
                    if (! $product || ($product->stock !== null && $product->stock <= 0)) {
                        $f->update(['status' => 'cancelled']);
                        if ($subscription) {
                            $subscription->update(['status' => 'waiting']);
                        }

                        return;
                    }
                }
                if (Followup::where('conversation_id', $c->id)->where('status', 'queued')->where('updated_at', '>', now()->subDay())->exists()) {
                    $f->update(['due_at' => now()->addDay()]);

                    return;
                }
                if (in_array($f->kind, ['pending_payment', 'abandoned_cart'])) {
                    $cart = Cart::where('conversation_id', $c->id)->when($f->kind === 'pending_payment' && ctype_digit((string) $f->subject), fn ($q) => $q->where('order_id', $f->subject))->latest('id')->first();
                    if (! $cart || ($f->kind === 'abandoned_cart' && $cart->status === 'ordered') || ($f->kind === 'pending_payment' && ($cart->order?->payment_status === 'paid' || data_get($cart->simulated_order, 'payment_status') === 'paid'))) {
                        $f->update(['status' => 'cancelled']);

                        return;
                    }
                }
                $body = collect($template->components)->firstWhere('type', 'BODY')['text'] ?? $template->name;
                app(Transport::class)->enqueue($c, $body, 'followup:'.$f->id, 'system', ['template' => ['name' => $template->name, 'language' => ['code' => $template->language]], 'template_id' => $template->id]);
                $f->update(['status' => 'queued']);
                $count++;
                ProcessConversation::dispatch($c->id)->onConnection(config('sales_assistant.queue_connection'))->onQueue(config('sales_assistant.queue'));
            });
        }

        return $count;
    }
}
