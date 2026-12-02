<?php

namespace App\Models\SalesAssistant;

use Illuminate\Database\Eloquent\Model;

class Knowledge extends Model
{
    protected $table = 'sales_knowledge';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [];
    }
}
