<?php
namespace Tests\Feature;
use App\Models\Order;use App\Models\Plan;use App\Models\Product;use App\Models\Profile;use App\Models\User;use Illuminate\Foundation\Testing\RefreshDatabase;use Illuminate\Support\Facades\Cache;use Illuminate\Support\Facades\Http;use Illuminate\Support\Facades\Mail;use Tests\TestCase;
class PaystackPaymentTest extends TestCase{
 use RefreshDatabase;
 protected function setUp():void{parent::setUp();config(['services.payments.driver'=>'paystack','services.paystack.secret_key'=>'sk_test_halo','services.paystack.base_url'=>'https://api.paystack.co']);Cache::flush();Mail::fake();}
 private function user(array $attributes=[]):User{$u=User::factory()->create($attributes);Profile::create(['user_id'=>$u->id,'display_name'=>$u->name,'slug'=>'pay-'.$u->id,'is_published'=>true]);return $u;}
 public function test_paid_plan_uses_paystack_and_activates_only_after_signed_webhook():void{
  Http::fake(['https://api.paystack.co/transaction/initialize'=>Http::response(['status'=>true,'data'=>['authorization_url'=>'https://checkout.paystack.com/access','reference'=>'ref']],200)]);
  $free=Plan::where('slug','free')->firstOrFail();$glow=Plan::where('slug','glow')->firstOrFail();$user=$this->user(['plan'=>'free','plan_id'=>$free->id]);
  $this->actingAs($user)->post(route('plans.upgrade',$glow))->assertRedirect('https://checkout.paystack.com/access');$subscription=$user->planSubscriptions()->firstOrFail();$this->assertSame('pending',$subscription->status);$this->assertSame($free->id,$user->fresh()->plan_id);
  $payload=['event'=>'charge.success','data'=>['id'=>123,'status'=>'success','currency'=>'NGN','amount'=>1450000,'reference'=>$subscription->payment_reference]];$body=json_encode($payload);$signature=hash_hmac('sha512',$body,'sk_test_halo');
  $this->call('POST',route('paystack.webhook'),[],[],[],['CONTENT_TYPE'=>'application/json','HTTP_X_PAYSTACK_SIGNATURE'=>$signature],$body)->assertOk();
  $this->assertSame('active',$subscription->fresh()->status);$this->assertSame($glow->id,$user->fresh()->plan_id);
 }
 public function test_store_order_redirects_to_paystack_and_signed_webhook_marks_it_paid():void{
  Http::fake(['https://api.paystack.co/transaction/initialize'=>Http::response(['status'=>true,'data'=>['authorization_url'=>'https://checkout.paystack.com/order']],200)]);$seller=$this->user();$product=Product::create(['user_id'=>$seller->id,'name'=>'Guide','slug'=>'guide','price'=>2000,'type'=>'digital','is_active'=>true]);
  $this->post(route('orders.store'),['product_id'=>$product->id,'quantity'=>1,'email'=>'buyer@example.com','name'=>'Buyer'])->assertRedirect('https://checkout.paystack.com/order');$order=Order::firstOrFail();$this->assertSame('processing',$order->payment_status);
  $payload=['event'=>'charge.success','data'=>['id'=>321,'status'=>'success','currency'=>'NGN','amount'=>200000,'reference'=>$order->payment_reference]];$body=json_encode($payload);$this->call('POST',route('paystack.webhook'),[],[],[],['CONTENT_TYPE'=>'application/json','HTTP_X_PAYSTACK_SIGNATURE'=>hash_hmac('sha512',$body,'sk_test_halo')],$body)->assertOk();$this->assertSame('paid',$order->fresh()->payment_status);
 }
 public function test_creator_can_resolve_bank_save_recipient_and_submit_transfer():void{
  Http::fake([
   'https://api.paystack.co/bank/resolve*'=>Http::response(['status'=>true,'data'=>['account_number'=>'0123456789','account_name'=>'HALO CREATOR']],200),
   'https://api.paystack.co/bank*'=>Http::response(['status'=>true,'data'=>[['name'=>'Test Bank','code'=>'999','active'=>true]]],200),
   'https://api.paystack.co/transferrecipient'=>Http::response(['status'=>true,'data'=>['id'=>44,'recipient_code'=>'RCP_halo']],200),
   'https://api.paystack.co/transfer'=>Http::response(['status'=>true,'data'=>['status'=>'pending','transfer_code'=>'TRF_halo']],200),
  ]);$user=$this->user();Order::create(['seller_id'=>$user->id,'email'=>'buyer@example.com','subtotal'=>10000,'total'=>10000,'payment_status'=>'paid']);
  $this->actingAs($user)->post(route('withdrawals.account'),['bank_code'=>'999','account_number'=>'0123456789'])->assertSessionHasNoErrors();$this->assertSame('HALO CREATOR',$user->fresh()->payoutAccount->account_name);
  $this->post(route('withdrawals.store'),['amount'=>5000])->assertSessionHasNoErrors();$this->assertDatabaseHas('withdrawals',['user_id'=>$user->id,'amount'=>5000,'status'=>'pending','transfer_code'=>'TRF_halo']);
 }
 public function test_unsigned_webhook_is_rejected():void{$this->postJson(route('paystack.webhook'),['event'=>'charge.success'])->assertUnauthorized();}
}
