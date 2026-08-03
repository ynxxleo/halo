<?php

namespace App\Http\Controllers;

use App\Models\Link;
use App\Models\OnboardingMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OnboardingController extends Controller
{
    private const QUESTIONS = [
        'What should people call you—or your brand?',
        'In a sentence or two, what do you do and who do you help?',
        'What are the most important things visitors should be able to do?',
        "Add your important links one per line using: Link name | URL\nExample: Book a consultation | https://cal.com/your-name",
        'Choose a visual direction: soft editorial, bold digital, minimal clean, or warm playful.',
        'Choose the public address for your Halo page. This is not your email address. Enter a short name such as kemi-studio, which becomes '."https://halo.getcontactless.com.ng/kemi-studio".'.',
        'Finally, add your social profile URLs—Instagram, X, TikTok, LinkedIn, YouTube, or Facebook—one per line.',
    ];

    public function show(Request $request): View {
        $messages=$request->user()->onboardingMessages()->oldest()->get();
        $answered=$messages->where('role','user')->pluck('step')->unique();
        $nextStep=collect(range(0,6))->first(fn($step)=>!$answered->contains($step)) ?? 6;
        $profile=$request->user()->profile()->with('links')->firstOrFail();
        $linkRows=$profile->links->where('type','!=','phone')->take(4)->map(fn($link)=>['title'=>(string)$link->title,'url'=>(string)$link->url])->values()->all();
        while(count($linkRows)<4)$linkRows[]=['title'=>'','url'=>''];
        return view('pages.onboarding', [
            'messages'=>$messages,
            'profile'=>$profile,
            'linkRows'=>$linkRows,
            'socialRows'=>(array)($profile->socials??[]),
            'nextStep'=>$nextStep,
            'complete'=>$answered->contains(6),
        ]);
    }
    public function review(Request $request): View {
        $profile=$request->user()->profile()->with('links')->firstOrFail();
        $goals=$request->user()->onboardingMessages()->where('role','user')->where('step',2)->latest()->value('content');
        return view('pages.review',compact('profile','goals'));
    }
    public function setup(Request $request): RedirectResponse {
        abort_unless($request->user()->hasPlanFeature('link_pages'),403,'Your current plan does not include page publishing.');
        $profile=$request->user()->profile;
        $data=$request->validate([
            'display_name'=>['required','string','max:120'],'bio'=>['required','string','max:1000'],
            'slug'=>['required','alpha_dash','max:100',Rule::unique('profiles','slug')->ignore($profile->id)],
            'phone'=>['required','string','max:32','regex:/^\\+?[0-9()\\-\\s]{7,32}$/'],
            'theme'=>['required','in:editorial-aura,noir-portfolio,citrus-studio,ocean-glass,clay-journal,neon-grid'],
            'links'=>['nullable','array','max:8'],'links.*.title'=>['nullable','required_with:links.*.url','string','max:120'],'links.*.url'=>['nullable','url','max:2048'],
            'socials'=>['nullable','array'],'socials.*'=>['nullable','url','max:2048'],
        ]);
        $phone=preg_replace('/[^0-9+]/','',$data['phone']);
        $profile->update(['display_name'=>$data['display_name'],'bio'=>$data['bio'],'slug'=>Str::slug($data['slug']),'phone'=>$phone,'theme'=>$data['theme'],'socials'=>collect($data['socials']??[])->filter()->all()]);
        $request->user()->update(['whatsapp_phone'=>$phone]);
        $profile->links()->where('type','!=','phone')->delete();
        foreach(collect($data['links']??[])->filter(fn($link)=>filled($link['title']??null)&&filled($link['url']??null))->values() as $position=>$link)$profile->links()->create(['title'=>$link['title'],'url'=>$link['url'],'position'=>$position,'is_active'=>true]);
        return redirect()->route('review')->with('status','Your page details are saved.');
    }
    public function published(Request $request): View {
        return view('pages.published',['profile'=>$request->user()->profile()->with('links')->firstOrFail()]);
    }
    public function message(Request $request): JsonResponse {
        $data=$request->validate(['content'=>['required','string','max:4000'],'step'=>['required','integer','min:0','max:6']]);
        OnboardingMessage::create([...$data,'user_id'=>$request->user()->id,'role'=>'user']);
        $profile=$request->user()->profile;
        match($data['step']) {
            0 => $profile->update(['display_name'=>$data['content']]),
            1 => $profile->update(['bio'=>$data['content']]),
            3 => $this->storeLinks($profile->id,$data['content']),
            4 => $profile->update(['theme'=>Str::slug($data['content'])]),
            5 => $this->setSlug($profile,$data['content']),
            6 => $this->storeSocials($profile,$data['content']),
            default => null,
        };
        $complete=$data['step']===6;
        $reply=$complete ? 'That’s everything I need. Your Halo draft is ready to review.' : self::QUESTIONS[$data['step']+1];
        OnboardingMessage::create(['user_id'=>$request->user()->id,'role'=>'assistant','content'=>$reply,'step'=>$data['step']+1]);
        return response()->json(['reply'=>$reply,'complete'=>$complete,'redirect'=>$complete?route('review'):null]);
    }
    public function publish(Request $request): RedirectResponse {
        $request->user()->profile->update(['is_published'=>true,'published_at'=>now()]);
        $request->user()->cards()->whereNull('profile_id')->update(['profile_id'=>$request->user()->profile->id,'status'=>'active','activated_at'=>now()]);
        return redirect()->route('published');
    }
    private function storeLinks(int $profileId,string $content): void {
        Link::where('profile_id',$profileId)->where('type','!=','phone')->delete();
        collect(preg_split('/[\\n,]+/',$content))->map(fn($entry)=>trim($entry))->filter()->each(function($entry,$i)use($profileId){
            [$title,$url]=str_contains($entry,'|')?array_map('trim',explode('|',$entry,2)):[null,$entry];
            $normalized=Str::startsWith($url,['http://','https://'])?$url:'https://'.$url;
            Link::create(['profile_id'=>$profileId,'title'=>$title ?: (parse_url($normalized,PHP_URL_HOST) ?: 'My link'),'url'=>$normalized,'position'=>$i]);
        });
    }
    private function setSlug($profile,string $value): void {
        $slug=Str::slug(Str::afterLast($value,'/')) ?: $profile->slug;
        if(!\App\Models\Profile::where('slug',$slug)->whereKeyNot($profile->id)->exists()) $profile->update(['slug'=>$slug]);
    }
    private function storeSocials($profile,string $content):void {
        $socials=$profile->socials??[];
        collect(preg_split('/[,\\n]+/',$content))->map(fn($url)=>trim($url))->filter()->each(function($url)use(&$socials){
            $normalized=Str::startsWith($url,['http://','https://'])?$url:'https://'.$url;
            $host=strtolower(parse_url($normalized,PHP_URL_HOST)??'');
            $platform=match(true){str_contains($host,'instagram.')=>'instagram',str_contains($host,'twitter.')||$host==='x.com'||str_ends_with($host,'.x.com')=>'x',str_contains($host,'tiktok.')=>'tiktok',str_contains($host,'linkedin.')=>'linkedin',str_contains($host,'youtube.')||str_contains($host,'youtu.be')=>'youtube',str_contains($host,'facebook.')||str_contains($host,'fb.com')=>'facebook',default=>null};
            if($platform)$socials[$platform]=$normalized;
        });
        $profile->update(['socials'=>$socials]);
    }
}
