<?php

namespace App\Models\SalesAssistant;

use Illuminate\Database\Eloquent\Model;

class Settings extends Model
{
    protected $table = 'sales_settings';

    protected $guarded = ['id'];

    protected $attributes = ['name' => 'MyGee', 'language_preference' => 'en'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'suspended' => 'boolean', 'emojis' => 'boolean', 'voice_enabled' => 'boolean', 'images_enabled' => 'boolean', 'auto_orders' => 'boolean', 'auto_payments' => 'boolean', 'business_hours' => 'array', 'delivery_rates' => 'array', 'pickup_enabled' => 'boolean', 'followup_rules' => 'array'];
    }
}
