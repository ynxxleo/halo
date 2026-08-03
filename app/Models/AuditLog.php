<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    public $timestamps=false;
    const CREATED_AT='created_at';
    protected $fillable=['user_id','action','auditable_type','auditable_id','ip_address','user_agent','old_values','new_values','created_at'];
    protected function casts():array{return ['old_values'=>'array','new_values'=>'array','created_at'=>'datetime'];}
    public function user(){return $this->belongsTo(User::class);}
    public function auditable(){return $this->morphTo();}
}
