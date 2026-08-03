<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlanSubscription extends Model
{
    protected $fillable=['user_id','plan_id','status','amount','currency','payment_reference','starts_at','ends_at','cancelled_at','metadata'];
    protected function casts():array{return ['amount'=>'integer','starts_at'=>'datetime','ends_at'=>'datetime','cancelled_at'=>'datetime','metadata'=>'array'];}
    public function user(){return $this->belongsTo(User::class);}
    public function plan(){return $this->belongsTo(Plan::class);}
}
