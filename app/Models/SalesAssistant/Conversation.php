<?php

namespace App\Models\SalesAssistant;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class Conversation extends Model
{
    protected $table = 'sales_conversations';

    protected $attributes = ['generation' => 0, 'worker_fence' => 0, 'mode' => 'ai', 'opted_out' => false, 'followup_consent' => false];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['last_customer_at' => 'datetime', 'human_until' => 'datetime', 'unread' => 'boolean', 'opted_out' => 'boolean', 'followup_consent' => 'boolean', 'consent_at' => 'datetime', 'consent_event_at' => 'datetime', 'generation' => 'integer', 'worker_fence' => 'integer'];
    }

    public function connection()
    {
        return $this->belongsTo(Connection::class);
    }

    public function messages()
    {
        return $this->hasMany(Message::class);
    }

    public function merchant()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function cart()
    {
        return $this->hasOne(Cart::class)->latestOfMany();
    }

    public function windowOpen(): bool
    {
        return $this->last_customer_at && $this->last_customer_at->gt(now()->subHours(24));
    }
}
