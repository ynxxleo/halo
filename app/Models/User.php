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
    protected function casts(): array { return ['email_verified_at' => 'datetime','whatsapp_verified_at'=>'datetime', 'password' => 'hashed', 'is_active' => 'boolean', 'plan_selected_at' => 'datetime', 'profile_setup_at' => 'datetime', 'onboarding_completed_at' => 'datetime']; }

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
    public function bookingServices() { return $this->hasMany(BookingService::class); }
    public function bookings() { return $this->hasMany(Booking::class); }
    public function hasPlanFeature(string $feature): bool
    {
        $plan = $this->planRecord;
        if (!$plan) return $feature === 'link_pages';
        if (!$plan->is_active || !$plan->hasFeature($feature)) return false;
        if ($plan->price > 0) {
            $subscriptions = $this->planSubscriptions()->where('plan_id', $plan->id);
            // Admin-assigned plans have no subscription; checkout-created access must be current.
            if ((clone $subscriptions)->exists()) {
                return (clone $subscriptions)->where('status', 'active')
                    ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
                    ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))->exists();
            }
        }
        return true;
    }
    public function onboardingNextRoute(): string
    {
        if ($this->isAdmin() || $this->onboarding_completed_at) return 'dashboard';
        if (!$this->plan_selected_at) return 'onboarding.plans';
        if (!$this->profile_setup_at) return 'onboarding';
        if (!$this->onboarding_business_mode) return 'onboarding.business';
        if ($this->onboarding_business_mode === 'store' && !$this->onboarding_product_id) return 'onboarding.store';
        if ($this->onboarding_business_mode === 'bookings' && !$this->onboarding_booking_service_id) return 'onboarding.booking';
        return 'review';
    }
    public function isAdmin(): bool { return in_array($this->role, ['admin', 'super_admin'], true); }
}
