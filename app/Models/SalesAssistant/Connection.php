<?php

namespace App\Models\SalesAssistant;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class Connection extends Model
{
    protected $table = 'sales_connections';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['access_token' => 'encrypted', 'expires_at' => 'datetime', 'last_checked_at' => 'datetime', 'coexistence' => 'boolean', 'metadata' => 'array'];
    }

    protected $hidden = ['access_token'];

    public function merchant()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
