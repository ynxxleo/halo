<?php

namespace App\Models\SalesAssistant;

use Illuminate\Database\Eloquent\Model;

class PaymentReceipt extends Model
{
    protected $table = 'sales_payment_receipts';

    protected $guarded = ['id'];
}
