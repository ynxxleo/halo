<?php
namespace App\Services;
use Illuminate\Http\Client\PendingRequest;use Illuminate\Support\Facades\Cache;use Illuminate\Support\Facades\Http;use RuntimeException;
class PaystackService{
 private function client(bool $retry=true):PendingRequest{$key=(string)config('services.paystack.secret_key');if(blank($key))throw new RuntimeException('Paystack is not configured. Add PAYSTACK_SECRET_KEY to the environment.');$client=Http::baseUrl(config('services.paystack.base_url','https://api.paystack.co'))->acceptJson()->asJson()->withToken($key)->timeout($retry?25:20);return $retry?$client->retry(2,250):$client;}
 private function data($response):array{$response->throw();$payload=$response->json();if(!data_get($payload,'status'))throw new RuntimeException(data_get($payload,'message','Paystack request failed.'));return (array)data_get($payload,'data',[]);}
 public function initialize(string $email,int $amount,string $reference,string $callback,array $metadata,bool $retry=true):array{return $this->data($this->client($retry)->post('/transaction/initialize',['email'=>$email,'amount'=>$amount*100,'currency'=>'NGN','reference'=>$reference,'callback_url'=>$callback,'metadata'=>json_encode($metadata)]));}
 public function verify(string $reference,bool $retry=true):array{return $this->data($this->client($retry)->get('/transaction/verify/'.rawurlencode($reference)));}
 // Browser returns must leave enough time for PHP to render a recoverable response.
 // Background verification keeps its existing timeout and retry policy.
 public function verifyForCallback(string $reference):array{return $this->data($this->client(false)->connectTimeout(3)->timeout(8)->get('/transaction/verify/'.rawurlencode($reference)));}
 public function banks():array{return Cache::remember('paystack.ng.banks',now()->addHours(12),function(){$banks=[];$next=null;do{$query=['country'=>'nigeria','currency'=>'NGN','perPage'=>100,'use_cursor'=>'true'];if($next)$query['next']=$next;$response=$this->client()->get('/bank',$query);$response->throw();$payload=$response->json();if(!data_get($payload,'status'))throw new RuntimeException(data_get($payload,'message','Unable to retrieve banks.'));$banks=array_merge($banks,(array)data_get($payload,'data',[]));$next=data_get($payload,'meta.next');}while($next);return collect($banks)->filter(fn($bank)=>data_get($bank,'active',true))->unique('code')->sortBy('name')->values()->all();});}
 public function resolveAccount(string $number,string $bank):array{return $this->data($this->client()->get('/bank/resolve',['account_number'=>$number,'bank_code'=>$bank]));}
 public function createRecipient(string $name,string $number,string $bank,int $userId):array{return $this->data($this->client()->post('/transferrecipient',['type'=>'nuban','name'=>$name,'account_number'=>$number,'bank_code'=>$bank,'currency'=>'NGN','metadata'=>['halo_user_id'=>$userId]]));}
 public function transfer(int $amount,string $recipient,string $reference,string $reason):array{return $this->data($this->client()->post('/transfer',['source'=>'balance','amount'=>$amount*100,'recipient'=>$recipient,'reference'=>$reference,'reason'=>$reason,'currency'=>'NGN']));}
 public function validSignature(string $body,?string $signature):bool{$key=(string)config('services.paystack.secret_key');return filled($key)&&filled($signature)&&hash_equals(hash_hmac('sha512',$body,$key),$signature);}
}
