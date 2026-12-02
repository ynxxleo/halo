<?php

namespace App\Services\SalesAssistant\Providers;

use App\Models\Order;

class MockPaymentProvider implements PaymentProvider
{
    public function initialize(Order $order): array
    {
        throw new ProviderFailure('mock_cannot_initialize_real_order');
    }

    public function verify(string $reference): array
    {
        throw new ProviderFailure('mock_cannot_verify_real_order');
    }
}
