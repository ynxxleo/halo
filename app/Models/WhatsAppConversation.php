<?php
namespace App\Models;use Illuminate\Database\Eloquent\Model;
class WhatsAppConversation extends Model{protected $table='whatsapp_conversations';protected $fillable=['phone','user_id','state','step','data','last_message_at'];protected function casts():array{return ['data'=>'array','last_message_at'=>'datetime'];}public function user(){return $this->belongsTo(User::class);}}
