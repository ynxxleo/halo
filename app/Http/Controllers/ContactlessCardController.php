<?php

namespace App\Http\Controllers;

use App\Models\ContactlessCard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ContactlessCardController extends Controller
{
    public function order(Request $request): RedirectResponse {
        $data=$request->validate(['printed_name'=>['required','string','max:28'],'finish'=>['required','in:mint,black,pearl'],'email'=>['required','email'],'country'=>['required','string','max:100'],'address'=>['required','string','max:1000']]);
        $card=ContactlessCard::create(['user_id'=>$request->user()?->id,'printed_name'=>$data['printed_name'],'finish'=>$data['finish'],'shipping_address'=>['email'=>$data['email'],'country'=>$data['country'],'address'=>$data['address']]]);
        if(!$request->user())$request->session()->put('contactless_card_id',$card->id);
        return redirect()->route($request->user()?'card.manage':'register')->with('status','Your Contactless card is reserved.');
    }
    public function update(Request $request,ContactlessCard $card): RedirectResponse {
        abort_unless($card->user_id===$request->user()->id,403);
        $data=$request->validate(['destination_type'=>['required','in:profile,url,vcard'],'destination_url'=>['nullable','required_if:destination_type,url','url','max:2048'],'status'=>['required','in:active,paused']]);
        $card->update($data);return back()->with('status','Card updated.');
    }
    public function tap(string $uid): RedirectResponse {
        $card=ContactlessCard::where('card_uid',$uid)->where('status','active')->firstOrFail();
        abort_unless($card->profile,404);
        if($card->destination_type==='url'){
            $card->increment('tap_count');$card->update(['last_tapped_at'=>now()]);
            return redirect()->away($card->destination_url);
        }
        $query=['tap'=>$card->card_uid];
        if($card->destination_type==='vcard')$query['download']='vcard';
        $url=route('profile.show',$card->profile->slug).'?'.http_build_query($query);
        return redirect()->away($url);
    }
}
