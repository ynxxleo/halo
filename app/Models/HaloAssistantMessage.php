<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HaloAssistantMessage extends Model
{
    protected $fillable=['user_id','role','content','model','metadata'];
    protected function casts():array{return ['metadata'=>'array'];}
    public function user(){return $this->belongsTo(User::class);}
}
