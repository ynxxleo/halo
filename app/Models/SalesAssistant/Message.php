<?php

namespace App\Models\SalesAssistant;

use Illuminate\Database\Eloquent\Model;

class Message extends Model
{
    protected $table = 'sales_messages';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['body' => 'encrypted', 'metadata' => 'encrypted:array', 'processed_at' => 'datetime', 'generation' => 'integer'];
    }

    public function conversation()
    {
        return $this->belongsTo(Conversation::class);
    }
}
