<?php

namespace App\Services\SalesAssistant\Providers;

use App\Models\Order;
use App\Services\PaystackService;
use Illuminate\Http\Client\RequestException;

class PaystackProvider implements PaymentProvider
{
    public function initialize(Order $order): array
    {
        return app(PaystackService::class)->initialize($order->email, (int) $order->total, $order->payment_reference,
            route('sales.payment.callback'), ['type' => 'order', 'order_id' => $order->id], false);
    }

    public function verify(string $reference): array
    {
        try {
            return app(PaystackService::class)->verify($reference, false);
        } catch (RequestException $e) {
            $status = $e->response->status();
            throw new ProviderFailure('paystack_http_'.$status, $status === 429 || $status >= 500);
        } catch (\Throwable) {
            throw new ProviderFailure('paystack_verification_unavailable', true);
        }
    }
}
