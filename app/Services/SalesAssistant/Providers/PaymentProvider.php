<?php

namespace App\Services\SalesAssistant\Providers;

use App\Models\Order;

interface PaymentProvider
{
    public function initialize(Order $order): array;

    public function verify(string $reference): array;
}
