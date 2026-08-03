<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Link extends Model
{
    protected $fillable = ['profile_id','title','url','type','icon','position','is_active','click_count','metadata'];
    protected function casts(): array { return ['is_active'=>'boolean','metadata'=>'array']; }
    public function profile() { return $this->belongsTo(Profile::class); }
}
