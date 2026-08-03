<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OnboardingMessage extends Model
{
    protected $fillable = ['user_id','role','content','step','metadata'];
    protected function casts(): array { return ['metadata'=>'array']; }
    public function user() { return $this->belongsTo(User::class); }
}
