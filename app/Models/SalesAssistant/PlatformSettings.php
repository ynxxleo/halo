<?php

namespace App\Models\SalesAssistant;

use Illuminate\Database\Eloquent\Model;

class PlatformSettings extends Model
{
    protected $table = 'sales_platform_settings';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['values' => 'array'];
    }
}
