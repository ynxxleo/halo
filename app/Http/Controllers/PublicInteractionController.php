<?php

namespace App\Http\Controllers;

use App\Models\Link;
use App\Models\Profile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use App\Mail\HaloMail;

class PublicInteractionController extends Controller
{
    public function link(Link $link):RedirectResponse{
        abort_unless($link->is_active&&$link->profile->is_published,404);
        $link->increment('click_count');
        return redirect()->away($link->url);
    }
    public function subscribe(Request $request,Profile $profile):RedirectResponse{
        abort_unless($profile->is_published,404);
        $data=$request->validate(['email'=>['required','email','max:255'],'name'=>['nullable','string','max:120']]);
        $subscriber=$profile->user->subscribers()->updateOrCreate(['email'=>$data['email']],$data+['source'=>'profile','status'=>'subscribed','subscribed_at'=>now()]);
        Mail::to($subscriber->email)->send(new HaloMail('You’re subscribed to '.$profile->display_name,'subscriber',compact('subscriber','profile')+['creator'=>false]));
        Mail::to($profile->user)->send(new HaloMail('You have a new MyGee subscriber','subscriber',compact('subscriber','profile')+['creator'=>true]));
        return back()->with('status','You are subscribed.');
    }
}
