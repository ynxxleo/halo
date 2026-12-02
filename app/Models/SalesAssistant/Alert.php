<?php

namespace App\Models\SalesAssistant;

use Illuminate\Database\Eloquent\Model;

class Alert extends Model
{
    protected $table = 'sales_alerts';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['summary' => 'array'];
    }
}
