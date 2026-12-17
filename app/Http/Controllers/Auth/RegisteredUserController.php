<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\ContactlessCard;
use App\Models\Profile;
use App\Models\User;
use App\Models\LoginOtp;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Mail;
use App\Mail\HaloMail;
use Illuminate\View\View;
use App\Models\Plan;

class RegisteredUserController extends Controller
{
    public function create(): View { return view('auth.register'); }
    public function store(Request $request): RedirectResponse {
        $data=$request->validate(['name'=>['required','string','max:120'],'email'=>['required','email','max:255','unique:users'],'phone'=>['required','string','max:32','regex:/^\\+?[0-9()\\-\\s]{7,32}$/'],'password'=>['required','confirmed','min:8']]);
        $phone=preg_replace('/[^0-9+]/','',$data['phone']);
        if(User::where('whatsapp_phone',$phone)->exists())return back()->withErrors(['phone'=>'That phone number is already connected to an account.'])->withInput();
        $code=(string)random_int(100000,999999);
        $cardId=$request->session()->get('contactless_card_id');
        $user=DB::transaction(function()use($data,$phone,$code,$cardId){
            $freePlan=Plan::where('is_active',true)->where('price',0)->orderByRaw("CASE WHEN slug = 'free' THEN 0 ELSE 1 END")->orderBy('sort_order')->firstOrFail();
            $user=User::create(['name'=>$data['name'],'email'=>$data['email'],'whatsapp_phone'=>$phone,'password'=>$data['password'],'plan'=>$freePlan->slug,'plan_id'=>$freePlan->id]);
            Profile::create(['user_id'=>$user->id,'display_name'=>$user->name,'slug'=>$this->uniqueSlug($user->name),'phone'=>$phone]);
            LoginOtp::create(['user_id'=>$user->id,'code_hash'=>Hash::make($code),'expires_at'=>now()->addMinutes(10)]);
            if($cardId)ContactlessCard::whereKey($cardId)->update(['user_id'=>$user->id]);
            Mail::to($user)->send(new HaloMail('Verify your new MyGee account','login-otp',compact('code','user')));
            event(new Registered($user));return $user;
        });
        $request->session()->forget('contactless_card_id');
        $request->session()->put(['login_otp_user'=>$user->id,'login_otp_signup'=>true,'login_otp_email'=>$user->email]);
        return redirect()->route('login.otp')->with('status','We sent a six-digit verification code to your email.');
    }
    private function uniqueSlug(string $name): string {
        $base=Str::slug($name) ?: 'halo'; $slug=$base; $i=2;
        while(Profile::where('slug',$slug)->exists()) $slug=$base.'-'.$i++;
        return $slug;
    }
}
