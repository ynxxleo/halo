<?php
namespace App\Services;use Illuminate\Support\Facades\Http;use Illuminate\Support\Facades\Log;
class WhatsAppService{
 public function configured():bool{return filled(config('services.whatsapp.token'))&&filled(config('services.whatsapp.phone_number_id'));}
 public function validSignature(string $body,?string $header):bool{$secret=config('services.whatsapp.app_secret');if(!$secret)return app()->environment('local','testing');return $header&&hash_equals('sha256='.hash_hmac('sha256',$body,$secret),$header);}
 public function text(string $to,string $body):bool{return $this->send(['messaging_product'=>'whatsapp','recipient_type'=>'individual','to'=>$to,'type'=>'text','text'=>['preview_url'=>true,'body'=>$body]]);}
 public function otp(string $to,string $code):bool{return $this->send(['messaging_product'=>'whatsapp','to'=>$to,'type'=>'template','template'=>['name'=>config('services.whatsapp.otp_template'),'language'=>['code'=>config('services.whatsapp.template_language')],'components'=>[['type'=>'body','parameters'=>[['type'=>'text','text'=>$code]]],['type'=>'button','sub_type'=>'url','index'=>'0','parameters'=>[['type'=>'text','text'=>$code]]]]]]);}
 private function send(array $payload):bool{if(!$this->configured()){Log::info('WhatsApp development message',['to'=>$payload['to']??null,'type'=>$payload['type']??null]);return true;}try{Http::withToken(config('services.whatsapp.token'))->timeout(30)->post('https://graph.facebook.com/'.config('services.whatsapp.graph_version').'/'.config('services.whatsapp.phone_number_id').'/messages',$payload)->throw();return true;}catch(\Throwable $e){Log::error('WhatsApp send failed',['error'=>$e->getMessage()]);return false;}}
 public static function normalize(string $phone):string{return ltrim(preg_replace('/\D/','',$phone),'0');}
}
