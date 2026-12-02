<?php

namespace App\Models\SalesAssistant;

use Illuminate\Database\Eloquent\Model;

class UsagePurchase extends Model
{
    protected $table = 'sales_usage_purchases';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['credits' => 'array', 'payment_url' => 'encrypted', 'paid_at' => 'datetime', 'expires_at' => 'datetime', 'held_at' => 'datetime', 'verification_requested_at' => 'datetime', 'amount' => 'integer'];
    }
}
