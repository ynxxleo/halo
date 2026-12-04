<?php

namespace App\Services\SalesAssistant;

use App\Models\Order;
use App\Models\Product;
use App\Models\SalesAssistant\Cart;
use App\Models\SalesAssistant\Conversation;
use App\Models\SalesAssistant\Message;
use App\Models\SalesAssistant\Settings;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Commerce
{
    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['cart' => $message]);
    }

    public function cart(Conversation $c): Cart
    {
        $cart = Cart::where('conversation_id', $c->id)->latest('id')->first() ?? Cart::create(['conversation_id' => $c->id, 'user_id' => $c->user_id, 'items' => []]);
        abort_unless($cart->user_id === $c->user_id, 403);

        return $cart;
    }

    public function startCart(Conversation $c): array
    {
        $cart = $this->cart($c);
        if ($cart->status === 'ordered') {
            Cart::create(['conversation_id' => $c->id, 'user_id' => $c->user_id, 'items' => []]);
        }

        return $this->summary($c);
    }

    public function product(Conversation $c, int $id): Product
    {
        return Product::where('user_id', $c->user_id)->where('is_active', true)->whereKey($id)->firstOrFail();
    }

    public function describe(Product $p): array
    {
        $profile = $p->user->profile;

        return ['id' => $p->id, 'name' => $p->name, 'description' => mb_substr((string) $p->description, 0, 1000),
            'type' => $p->type, 'price' => $p->price, 'currency' => $p->currency, 'stock' => $p->stock,
            'variants' => [], 'variant_note' => 'No structured variants are configured in MyGee. Ask the merchant for unlisted options.',
            'image' => $p->image_path ? \Storage::disk('public')->url($p->image_path) : null,
            'url' => $profile?->is_published ? route('shop.product', [$profile->slug, $p->slug]) : null];
    }

    public function search(Conversation $c, string $query): array
    {
        $terms = collect(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($query)))->filter(fn ($t) => mb_strlen($t) > 2 && ! in_array($t, ['what', 'have', 'products', 'available', 'please', 'show', 'your', 'the', 'you', 'price', 'want', 'buy', 'recommend', 'need', 'how', 'much']))->take(6)->values();

        return Product::where('user_id', $c->user_id)->where('is_active', true)
            ->when($terms->isNotEmpty(), fn ($q) => $q->where(function ($q) use ($terms) {
                foreach ($terms as $term) {
                    $q->orWhere('name', 'like', '%'.addcslashes($term, '%_\\').'%')->orWhere('description', 'like', '%'.addcslashes($term, '%_\\').'%');
                }
            }))
            ->orderBy('name')->limit(8)->get()->map(fn ($p) => $this->describe($p))->all();
    }

    public function setItem(Conversation $c, int $productId, int $quantity): array
    {
        $product = $this->product($c, $productId);
        if ($product->price > 1000000000) {
            $this->reject('This product price needs merchant assistance.');
        }
        if ($product->currency !== 'NGN') {
            $this->reject('This checkout currently supports NGN only. Ask the merchant for assistance.');
        }
        if ($quantity && $product->stock !== null && $quantity > $product->stock) {
            $this->reject('The requested quantity is unavailable.');
        }
        $cart = $this->cart($c);
        if ($cart->status === 'ordered') {
            $this->startCart($c);
            $cart = $this->cart($c);
        }
        $items = $cart->items ?? [];
        if ($quantity === 0) {
            unset($items[(string) $productId]);
        } else {
            $items[(string) $productId] = $quantity;
        }
        if (count($items) > 20) {
            $this->reject('A cart can contain up to 20 products.');
        }
        $cart->update(['items' => $items, 'revision' => $cart->revision + 1, 'quote' => null, 'status' => 'open']);
        app(Followups::class)->schedule($c, 'abandoned_cart', 'cart:'.$cart->revision);

        return $this->summary($c);
    }

    public function updateDetails(Conversation $c, array $details): array
    {
        $cart = $this->cart($c);
        if ($cart->status === 'ordered') {
            $this->reject('This order is already confirmed. Ask the merchant about changes.');
        }
        $cart->update(['details' => array_replace($cart->details ?? [], $details), 'revision' => $cart->revision + 1, 'quote' => null, 'status' => 'open']);
        app(Followups::class)->schedule($c, 'abandoned_cart', 'cart:'.$cart->revision);

        return $this->summary($c);
    }

    public function delivery(Conversation $c, array $products, array $details): int
    {
        if (! collect($products)->contains(fn ($p) => $p->type === 'physical')) {
            return 0;
        }
        $settings = Settings::where('user_id', $c->user_id)->firstOrFail();
        if (($details['method'] ?? '') === 'pickup') {
            if (! $settings->pickup_enabled || ! $settings->business_address) {
                $this->reject('Pickup is not configured. Ask the merchant for assistance.');
            }

            return 0;
        }
        if (empty($details['address']) || ($details['method'] ?? '') !== 'delivery') {
            $this->reject('Provide a delivery address and select delivery or pickup.');
        }
        $rate = collect($settings->delivery_rates ?? [])->first(fn ($r) => mb_strtolower($r['zone']) === mb_strtolower($details['zone'] ?? ''));
        if (! $rate) {
            $this->reject('This delivery location needs a merchant quote. No fee has been assumed.');
        }

        return (int) $rate['fee'];
    }

    public function summary(Conversation $c): array
    {
        $cart = $this->cart($c);
        $items = [];
        $subtotal = 0;
        foreach ($cart->items ?? [] as $id => $qty) {
            $p = $this->product($c, (int) $id);
            $items[] = ['id' => $p->id, 'name' => $p->name, 'quantity' => $qty, 'unit_price' => $p->price, 'total' => $p->price * $qty, 'type' => $p->type];
            $subtotal += $p->price * $qty;
        }
        $details = $cart->details ?? [];

        return ['items' => $items, 'subtotal' => $subtotal, 'currency' => 'NGN', 'revision' => $cart->revision, 'status' => $cart->status,
            'customer_name_supplied' => filled($details['name'] ?? null), 'email_supplied' => filled($details['email'] ?? null),
            'address_supplied' => filled($details['address'] ?? null), 'method' => $details['method'] ?? null, 'zone' => $details['zone'] ?? null];
    }

    public function prepare(Conversation $c, Message $source): array
    {
        $settings = Settings::where('user_id', $c->user_id)->firstOrFail();
        if (! $settings->auto_orders) {
            $this->reject('Automatic order processing is disabled. Ask the merchant to help.');
        }
        $cart = $this->cart($c);
        $summary = $this->summary($c);
        $details = $cart->details ?? [];
        if ($cart->status === 'ordered') {
            return ['backend_reply' => 'This cart has already been ordered.'];
        }
        if (! $summary['items']) {
            $this->reject('Your cart is empty. Choose a product first.');
        }
        if (empty($details['name']) || ! filter_var($details['email'] ?? '', FILTER_VALIDATE_EMAIL)) {
            $this->reject('Provide your name and a valid email for the order receipt.');
        }
        $products = Product::where('user_id', $c->user_id)->whereIn('id', array_keys($cart->items))->get()->all();
        $fee = $this->delivery($c, $products, $details);
        $code = strtoupper(bin2hex(random_bytes(5)));
        $quote = ['code' => $code, 'revision' => $cart->revision, 'items' => $summary['items'], 'shipping' => $fee, 'total' => $summary['subtotal'] + $fee,
            'expires_at' => now()->addMinutes(15)->timestamp, 'source_id' => $source->id, 'generation' => $c->generation];
        $cart->update(['quote' => $quote, 'status' => 'quoted']);
        $lines = collect($summary['items'])->map(fn ($i) => $i['name'].' × '.$i['quantity'].' — NGN '.number_format($i['total']))->join("\n");

        return ['backend_reply' => "Please review your order:\n{$lines}\nSubtotal: NGN ".number_format($summary['subtotal'])."\nDelivery: NGN ".number_format($fee)."\nTotal: NGN ".number_format($quote['total'])."\nCustomer: ".$details['name']."\nReceipt email: ".$details['email']."\nFulfilment: ".($details['method'] ?? 'digital/service')."\nAddress: ".($details['address'] ?? 'Not required')."\n\nTo place this order, send exactly:\nCONFIRM {$code}\nThis quote expires in 15 minutes. No payment has been confirmed."];
    }

    public function confirm(Conversation $c, Message $source, string $code): array
    {
        return DB::transaction(function () use ($c, $source, $code) {
            $fresh = Conversation::whereKey($c->id)->lockForUpdate()->firstOrFail();
            app(Access::class)->conversation($fresh);
            if (! $fresh->windowOpen() || $fresh->opted_out || ! in_array($source->type, ['text', 'interactive'], true) || data_get($source->metadata, 'historical') || $source->error_code) {
                $this->reject('A current text or button confirmation is required.');
            }
            if (trim((string) $source->body) !== 'CONFIRM '.$code || ! Message::whereKey($source->id)->where('conversation_id', $c->id)->where('user_id', $c->user_id)->where('direction', 'inbound')->where('actor', 'customer')->exists()) {
                $this->reject('A matching customer confirmation event is required.');
            }
            if ($fresh->mode !== 'ai' || $fresh->generation !== $c->generation || $fresh->worker_fence !== $c->worker_fence || $source->direction !== 'inbound' || $source->actor !== 'customer' || $source->conversation_id !== $c->id || $source->user_id !== $c->user_id) {
                $this->reject('Order confirmation is unavailable.');
            }
            $cart = Cart::where('conversation_id', $c->id)->where('user_id', $c->user_id)->latest('id')->lockForUpdate()->firstOrFail();
            $quote = $cart->quote;
            if (! $quote || ! hash_equals($quote['code'], $code) || $quote['expires_at'] < now()->timestamp || $quote['revision'] !== $cart->revision || $source->id <= $quote['source_id']) {
                $this->reject('That confirmation has expired or the cart changed. Request a new summary.');
            }
            if ($quote['generation'] !== $fresh->generation || ! Message::where('conversation_id', $c->id)->where('idempotency_key', 'reply:'.$quote['source_id'])->whereIn('status', ['accepted', 'sent', 'delivered', 'read'])->exists()) {
                $this->reject('Request a new delivered order summary before confirming.');
            }
            if ($cart->status === 'ordered') {
                return $cart->order_id ? ['order_id' => $cart->order_id, 'number' => $cart->order->number, 'total' => (int) $cart->order->total, 'status' => 'already_created'] : ['simulated_order' => $cart->simulated_order];
            }
            if (! Settings::where('user_id', $c->user_id)->value('auto_orders')) {
                $this->reject('Order automation is disabled.');
            }
            User::whereKey($c->user_id)->lockForUpdate()->firstOrFail();
            $monthOrders = Cart::where('user_id', $c->user_id)->where('status', 'ordered')->where('updated_at', '>=', now()->startOfMonth())->count();
            if ($monthOrders >= app(Access::class)->limit($c->merchant, 'orders')) {
                $this->reject('Monthly automated order allowance reached.');
            }
            $products = Product::where('user_id', $c->user_id)->whereIn('id', array_keys($cart->items))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            foreach ($quote['items'] as $item) {
                $p = $products->get($item['id']);
                if (! $p || ! $p->is_active || $p->currency !== 'NGN' || $p->price !== $item['unit_price'] || ($p->stock !== null && $p->stock < $item['quantity'])) {
                    $this->reject('Availability or price changed. Request a new order summary.');
                }
            }
            $fee = $this->delivery($c, $products->all(), $cart->details);
            if ($fee !== $quote['shipping']) {
                $this->reject('Delivery pricing changed. Request a new summary.');
            }
            if ($c->connection->provider === 'mock') {
                $order = ['reference' => 'sim-'.$cart->id.'-'.$cart->revision, 'total' => $quote['total'], 'currency' => 'NGN', 'payment_status' => 'pending', 'items' => $quote['items']];
                $cart->update(['status' => 'ordered', 'simulated_order' => $order]);
                app(Followups::class)->schedule($c, 'order_confirmation', $order['reference']);
                app(Followups::class)->schedule($c, 'pending_payment', $order['reference']);

                return ['simulated_order' => $order];
            }
            if (config('sales_assistant.payment_provider') !== 'paystack' || config('services.payments.driver') !== 'paystack') {
                $this->reject('Live payment integration is not enabled.');
            }
            $details = $cart->details;
            $order = Order::create(['seller_id' => $c->user_id, 'email' => $details['email'], 'subtotal' => $quote['total'] - $fee, 'shipping' => $fee, 'total' => $quote['total'],
                'currency' => 'NGN', 'payment_status' => 'pending', 'payment_reference' => 'halo-wa-'.str()->lower(str()->random(30)),
                'shipping_address' => ['name' => $details['name'], 'address' => $details['address'] ?? null, 'method' => $details['method'] ?? 'digital'],
                'metadata' => ['source' => 'whatsapp_ai', 'sales_conversation_id' => $c->id, 'sales_cart_id' => $cart->id, 'inventory_reserved_at' => now()->toIso8601String(), 'payment_deadline' => now()->addHours(max(1, config('sales_assistant.reservation_hours')))->toIso8601String()]]);
            foreach ($quote['items'] as $item) {
                $order->items()->create(['product_id' => $item['id'], 'name' => $item['name'], 'quantity' => $item['quantity'], 'unit_price' => $item['unit_price'], 'total' => $item['total']]);
                if ($products[$item['id']]->stock !== null) {
                    $products[$item['id']]->decrement('stock', $item['quantity']);
                }
            }
            $cart->update(['status' => 'ordered', 'order_id' => $order->id]);
            app(Notifications::class)->order($order, 'order_received');
            app(Followups::class)->schedule($c, 'order_confirmation', (string) $order->id);
            app(Followups::class)->schedule($c, 'pending_payment', (string) $order->id);

            return ['order_id' => $order->id, 'number' => $order->number, 'total' => (int) $order->total];
        });
    }

    public function order(Conversation $c, int $id): Order
    {
        $order = Order::where('seller_id', $c->user_id)->whereKey($id)->firstOrFail();
        abort_unless((int) data_get($order->metadata, 'sales_conversation_id') === $c->id && data_get($order->metadata, 'source') === 'whatsapp_ai', 404);

        return $order;
    }
}
