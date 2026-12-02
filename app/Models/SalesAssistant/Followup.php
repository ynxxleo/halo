<?php

namespace App\Models\SalesAssistant;

use Illuminate\Database\Eloquent\Model;

class Followup extends Model
{
    protected $table = 'sales_followups';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['due_at' => 'datetime'];
    }
}
