<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Subscriber extends Model
{
    protected $fillable = ['user_id','email','name','source','status','subscribed_at'];
    protected function casts(): array { return ['subscribed_at'=>'datetime']; }
    public function user() { return $this->belongsTo(User::class); }
}
