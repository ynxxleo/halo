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
    protected $fillable=['name','slug','description','price','billing_interval','features','limits','is_active','is_featured','sort_order'];
    protected function casts():array{return ['price'=>'integer','features'=>'array','limits'=>'array','is_active'=>'boolean','is_featured'=>'boolean'];}
    public function users(){return $this->hasMany(User::class);}
    public function subscriptions(){return $this->hasMany(PlanSubscription::class);}
    public function hasFeature(string $feature):bool{return (bool)data_get($this->features,$feature,false);}
}
