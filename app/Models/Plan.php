<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    public const FEATURE_CATALOG=[
        'whatsapp_ai'=>'WhatsApp AI sales assistant','whatsapp_analytics'=>'WhatsApp sales analytics',
        'link_pages'=>'Link-in-bio publishing','analytics'=>'Analytics dashboard','halo_ai'=>'MyGee AI assistant',
        'commerce'=>'Commerce and products','bookings'=>'Services and bookings','withdrawals'=>'Paystack creator withdrawals','contactless'=>'Contactless card management','audience_export'=>'Audience CSV exports',
        'premium_templates'=>'Premium profile and store templates','weekly_reports'=>'Weekly audience and commerce reports','priority_support'=>'Priority support',
    ];
    protected $fillable=['name','slug','description','price','annual_price','billing_interval','features','limits','is_active','is_featured','sort_order'];
    protected function casts():array{return ['price'=>'integer','annual_price'=>'integer','features'=>'array','limits'=>'array','is_active'=>'boolean','is_featured'=>'boolean'];}
    public function users(){return $this->hasMany(User::class);}
    public function subscriptions(){return $this->hasMany(PlanSubscription::class);}
    public function hasFeature(string $feature):bool{return (bool)data_get($this->features,$feature,false);}
    public function supportedBillingIntervals():array
    {
        if ($this->price === 0 || $this->billing_interval === 'forever') return ['forever'];
        if ($this->billing_interval === 'year') return ['year'];
        return ($this->annual_price ?? $this->price * 12) > 0 ? ['month', 'year'] : ['month'];
    }
    public function supportsBillingInterval(string $interval):bool{return in_array($interval, $this->supportedBillingIntervals(), true);}
    public function defaultBillingInterval():string{return $this->supportedBillingIntervals()[0];}
    public function canChooseBillingInterval():bool{return count($this->supportedBillingIntervals()) > 1;}
    public function priceForInterval(string $interval):int
    {
        if (!$this->supportsBillingInterval($interval)) throw new \InvalidArgumentException('This billing interval is not available for the plan.');
        return $interval === 'year' && $this->billing_interval !== 'year' ? ($this->annual_price ?? $this->price * 12) : $this->price;
    }
}
