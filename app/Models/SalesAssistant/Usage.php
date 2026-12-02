<?php

namespace App\Models\SalesAssistant;

use Illuminate\Database\Eloquent\Model;

class Usage extends Model
{
    protected $table = 'sales_usage';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['metadata' => 'array', 'cost_usd' => 'decimal:8'];
    }
}
