<?php
namespace App\Http\Controllers;
use App\Services\PaystackPaymentProcessor;use App\Services\PaystackService;use Illuminate\Http\RedirectResponse;use Illuminate\Http\Request;use Symfony\Component\HttpFoundation\Response;
class PaystackController extends Controller{
 public function callback(Request $request,PaystackService $paystack,PaystackPaymentProcessor $processor):RedirectResponse{
  $reference=$this->callbackReference($request);
  if($reference===null)return redirect()->route('pricing')->withErrors(['payment'=>'This payment link is incomplete or invalid. Return to your account to check its payment status.']);
  try{
   if(!\App\Models\Order::where('payment_reference',$reference)->exists()&&!\App\Models\PlanSubscription::where('payment_reference',$reference)->exists()){
    return redirect()->route('pricing')->withErrors(['payment'=>'We could not find this checkout. Return to your account to check its payment status.']);
   }
   $data=$paystack->verifyForCallback($reference);
   if(!is_string(data_get($data,'reference'))||!hash_equals($reference,$data['reference']))throw new \RuntimeException('Paystack verification returned a different payment reference.');
   $type=$processor->charge($data);
   if($type==='plan'){
    $subscription=\App\Models\PlanSubscription::where('payment_reference',$reference)->firstOrFail();
    $owner=$request->user();
    if($owner&&$owner->id===$subscription->user_id&&data_get($subscription->metadata,'onboarding')){
     return redirect()->route($owner->fresh()->onboardingNextRoute())->with('status','Paystack payment confirmed. Review your page and publish when you’re ready.');
    }
    return redirect()->route('settings')->with('status','Paystack payment confirmed.');
   }
   return redirect()->route('order.success',\App\Models\Order::where('payment_reference',$reference)->firstOrFail())->with('status','Paystack payment confirmed.');
  }catch(\Throwable $e){report($e);
  $owner=$request->user();$subscription=\App\Models\PlanSubscription::where('payment_reference',$reference)->first();
  $destination=$owner&&$subscription&&$owner->id===$subscription->user_id&&data_get($subscription->metadata,'onboarding')&&!$owner->onboarding_completed_at?$owner->fresh()->onboardingNextRoute():'pricing';
  return redirect()->route($destination)->withErrors(['payment'=>'We could not finish confirming your payment. If checkout succeeded, do not pay again. Return to your account or retry this confirmation link shortly.']);}
 }
 private function callbackReference(Request $request):?string{
  $reference=$request->query('reference');$alias=$request->query('trxref');
  foreach([$reference,$alias] as $value)if($value!==null&&!is_string($value))return null;
  if($reference!==null&&$reference!==''&&$alias!==null&&$alias!==''&&!hash_equals($reference,$alias))return null;
  $reference=$reference!==null&&$reference!==''?$reference:$alias;
  return is_string($reference)&&preg_match('/\A[A-Za-z0-9._=-]{1,255}\z/',$reference)?$reference:null;
 }
 public function webhook(Request $request,PaystackService $paystack,PaystackPaymentProcessor $processor):Response{if(!$paystack->validSignature($request->getContent(),$request->header('x-paystack-signature')))abort(401);$event=$request->input('event');$data=(array)$request->input('data',[]);try{
 if(app(\App\Services\RecurringPlanBilling::class)->processEvent((string)$event,$data))return response('OK');
 if($event==='charge.success'){
  if(str_starts_with((string)data_get($data,'reference'),'halo_usage_')&&($purchase=\App\Models\SalesAssistant\UsagePurchase::where('reference',data_get($data,'reference'))->first())){
   app(\App\Services\SalesAssistant\UsagePurchases::class)->requestVerification($purchase);return response('OK');
  }
  $order=\App\Models\Order::where('payment_reference',data_get($data,'reference'))->where('metadata->source','whatsapp_ai')->first();
  if($order){
   $cart=\App\Models\SalesAssistant\Cart::where('order_id',$order->id)->where('user_id',$order->seller_id)->firstOrFail();
   $conversation=\App\Models\SalesAssistant\Conversation::findOrFail($cart->conversation_id);
   app(\App\Services\SalesAssistant\Inbox::class)->store($conversation->connection,['sales_payment_reference'=>$order->payment_reference,'verification_trigger'=>'charge.success:'.(string)data_get($data,'id',$order->payment_reference)]);
   return response('OK');
  }
 }
 if($event==='charge.success')$processor->charge($data);if(in_array($event,['transfer.success','transfer.failed','transfer.reversed'],true))$processor->transfer($event,$data);}catch(\Throwable $e){report($e);return response('Webhook processing failed',500);}return response('OK');}
}
