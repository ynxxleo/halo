<?php
namespace App\Models;use Illuminate\Database\Eloquent\Model;
class HaloAssistantAction extends Model{protected $fillable=['user_id','type','step','status','payload','completed_at'];protected function casts():array{return ['payload'=>'array','completed_at'=>'datetime'];}public function user(){return $this->belongsTo(User::class);}}
