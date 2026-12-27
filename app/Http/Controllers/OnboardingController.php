<?php

namespace App\Http\Controllers;

use App\Models\Link;
use App\Models\Plan;
use App\Models\Product;
use App\Services\BookingServiceManager;
use App\Support\SocialProfiles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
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
        'Choose the public address for your MyGee page. This is not your email address. Enter a short name such as kemi-studio, which becomes '."https://mygee.ng/kemi-studio".'.',
        'Finally, add your social profile URLs—Instagram, X, TikTok, LinkedIn, YouTube, or Facebook—one per line.',
    ];

    public function plans(Request $request): View
    {
        return view('pages.onboarding-plans', ['plans' => Plan::where('is_active', true)->orderBy('sort_order')->orderBy('price')->get()->filter(fn (Plan $plan) => $plan->hasFeature('link_pages'))->values()]);
    }

    public function show(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->requirePlan($request)) return $redirect;
        $profile = $request->user()->profile()->with('links')->firstOrFail();
        $linkRows = $profile->links->where('type', '!=', 'phone')->map(fn ($link) => ['id' => $link->id, 'title' => $link->title, 'url' => $link->url])->values()->all();
        while (count($linkRows) < 3) $linkRows[] = ['id' => null, 'title' => '', 'url' => ''];
        return view('pages.onboarding', ['profile' => $profile, 'linkRows' => $linkRows, 'socialRows' => (array) ($profile->socials ?? [])]);
    }

    public function setup(Request $request): RedirectResponse
    {
        if ($redirect = $this->requirePlan($request)) return $redirect;
        abort_unless($request->user()->onboardingHasFeature('link_pages'), 403);
        $profile = $request->user()->profile;
        $input = $request->all();
        if (is_array($input['socials'] ?? null)) $input['socials'] = SocialProfiles::normalize($input['socials']);
        $data = Validator::make($input, [
            'display_name' => ['required', 'string', 'max:120'], 'bio' => ['required', 'string', 'max:1000'],
            'slug' => ['required', 'alpha_dash:ascii', 'max:100', Rule::unique('profiles', 'slug')->ignore($profile->id)],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^\+?[0-9()\-\s]{7,32}$/'],
            'theme' => ['required', Rule::in(['editorial-aura','noir-portfolio','citrus-studio','ocean-glass','clay-journal','neon-grid'])],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'links' => ['nullable', 'array', 'max:20'],
            'links.*.id' => ['nullable', 'integer', Rule::exists('links', 'id')->where('profile_id', $profile->id)->where(fn ($q) => $q->where('type', '!=', 'phone'))],
            'links.*.title' => ['nullable', 'required_with:links.*.url', 'string', 'max:120'],
            'links.*.url' => ['nullable', 'required_with:links.*.title', 'url:http,https', 'max:2048'],
            'socials' => ['nullable', 'array:instagram,x,tiktok,linkedin,youtube,facebook'],
            'socials.*' => ['nullable', 'url:http,https', 'max:2048'],
        ], ['socials.*.url' => 'Enter a social username or a full http:// or https:// profile link.'])->validate();
        if ($data['theme'] !== 'editorial-aura') abort_unless($request->user()->onboardingHasFeature('premium_templates'), 403);
        $avatar = $request->hasFile('avatar') ? $request->file('avatar')->store('avatars', 'public') : null;
        $oldAvatar = $profile->avatar_path;
        try {
            DB::transaction(function () use ($request, $profile, $data, $avatar) {
                $attributes = [
                    'display_name' => $data['display_name'], 'bio' => $data['bio'], 'slug' => $data['slug'],
                    'phone' => filled($data['phone'] ?? null) ? preg_replace('/[^0-9+]/', '', $data['phone']) : null,
                    'theme' => $data['theme'], 'socials' => collect(array_replace((array) ($profile->socials ?? []), $data['socials'] ?? []))->filter()->all(),
                ];
                if ($avatar) $attributes['avatar_path'] = $avatar;
                $profile->update($attributes);
                $position = (int) $profile->links()->max('position') + 1;
                foreach ($data['links'] ?? [] as $row) {
                    $existing = filled($row['id'] ?? null) ? $profile->links()->where('type', '!=', 'phone')->findOrFail($row['id']) : null;
                    if (blank($row['title'] ?? null) && blank($row['url'] ?? null)) { $existing?->delete(); continue; }
                    if ($existing) $existing->update(['title' => $row['title'], 'url' => $row['url']]);
                    else $profile->links()->create(['title' => $row['title'], 'url' => $row['url'], 'position' => $position++, 'is_active' => true]);
                }
                $request->user()->forceFill(['profile_setup_at' => now()])->save();
            });
        } catch (\Throwable $error) {
            if ($avatar) Storage::disk('public')->delete($avatar);
            throw $error;
        }
        if ($avatar && $oldAvatar) Storage::disk('public')->delete($oldAvatar);
        return redirect()->route($request->user()->onboarding_completed_at ? 'links' : 'onboarding.business')->with('status', 'Your link page is saved.');
    }

    public function business(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->requireProfile($request)) return $redirect;
        return view('pages.onboarding-business', ['profile' => $request->user()->profile]);
    }

    public function saveBusiness(Request $request): RedirectResponse
    {
        if ($redirect = $this->requireProfile($request)) return $redirect;
        $data = $request->validate(['mode' => ['required', Rule::in(['store', 'bookings', 'skip'])]]);
        if ($data['mode'] !== 'skip') abort_unless($request->user()->onboardingHasFeature($data['mode'] === 'store' ? 'commerce' : 'bookings'), 403);
        $request->user()->forceFill(['onboarding_business_mode' => $data['mode']])->save();
        return redirect()->route(match ($data['mode']) { 'store' => 'onboarding.store', 'bookings' => 'onboarding.booking', default => 'review' });
    }

    public function store(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->requireProfile($request)) return $redirect;
        abort_unless($request->user()->onboardingHasFeature('commerce'), 403);
        return view('pages.onboarding-store', ['profile' => $request->user()->profile, 'product' => $request->user()->products()->find($request->user()->onboarding_product_id)]);
    }

    public function saveStore(Request $request): RedirectResponse
    {
        if ($redirect = $this->requireProfile($request)) return $redirect;
        abort_unless($request->user()->onboardingHasFeature('commerce'), 403);
        $data = $request->validate([
            'shop_title' => ['required', 'string', 'max:160'], 'shop_subtitle' => ['nullable', 'string', 'max:500'],
            'store_theme' => ['required', Rule::in(['atelier-shop','future-market','warm-goods'])],
            'name' => ['required', 'string', 'max:160'], 'description' => ['nullable', 'string', 'max:5000'],
            'type' => ['required', Rule::in(['digital','physical','service'])], 'price' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'stock' => ['nullable', 'integer', 'min:0', 'max:1000000000'], 'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'file' => ['nullable', 'file', 'max:51200'],
        ]);
        $stored = [];
        if ($request->hasFile('image')) $stored['image_path'] = $request->file('image')->store('products', 'public');
        if ($request->hasFile('file')) $stored['file_path'] = $request->file('file')->store('products/files');
        $old = [];
        try {
            DB::transaction(function () use ($request, $data, $stored, &$old) {
                $user = $request->user()->newQuery()->lockForUpdate()->findOrFail($request->user()->id);
                $product = $user->products()->find($user->onboarding_product_id);
                $attributes = array_intersect_key($data, array_flip(['name','description','type','price','stock'])) + $stored;
                if ($product) {
                    foreach ($stored as $field => $_) if ($product->$field) $old[$field] = $product->$field;
                    $product->update($attributes);
                } else {
                    $base = Str::slug($data['name']) ?: 'my-first-product'; $slug = $base; $number = 2;
                    while (Product::withTrashed()->where('user_id', $user->id)->where('slug', $slug)->exists()) $slug = $base.'-'.$number++;
                    $product = $user->products()->create($attributes + ['slug' => $slug, 'currency' => 'NGN', 'is_active' => (bool) $user->onboarding_completed_at, 'status' => 'active']);
                }
                $user->profile->update(['store_banner_title' => $data['shop_title'], 'store_banner_subtitle' => $data['shop_subtitle'] ?? null, 'store_theme' => $data['store_theme']]);
                $user->forceFill(['onboarding_business_mode' => 'store', 'onboarding_product_id' => $product->id])->save();
            });
        } catch (\Throwable $error) {
            foreach ($stored as $field => $path) Storage::disk($field === 'image_path' ? 'public' : 'local')->delete($path);
            throw $error;
        }
        foreach ($old as $field => $path) Storage::disk($field === 'image_path' ? 'public' : 'local')->delete($path);
        $request->user()->refresh();
        return redirect()->route('review')->with('status', 'Your store and first product are saved.');
    }

    public function booking(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->requireProfile($request)) return $redirect;
        abort_unless($request->user()->onboardingHasFeature('bookings'), 403);
        return view('pages.onboarding-booking', ['profile' => $request->user()->profile, 'service' => $request->user()->bookingServices()->find($request->user()->onboarding_booking_service_id)]);
    }

    public function saveBooking(Request $request, BookingServiceManager $manager): RedirectResponse
    {
        if ($redirect = $this->requireProfile($request)) return $redirect;
        abort_unless($request->user()->onboardingHasFeature('bookings'), 403);
        $data = $request->validate(BookingServiceManager::rules());
        BookingServiceManager::validateSchedule($data);
        DB::transaction(function () use ($request, $manager, $data) {
            $user = $request->user()->newQuery()->lockForUpdate()->findOrFail($request->user()->id);
            if (!$user->onboarding_completed_at) $data['is_active'] = false;
            $service = $user->bookingServices()->find($user->onboarding_booking_service_id);
            if ($service) $service->update($data);
            else $service = $manager->create($user, $data);
            $user->forceFill(['onboarding_business_mode' => 'bookings', 'onboarding_booking_service_id' => $service->id])->save();
        });
        $request->user()->refresh();
        return redirect()->route('review')->with('status', 'Your booking service is saved.');
    }

    public function review(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->requireProfile($request)) return $redirect;
        if (!$request->user()->onboarding_completed_at && $request->user()->onboardingNextRoute() !== 'review') return redirect()->route($request->user()->onboardingNextRoute());
        $profile = $request->user()->profile()->with('links')->firstOrFail();
        $mode = $request->user()->onboarding_business_mode;
        return view('pages.onboarding-ready', ['profile' => $profile,
            'product' => $mode === 'store' ? $request->user()->products()->find($request->user()->onboarding_product_id) : null,
            'service' => $mode === 'bookings' ? $request->user()->bookingServices()->find($request->user()->onboarding_booking_service_id) : null,
            'selectedPlan' => $request->user()->onboardingSelectedPlan(),
            'billingInterval' => $request->user()->onboardingBillingInterval(),
            'needsPayment' => $request->user()->onboardingNeedsPayment(),
            'pendingCheckout' => $request->user()->onboardingPendingCheckout(),
        ]);
    }

    public function publish(Request $request): RedirectResponse
    {
        if ($redirect = $this->requireProfile($request)) return $redirect;
        if (!$request->user()->onboarding_completed_at && $request->user()->onboardingNextRoute() !== 'review') return redirect()->route($request->user()->onboardingNextRoute());
        if ($request->user()->onboardingNeedsPayment()) return redirect()->route('review')->withErrors(['payment'=>'Your setup is saved. Complete the Paystack payment below before publishing.']);
        DB::transaction(function () use ($request) {
            $planId = $request->user()->onboardingSelectedPlan()?->id;
            $plan = Plan::whereKey($planId)->lockForUpdate()->firstOrFail();
            $user = $request->user()->newQuery()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($user->onboardingSelectedPlan()?->id === $plan->id && $plan->is_active && $plan->hasFeature('link_pages'), 403);
            if ($user->onboardingNeedsPayment()) throw \Illuminate\Validation\ValidationException::withMessages(['payment'=>'Complete payment before publishing.']);
            if (!$user->onboarding_completed_at && $plan->price === 0 && $user->plan_id !== $plan->id) {
                app(\App\Services\RecurringPlanBilling::class)->assertCanChange($user);
                $user->planSubscriptions()->where('status','active')->update(['status'=>'cancelled','cancelled_at'=>now(),'ends_at'=>now()]);
                $user->forceFill(['plan_id'=>$plan->id,'plan'=>$plan->slug])->save();
                $user->unsetRelation('planRecord');
            }
            abort_unless($user->hasPlanFeature('link_pages'), 403);
            if (!$plan->hasFeature('premium_templates')) $user->profile->update(['theme'=>'editorial-aura']);
            if (!$user->onboarding_completed_at) {
                if ($user->onboarding_business_mode === 'store' && $user->hasPlanFeature('commerce')) $user->products()->whereKey($user->onboarding_product_id)->where('status','active')->update(['is_active'=>true]);
                if ($user->onboarding_business_mode === 'bookings' && $user->hasPlanFeature('bookings')) $user->bookingServices()->whereKey($user->onboarding_booking_service_id)->update(['is_active'=>true]);
            }
            $user->profile->update(['is_published' => true, 'published_at' => now()]);
            $user->forceFill(['onboarding_completed_at' => now()])->save();
            $user->cards()->whereNull('profile_id')->update(['profile_id' => $user->profile->id, 'status' => 'active', 'activated_at' => now()]);
        });
        $request->user()->refresh();
        return redirect()->route('published');
    }

    public function published(Request $request): View
    {
        return view('pages.published', ['profile' => $request->user()->profile()->with('links')->firstOrFail()]);
    }

    private function requirePlan(Request $request): ?RedirectResponse
    {
        $user = $request->user();
        $plan = $user->onboardingSelectedPlan();
        return !$user->onboarding_completed_at && (!$user->plan_selected_at || !$plan || !$plan->is_active || !$plan->hasFeature('link_pages') || !$plan->supportsBillingInterval($user->onboardingBillingInterval())) ? redirect()->route('onboarding.plans') : null;
    }

    private function requireProfile(Request $request): ?RedirectResponse
    {
        if ($redirect = $this->requirePlan($request)) return $redirect;
        return !$request->user()->profile_setup_at && !$request->user()->onboarding_completed_at ? redirect()->route('onboarding') : null;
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
        $reply=$complete ? 'That’s everything I need. Your MyGee draft is ready to review.' : self::QUESTIONS[$data['step']+1];
        OnboardingMessage::create(['user_id'=>$request->user()->id,'role'=>'assistant','content'=>$reply,'step'=>$data['step']+1]);
        return response()->json(['reply'=>$reply,'complete'=>$complete,'redirect'=>$complete?route('review'):null]);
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
