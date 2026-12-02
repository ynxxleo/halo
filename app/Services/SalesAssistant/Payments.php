<?php

namespace App\Services\SalesAssistant;

use App\Jobs\SalesAssistant\ProcessConversation;
use App\Models\Order;
use App\Models\SalesAssistant\Cart;
use App\Models\SalesAssistant\Conversation;
use App\Models\SalesAssistant\PaymentReceipt;
use App\Models\SalesAssistant\Settings;
use App\Services\PaystackPaymentProcessor;
use App\Services\SalesAssistant\Providers\PaystackProvider;
use App\Services\SalesAssistant\Providers\ProviderFailure;
use Illuminate\Support\Facades\DB;

class Payments
{
    public function generate(Conversation $c, int $orderId = 0): array
    {
        app(Access::class)->conversation($c);
        if (! Settings::where('user_id', $c->user_id)->value('auto_payments')) {
            return ['error' => 'Automatic payment generation is disabled.'];
        }
        $cart = app(Commerce::class)->cart($c);
        if ($c->connection->provider === 'mock') {
            abort_unless(app(Access::class)->simulatorEnabled() && $cart->simulated_order, 422, 'Confirm a simulated order first.');

            return ['mode' => 'mock', 'reference' => $cart->simulated_order['reference'], 'total' => $cart->simulated_order['total'], 'instructions' => 'Use the simulator Verified payment scenario. This is not a real payment request.'];
        }
        abort_unless(config('sales_assistant.payment_provider') === 'paystack' && config('services.payments.driver') === 'paystack', 403);
        $order = app(Commerce::class)->order($c, $orderId);
        $cart = Cart::where('user_id', $c->user_id)->where('conversation_id', $c->id)->where('order_id', $order->id)->firstOrFail();
        if ($order->payment_status === 'paid') {
            return ['status' => 'paid', 'number' => $order->number];
        }
        if ($url = data_get($cart->details, 'payment_url')) {
            return ['url' => $url, 'reference' => $order->payment_reference, 'total' => (int) $order->total];
        }
        $claimed = DB::transaction(function () use ($cart) {
            $row = Cart::whereKey($cart->id)->lockForUpdate()->firstOrFail();
            if (data_get($row->details, 'payment_state')) {
                return false;
            }
            $row->update(['details' => array_merge($row->details ?? [], ['payment_state' => 'initializing'])]);

            return true;
        });
        if (! $claimed) {
            return ['error' => 'Payment request is awaiting reconciliation. A second request has not been created.'];
        }
        try {
            $result = app(PaystackProvider::class)->initialize($order);
            $url = $result['authorization_url'] ?? '';
            if (! filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https' || ! in_array(parse_url($url, PHP_URL_HOST), ['checkout.paystack.com', 'paystack.com'], true) || ($result['reference'] ?? '') !== $order->payment_reference) {
                throw new ProviderFailure('invalid_payment_response');
            }
            $cart->refresh()->update(['details' => array_merge($cart->details ?? [], ['payment_state' => 'ready', 'payment_url' => $url])]);

            return ['url' => $url, 'reference' => $order->payment_reference, 'total' => (int) $order->total, 'currency' => 'NGN'];
        } catch (\Throwable) {
            $cart->refresh()->update(['details' => array_merge($cart->details ?? [], ['payment_state' => 'unknown'])]);
            app(ConversationControl::class)->pause($c, 'payment_initialization_unknown');

            return ['error' => 'Payment service could not provide a link. The merchant will check the existing reference before retrying.'];
        }
    }

    public function verify(Conversation $c, int $orderId): array
    {
        // Reconcile real funds even after a number disconnects or a plan expires.
        abort_unless($c->connection->user_id === $c->user_id, 403);
        abort_unless($c->connection->provider === 'meta' && config('sales_assistant.payment_provider') === 'paystack', 403);
        $order = app(Commerce::class)->order($c, $orderId);
        $data = app(PaystackProvider::class)->verify($order->payment_reference);
        if (($data['reference'] ?? '') !== $order->payment_reference || ($data['currency'] ?? '') !== $order->currency || (int) ($data['amount'] ?? -1) !== (int) $order->total * 100) {
            throw new ProviderFailure('payment_association_mismatch');
        }
        if (($data['status'] ?? '') !== 'success') {
            return ['status' => 'unverified', 'number' => $order->number];
        }
        if (! preg_match('/^[1-9]\d{0,30}$/D', (string) ($data['id'] ?? ''))) {
            throw new ProviderFailure('payment_transaction_id_missing');
        }
        DB::transaction(function () use ($c, $order, $data) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $receipt = PaymentReceipt::firstOrCreate(['order_id' => $locked->id], [
                'user_id' => $c->user_id, 'reference' => $locked->payment_reference, 'provider_transaction_id' => (string) $data['id'], 'amount' => $locked->total, 'currency' => $locked->currency]);
            if ($receipt->reference !== $locked->payment_reference || $receipt->provider_transaction_id !== (string) $data['id']) {
                throw new ProviderFailure('payment_receipt_mismatch');
            }
            app(PaystackPaymentProcessor::class)->charge($data, false);
            $locked->refresh()->load('items.product');
            $body = 'Payment verified for '.$locked->number.'. Total: NGN '.number_format($locked->total).'. Thank you.';
            if ($locked->status === 'needs_attention') {
                $body .= ' The merchant must review fulfilment because the original stock reservation expired.';
            } else {
                $body .= "\nReceipt (expires in 30 minutes): ".\URL::temporarySignedRoute('sales.order.receipt', now()->addMinutes(30), ['order' => $locked->id]);
                foreach ($locked->items as $item) {
                    if ($item->product?->type === 'digital' && $item->product->file_path) {
                        $body .= "\n".$item->name.': '.\URL::temporarySignedRoute('sales.order.download', now()->addMinutes(30), ['order' => $locked->id, 'item' => $item->id]);
                    }
                }
            }
            app(Transport::class)->enqueue($c, $body, 'payment:'.$locked->id, 'system');
            app(Notifications::class)->order($locked, 'payment_confirmed');
        });
        ProcessConversation::dispatch($c->id)->onConnection(config('sales_assistant.queue_connection'))->onQueue(config('sales_assistant.queue'));

        return ['status' => 'paid', 'number' => $order->number];
    }

    public function simulatePaid(Conversation $c): void
    {
        abort_unless(app(Access::class)->simulatorEnabled() && $c->connection->provider === 'mock', 403);
        DB::transaction(function () use ($c) {
            $cart = Cart::where('conversation_id', $c->id)->where('user_id', $c->user_id)->latest('id')->lockForUpdate()->firstOrFail();
            abort_unless($cart->simulated_order && ! $cart->order_id, 422, 'Confirm a simulated order first.');
            $order = $cart->simulated_order;
            $order['payment_status'] = 'paid';
            $cart->update(['simulated_order' => $order]);
            app(Transport::class)->enqueue($c, 'Simulated payment verified for '.$order['reference'].'. No real transaction or balance was changed.', 'mockpayment:'.$cart->id, 'system');
        });
    }
}
