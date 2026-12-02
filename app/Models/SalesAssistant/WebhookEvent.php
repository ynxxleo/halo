<?php

namespace App\Models\SalesAssistant;

use Illuminate\Database\Eloquent\Model;

class WebhookEvent extends Model
{
    protected $table = 'sales_webhook_events';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['payload' => 'encrypted:array', 'processed_at' => 'datetime'];
    }

    public function connection()
    {
        return $this->belongsTo(Connection::class);
    }
}
