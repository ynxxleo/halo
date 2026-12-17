<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use App\Models\LoginOtp;
use App\Models\User;
use App\Mail\HaloMail;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    public function create(): View { return view('auth.login'); }
    public function store(Request $request): RedirectResponse {
        $credentials = $request->validate(['email'=>['required','email'],'password'=>['required','string']]);
        $user=User::where('email',$credentials['email'])->first();
        if(!$user||!Hash::check($credentials['password'],$user->password))return back()->withErrors(['email'=>'These credentials do not match our records.'])->onlyInput('email');
        abort_unless($user->is_active,403,'This account is inactive.');
        $code=(string)random_int(100000,999999);LoginOtp::where('user_id',$user->id)->whereNull('used_at')->delete();
        LoginOtp::create(['user_id'=>$user->id,'code_hash'=>Hash::make($code),'expires_at'=>now()->addMinutes(10)]);
        $request->session()->put(['login_otp_user'=>$user->id,'login_otp_remember'=>$request->boolean('remember'),'login_otp_signup'=>false,'login_otp_email'=>$user->email]);
        Mail::to($user)->send(new HaloMail('Your MyGee sign-in code','login-otp',compact('code','user')));
        return redirect()->route('login.otp');
    }
    public function otp(Request $request):View{abort_unless($request->session()->has('login_otp_user'),403);return view('auth.login-otp');}
    public function resendOtp(Request $request):RedirectResponse{
        $user=User::findOrFail($request->session()->get('login_otp_user'));$code=(string)random_int(100000,999999);
        LoginOtp::where('user_id',$user->id)->whereNull('used_at')->delete();LoginOtp::create(['user_id'=>$user->id,'code_hash'=>Hash::make($code),'expires_at'=>now()->addMinutes(10)]);
        $subject=$request->session()->get('login_otp_signup')?'Your new MyGee verification code':'Your new MyGee sign-in code';Mail::to($user)->send(new HaloMail($subject,'login-otp',compact('code','user')));return back()->with('status','A new code has been sent.');
    }
    public function verifyOtp(Request $request):RedirectResponse{
        $data=$request->validate(['code'=>['required','digits:6']]);$user=User::findOrFail($request->session()->get('login_otp_user'));
        $otp=LoginOtp::where('user_id',$user->id)->whereNull('used_at')->latest()->first();
        if(!$otp||$otp->expires_at->isPast()||$otp->attempts>=5||!Hash::check($data['code'],$otp->code_hash)){if($otp)$otp->increment('attempts');return back()->withErrors(['code'=>'That code is invalid or has expired.']);}
        $otp->update(['used_at'=>now()]);$signup=(bool)$request->session()->pull('login_otp_signup',false);if($signup)$user->forceFill(['email_verified_at'=>now()])->save();Auth::login($user,$request->session()->pull('login_otp_remember',false));$request->session()->forget(['login_otp_user','login_otp_email']);$request->session()->regenerate();
        if($signup)Mail::to($user)->queue(new HaloMail('Welcome to MyGee','signup',compact('user')));else Mail::to($user)->queue(new HaloMail('New login to your MyGee account','login',['user'=>$user,'time'=>now()->format('j M Y, H:i T'),'ip'=>$request->ip()]));
        if($signup){$request->session()->forget('url.intended');return redirect()->route('onboarding.plans');}
        return redirect()->intended(route($user->isAdmin()?'admin.dashboard':($user->onboardingNextRoute())));
    }
    public function destroy(Request $request): RedirectResponse {
        Auth::guard('web')->logout(); $request->session()->invalidate(); $request->session()->regenerateToken();
        return redirect()->route('home');
    }
}
