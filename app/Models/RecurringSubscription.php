<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RecurringSubscription extends Model
{
    protected $guarded = ['id'];
    protected $hidden = ['credential_fingerprint', 'customer_code', 'provider_subscription_code'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'initial_paid_at' => 'datetime', 'paid_through_at' => 'datetime', 'cancelled_at' => 'datetime', 'next_payment_at' => 'datetime'];
    }

    public function user() { return $this->belongsTo(User::class); }
    public function planSubscription() { return $this->belongsTo(PlanSubscription::class); }
    public function localSubscription() { return $this->belongsTo(PlanSubscription::class, 'plan_subscription_id'); }
    public function plan() { return $this->belongsTo(Plan::class); }
    public function isRenewing(): bool { return in_array($this->status, ['initializing', 'pending', 'awaiting_subscription', 'active', 'past_due'], true); }
}
