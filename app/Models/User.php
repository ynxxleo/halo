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
    public function onboardingPlanRecord() { return $this->belongsTo(Plan::class, 'onboarding_plan_id'); }
    public function onboardingSelectedPlan(): ?Plan
    {
        return !$this->onboarding_completed_at && $this->onboarding_plan_id ? $this->onboardingPlanRecord : $this->planRecord;
    }
    public function onboardingBillingInterval(): string
    {
        if (!$this->onboarding_completed_at && $this->onboarding_billing_interval) return $this->onboarding_billing_interval;
        $paid = $this->planSubscriptions()->where('plan_id', $this->plan_id)->where('status', 'active')->latest('id')->first();
        return data_get($paid?->metadata, 'billing_interval') ?: ($this->onboardingSelectedPlan()?->defaultBillingInterval() ?? 'forever');
    }
    // Draft preparation only. Public pages and paid tools continue to use hasPlanFeature.
    public function onboardingHasFeature(string $feature): bool
    {
        if ($this->onboarding_completed_at) return $this->hasPlanFeature($feature);
        $plan = $this->onboardingSelectedPlan();
        return $plan && $plan->is_active && $plan->hasFeature($feature);
    }
    public function onboardingNeedsPayment(): bool
    {
        if ($this->onboarding_completed_at) return false;
        $plan = $this->onboardingSelectedPlan();
        if (!$plan || $plan->price === 0) return false;
        if ($this->plan_id !== $plan->id) return true;
        $interval = $this->onboardingBillingInterval();
        return !$this->planSubscriptions()->where('plan_id', $plan->id)->where('status', 'active')
            ->where('metadata->payment_driver', 'paystack')->whereNotNull('metadata->paystack_id')
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->get()->contains(fn ($subscription) => data_get($subscription->metadata, 'billing_interval', $plan->billing_interval) === $interval);
    }
    public function onboardingPendingCheckout(): ?PlanSubscription
    {
        return $this->planSubscriptions()->where('plan_id', $this->onboardingSelectedPlan()?->id)
            ->where('status', 'pending')->where('metadata->onboarding', true)
            ->where('metadata->billing_interval', $this->onboardingBillingInterval())->latest('id')->first();
    }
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
        $selected = $this->onboardingSelectedPlan();
        if (!$selected || !$selected->is_active || !$selected->hasFeature('link_pages') || !$selected->supportsBillingInterval($this->onboardingBillingInterval())) return 'onboarding.plans';
        if (!$this->profile_setup_at) return 'onboarding';
        if (!$this->onboarding_business_mode) return 'onboarding.business';
        if ($this->onboarding_business_mode === 'store' && !$this->onboardingHasFeature('commerce')) return 'onboarding.business';
        if ($this->onboarding_business_mode === 'bookings' && !$this->onboardingHasFeature('bookings')) return 'onboarding.business';
        if ($this->onboarding_business_mode === 'store' && !$this->onboarding_product_id) return 'onboarding.store';
        if ($this->onboarding_business_mode === 'bookings' && !$this->onboarding_booking_service_id) return 'onboarding.booking';
        return 'review';
    }
    public function isAdmin(): bool { return in_array($this->role, ['admin', 'super_admin'], true); }
}
