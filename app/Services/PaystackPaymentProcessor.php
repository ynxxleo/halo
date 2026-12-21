<?php
namespace App\Services;
use App\Mail\HaloMail;use App\Models\Order;use App\Models\PlanSubscription;use App\Models\Withdrawal;use Illuminate\Support\Facades\DB;use Illuminate\Support\Facades\Mail;use RuntimeException;
class PaystackPaymentProcessor{
 public function charge(array $data,bool $sendNotifications=true):string{
  if(data_get($data,'status')!=='success'||data_get($data,'currency')!=='NGN')throw new RuntimeException('Payment was not successful.');
  $reference=(string)data_get($data,'reference');$amount=(int)data_get($data,'amount');
  if($order=Order::where('payment_reference',$reference)->first()){$notify=false;DB::transaction(function()use($order,$amount,$data,&$notify){$order=Order::lockForUpdate()->findOrFail($order->id);if($amount!==$order->total*100)throw new RuntimeException('Payment amount does not match the order.');if($order->payment_status!=='paid'){$order->update(['payment_status'=>'paid','status'=>(data_get($order->metadata,'source')==='whatsapp_ai' && data_get($order->metadata,'inventory_released_at')?'needs_attention':'confirmed'),'metadata'=>array_merge($order->metadata??[],['paystack_id'=>data_get($data,'id'),'paid_at'=>data_get($data,'paid_at')])]);$notify=true;}});if($notify&&$sendNotifications){$order->load(['items','seller']);Mail::to($order->email)->send(new HaloMail('Payment confirmed: '.$order->number,'order',['order'=>$order,'seller'=>false]));if($order->seller)Mail::to($order->seller)->send(new HaloMail('Paid MyGee sale: '.$order->number,'order',['order'=>$order,'seller'=>true]));}return 'order';}
  if($subscription=PlanSubscription::where('payment_reference',$reference)->first()){$this->activatePlan($subscription,$amount,$data);return 'plan';}
  throw new RuntimeException('Payment reference was not found.');
 }

 private function activatePlan(PlanSubscription $subscription,int $amount,array $data):void{
  DB::transaction(function()use($subscription,$amount,$data){
   $subscription=PlanSubscription::with('plan')->lockForUpdate()->findOrFail($subscription->id);
   if($amount!==$subscription->amount*100)throw new RuntimeException('Payment amount does not match the plan.');
   // A duplicate notification must not restore a subscription cancelled after payment.
   if($subscription->status==='active'||($subscription->status==='cancelled'&&data_get($subscription->metadata,'paystack_id')))return;
   if(!in_array($subscription->status,['pending','failed'],true))throw new RuntimeException('This plan payment cannot be activated.');
   $user=$subscription->user()->lockForUpdate()->firstOrFail();
   $user->planSubscriptions()->where('id','!=',$subscription->id)->where('status','active')->update(['status'=>'cancelled','cancelled_at'=>now(),'ends_at'=>now()]);
   $interval=data_get($subscription->metadata,'billing_interval',$subscription->plan->billing_interval);
   $starts=now();
   if(data_get($subscription->metadata,'recurring')){
    if(!is_string(data_get($data,'paid_at'))||blank($data['paid_at']))throw new RuntimeException('The recurring payment date was not returned.');
    $starts=\Carbon\Carbon::parse($data['paid_at']);
    if($starts->gt(now()->addMinutes(5))||$starts->lt($subscription->created_at->copy()->subMinutes(5)))throw new RuntimeException('The recurring payment date does not match this checkout.');
   }
   $ends=match($interval){'month'=>$starts->copy()->addMonthNoOverflow(),'year'=>$starts->copy()->addYearNoOverflow(),default=>null};
   $subscription->update(['status'=>'active','starts_at'=>$starts,'ends_at'=>$ends,'metadata'=>array_merge($subscription->metadata??[],['paystack_id'=>data_get($data,'id'),'paid_at'=>data_get($data,'paid_at')])]);
   $attributes=['plan_id'=>$subscription->plan_id,'plan'=>$subscription->plan->slug];
   if(data_get($subscription->metadata,'onboarding')&&$user->onboarding_completed_at===null)$attributes['plan_selected_at']=now();
   $user->forceFill($attributes)->save();
   app(RecurringPlanBilling::class)->attachInitialPayment($subscription,$data);
  });
 }
 public function transfer(string $event,array $data):void{$withdrawal=Withdrawal::where('reference',data_get($data,'reference'))->first();if(!$withdrawal)return;$status=match($event){'transfer.success'=>'success','transfer.failed'=>'failed','transfer.reversed'=>'reversed',default=>$withdrawal->status};$withdrawal->update(['status'=>$status,'transfer_code'=>data_get($data,'transfer_code',$withdrawal->transfer_code),'failure_reason'=>data_get($data,'reason'),'paid_at'=>$status==='success'?now():$withdrawal->paid_at,'metadata'=>array_merge($withdrawal->metadata??[],['paystack_event'=>$event])]);}
}
