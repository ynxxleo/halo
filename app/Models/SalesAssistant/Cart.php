<?php

namespace App\Models\SalesAssistant;

use App\Models\Order;
use Illuminate\Database\Eloquent\Model;

class Cart extends Model
{
    protected $table = 'sales_carts';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['items' => 'array', 'details' => 'encrypted:array', 'quote' => 'encrypted:array', 'simulated_order' => 'array', 'revision' => 'integer'];
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }
}
