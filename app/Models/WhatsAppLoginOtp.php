<?php
namespace App\Models;use Illuminate\Database\Eloquent\Model;
class WhatsAppLoginOtp extends Model{protected $table='whatsapp_login_otps';protected $fillable=['user_id','phone','code_hash','attempts','expires_at','used_at'];protected function casts():array{return ['expires_at'=>'datetime','used_at'=>'datetime'];}}
