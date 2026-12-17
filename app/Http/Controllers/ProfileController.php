<?php

namespace App\Http\Controllers;

use App\Models\Link;
use App\Models\Profile;
use App\Models\ContactlessCard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function show(Request $request,string $slug): View {
        $profile=Profile::where('slug',$slug)->where('is_published',true)->firstOrFail();
        Profile::whereKey($profile->id)->incrementEach(['view_count'=>1,'bio_click_count'=>1]);
        if($uid=trim((string)$request->query('tap'))){
            $card=ContactlessCard::where('card_uid',$uid)->where('profile_id',$profile->id)->where('status','active')->first();
            if($card){
                $card->increment('tap_count');
                $card->update(['last_tapped_at'=>now()]);
            }
        }
        $profile->refresh()->load([
            'links'=>fn($q)=>$q->where('is_active',true),
            'user.products'=>fn($q)=>$q->where('is_active',true)->where('status','active'),
        ]);
        $bookingServices = $profile->user->is_active && $profile->user->hasPlanFeature('bookings')
            ? $profile->user->bookingServices()->where('is_active', true)->get() : collect();
        return view('pages.maya',compact('profile', 'bookingServices'));
    }
    public function update(Request $request): RedirectResponse {
        $data=$request->validate(
            ['display_name'=>['required','string','max:120'],'bio'=>['nullable','string','max:1000'],'theme'=>['nullable','string','max:60'],'avatar'=>['nullable','image','mimes:jpg,jpeg,png,webp','max:5120'],'featured_image'=>['nullable','image','mimes:jpg,jpeg,png,webp','max:10240']],
            ['avatar.uploaded'=>'The profile image could not reach the server. Choose a JPG, PNG, or WebP file under 5 MB.','avatar.mimes'=>'The profile image must be a JPG, PNG, or WebP file.','featured_image.uploaded'=>'The featured image could not reach the server. Choose a JPG, PNG, or WebP file under 10 MB.','featured_image.mimes'=>'The featured image must be a JPG, PNG, or WebP file.']
        );
        if(isset($data['theme']) && $data['theme'] !== 'editorial-aura' && in_array($data['theme'],['editorial-aura','noir-portfolio','citrus-studio','ocean-glass','clay-journal','neon-grid'],true))abort_unless($request->user()->hasPlanFeature('premium_templates'),403,'Your current plan does not include professional templates.');
        if($request->hasFile('avatar'))$data['avatar_path']=$request->file('avatar')->store('avatars','public');
        if($request->hasFile('featured_image'))$data['featured_image_path']=$request->file('featured_image')->store('featured','public');
        unset($data['avatar'],$data['featured_image']);
        $request->user()->profile->update($data);
        return back()->with('status','Profile updated.');
    }
    public function updateStorefront(Request $request):RedirectResponse {
        abort_unless($request->user()->hasPlanFeature('commerce'),403,'Your current plan does not include Commerce.');
        $data=$request->validate([
            'store_theme'=>['required','in:atelier-shop,future-market,warm-goods'],
            'store_banner_title'=>['required','string','max:120'],
            'store_banner_subtitle'=>['nullable','string','max:300'],
            'store_banner_cta'=>['nullable','string','max:80'],
            'store_banner_url'=>['nullable','url','max:2048'],
            'banner_image'=>['nullable','image','max:10240'],
        ]);
        if($request->hasFile('banner_image'))$data['store_banner_image']=$request->file('banner_image')->store('store-banners','public');
        unset($data['banner_image']);
        $request->user()->profile->update($data);
        return back()->with('status','Store banner updated.');
    }
    public function storeLink(Request $request): RedirectResponse {
        $data=$request->validate(['title'=>['required','string','max:120'],'url'=>['required','url'],'type'=>['nullable','string','max:30']]);
        $data['position']=((int)$request->user()->profile->links()->max('position'))+1;
        $request->user()->profile->links()->create($data);
        return back()->with('status','Link added.');
    }
    public function updateContactLinks(Request $request): RedirectResponse {
        $data=$request->validate([
            'phone'=>['nullable','string','max:32','regex:/^\\+?[0-9()\\-\\s]{7,32}$/'],
            'socials'=>['array'],
            'socials.instagram'=>['nullable','url','max:2048'],
            'socials.x'=>['nullable','url','max:2048'],
            'socials.tiktok'=>['nullable','url','max:2048'],
            'socials.linkedin'=>['nullable','url','max:2048'],
            'socials.youtube'=>['nullable','url','max:2048'],
            'socials.facebook'=>['nullable','url','max:2048'],
        ], ['phone.regex'=>'Enter a valid international phone number.']);
        $profile=$request->user()->profile;
        $phone=preg_replace('/[^0-9+]/','',(string)($data['phone']??''));
        $socials=collect(Arr::get($data,'socials',[]))->filter()->all();
        $profile->update(['phone'=>$phone ?: null,'socials'=>$socials]);

        $phoneLink=$profile->links()->where('type','phone')->first();
        if($phone){
            $values=['title'=>'Call '.$profile->display_name,'url'=>'tel:'.$phone,'icon'=>'phone','is_active'=>true];
            if($phoneLink)$phoneLink->update($values);
            else $profile->links()->create($values+['type'=>'phone','position'=>((int)$profile->links()->max('position'))+1]);
        } elseif($phoneLink) {
            $phoneLink->delete();
        }
        return back()->with('status','Phone number and social accounts updated.');
    }
    public function updateLink(Request $request,Link $link): RedirectResponse {
        abort_unless($link->profile->user_id===$request->user()->id,403);
        $link->update($request->validate(['title'=>['sometimes','string','max:120'],'url'=>['sometimes','url'],'is_active'=>['sometimes','boolean'],'position'=>['sometimes','integer','min:0']]));
        return back()->with('status','Link updated.');
    }
    public function destroyLink(Request $request,Link $link): RedirectResponse {
        abort_unless($link->profile->user_id===$request->user()->id,403); $link->delete();
        return back()->with('status','Link removed.');
    }
}
