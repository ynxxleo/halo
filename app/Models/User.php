<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'whatsapp_phone', 'whatsapp_verified_at', 'password', 'role', 'plan', 'plan_id', 'is_active'];
    protected $hidden = ['password', 'remember_token'];
    protected function casts(): array { return ['email_verified_at' => 'datetime','whatsapp_verified_at'=>'datetime', 'password' => 'hashed', 'is_active' => 'boolean']; }

    public function profile() { return $this->hasOne(Profile::class); }
    public function products() { return $this->hasMany(Product::class); }
    public function productCollections() { return $this->hasMany(ProductCollection::class); }
    public function haloAssistantActions() { return $this->hasMany(HaloAssistantAction::class); }
    public function orders() { return $this->hasMany(Order::class, 'customer_id'); }
    public function sales() { return $this->hasMany(Order::class, 'seller_id'); }
    public function cards() { return $this->hasMany(ContactlessCard::class); }
    public function onboardingMessages() { return $this->hasMany(OnboardingMessage::class); }
    public function haloAssistantMessages() { return $this->hasMany(HaloAssistantMessage::class); }
    public function subscribers() { return $this->hasMany(Subscriber::class); }
    public function planRecord() { return $this->belongsTo(Plan::class,'plan_id'); }
    public function planSubscriptions() { return $this->hasMany(PlanSubscription::class); }
    public function payoutAccount() { return $this->hasOne(PayoutAccount::class); }
    public function withdrawals() { return $this->hasMany(Withdrawal::class); }
    public function hasPlanFeature(string $feature): bool { return $this->planRecord ? $this->planRecord->hasFeature($feature) : true; }
    public function isAdmin(): bool { return in_array($this->role, ['admin', 'super_admin'], true); }
}
