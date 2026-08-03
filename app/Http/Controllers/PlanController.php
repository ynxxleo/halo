<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use App\Services\PaystackService;

class PlanController extends Controller
{
    public function index():View{return view('pages.pricing',['plans'=>Plan::where('is_active',true)->orderBy('sort_order')->orderBy('price')->get()]);}
    public function upgrade(Request $request,Plan $plan,PaystackService $paystack):RedirectResponse{
        abort_unless($plan->is_active,404);$user=$request->user();
        if($user->plan_id===$plan->id)return back()->with('status','You are already on the '.$plan->name.' plan.');
        if($plan->price>0&&config('services.payments.driver')==='paystack'){
            $reference='halo-plan-'.str()->lower(str()->random(24));
            $subscription=$user->planSubscriptions()->create(['plan_id'=>$plan->id,'status'=>'pending','amount'=>$plan->price,'currency'=>'NGN','payment_reference'=>$reference,'starts_at'=>now(),'metadata'=>['payment_driver'=>'paystack']]);
            try{$payment=$paystack->initialize($user->email,$plan->price,$reference,route('paystack.callback'),['type'=>'plan','subscription_id'=>$subscription->id,'user_id'=>$user->id]);return redirect()->away($payment['authorization_url']);}catch(\Throwable $e){$subscription->update(['status'=>'failed']);report($e);return back()->withErrors(['payment'=>'Paystack checkout could not be started. Please try again.']);}
        }
        DB::transaction(function()use($user,$plan){
            $endsAt=match($plan->billing_interval){'month'=>now()->addMonth(),'year'=>now()->addYear(),default=>null};
            $user->planSubscriptions()->where('status','active')->update(['status'=>'cancelled','cancelled_at'=>now(),'ends_at'=>now()]);
            $user->planSubscriptions()->create(['plan_id'=>$plan->id,'status'=>'active','amount'=>$plan->price,'currency'=>'NGN','payment_reference'=>'MANUAL-'.str()->upper(str()->random(12)),'starts_at'=>now(),'ends_at'=>$endsAt,'metadata'=>['payment_driver'=>config('services.payments.driver','manual')]]);
            $user->update(['plan_id'=>$plan->id,'plan'=>$plan->slug]);
        });
        return redirect()->route('settings')->with('status','Your account is now on the '.$plan->name.' plan.');
    }
}
