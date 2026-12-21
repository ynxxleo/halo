@php
    $previewMode = $mode ?? 'profile';
    $previewProfile = $profile ?? auth()->user()->profile;
    $previewName = old('display_name', $previewProfile?->display_name ?: auth()->user()->name);
    $previewBio = old('bio', $previewProfile?->bio ?: 'A little about you, and everything you have to share.');
    $previewSocials = collect(\App\Support\SocialProfiles::normalize((array) old('socials', $previewProfile?->socials ?? [])))->only(array_keys(\App\Support\SocialProfiles::FIELDS))->filter(fn($url) => is_string($url) && filter_var($url, FILTER_VALIDATE_URL) && in_array(strtolower(parse_url($url, PHP_URL_SCHEME) ?? ''), ['http','https'], true));
    $previewLinks = collect(old('links', $linkRows ?? $previewProfile?->links?->where('type','!=','phone')->map(fn($link)=>['title'=>$link->title,'url'=>$link->url])->all() ?? []))->filter(fn($link)=>filled($link['title'] ?? null) && (!filled($link['id'] ?? null) || (bool)$previewProfile?->links?->firstWhere('id',(int)$link['id'])?->is_active))->take(3);
@endphp
<div class="onboarding-preview-heading"><span class="onboarding-eyebrow">A LITTLE PREVIEW</span><h2>{{ $previewMode === 'store' ? 'Your corner of commerce.' : ($previewMode === 'booking' ? 'Make room for what you do.' : 'Your world. One beautiful page.') }}</h2><p>{{ $previewMode === 'store' ? 'A shop that feels like you, right beside your links.' : ($previewMode === 'booking' ? 'Give your time and expertise a place to be discovered.' : 'Your details come together here as you fill them in.') }}</p></div>
<div class="onboarding-mockup-stage" data-preview-mode="{{ $previewMode }}">
    <div class="onboarding-floating-chip chip-link">@include('partials.onboarding-icon',['icon'=>'link']) <span>All your links</span></div>
    <div class="onboarding-floating-chip chip-{{ $previewMode }}">@include('partials.onboarding-icon',['icon'=>$previewMode === 'store' ? 'store' : ($previewMode === 'booking' ? 'calendar' : 'spark')])<span>{{ $previewMode === 'store' ? 'Made to sell' : ($previewMode === 'booking' ? 'Time to connect' : 'Made for you') }}</span></div>
    <div class="onboarding-phone-preview" data-preview-theme="{{ old('theme',$previewProfile?->theme ?: 'editorial-aura') }}">
        <div class="onboarding-phone-camera" aria-hidden="true"></div>
        <div class="onboarding-preview-cover"><span>mygee<span>↗</span></span></div>
        <div class="onboarding-preview-identity">
            <div class="onboarding-preview-avatar"><span data-preview-initials>{{ mb_strtoupper(mb_substr($previewName,0,2)) }}</span><img data-preview-avatar @if($previewProfile?->avatar_path) src="{{ Storage::url($previewProfile->avatar_path) }}" @else hidden @endif alt=""></div>
            <h3 data-preview-name>{{ $previewName }}</h3><p data-preview-bio>{{ $previewBio }}</p>
            <span class="onboarding-preview-address">mygee.ng/<span data-preview-slug>{{ old('slug',$previewProfile?->slug ?: 'your-name') }}</span></span>
        </div>
        <div class="onboarding-preview-socials" aria-label="Social profiles preview" data-preview-socials @if($previewSocials->isEmpty()) hidden @endif>
            @foreach(\App\Support\SocialProfiles::FIELDS as $platform=>$socialField)<a data-preview-social="{{ $platform }}" @if($previewSocials->has($platform)) href="{{ $previewSocials[$platform] }}" @else hidden @endif target="_blank" rel="noopener noreferrer" aria-label="{{ $socialField['label'] }}" title="{{ $socialField['label'] }}">@include('partials.public-profile-icon',['icon'=>$platform])</a>@endforeach
        </div>
        @if($previewMode === 'store')
            <div class="onboarding-preview-shop"><div><small>THE COLLECTION</small><h4 data-preview-store-title>{{ old('shop_title',$previewProfile?->store_banner_title ?: 'A little something, made by me.') }}</h4></div><div class="onboarding-preview-product-art">@include('partials.onboarding-icon',['icon'=>'image'])<img data-preview-product-image hidden alt=""></div><div class="onboarding-preview-product-info"><b data-preview-product-name>{{ old('name', $product->name ?? 'Your first product') }}</b><span>₦<span data-preview-product-price>{{ number_format((int)old('price', $product->price ?? 0)) }}</span></span></div><span class="onboarding-preview-button">View product @include('partials.onboarding-icon',['icon'=>'arrow'])</span></div>
        @elseif($previewMode === 'booking')
            <div class="onboarding-preview-booking"><div class="onboarding-preview-service-icon">@include('partials.onboarding-icon',['icon'=>'calendar'])</div><span class="onboarding-preview-tag">LET’S MAKE TIME</span><h4 data-preview-booking-name>{{ old('name',$service->name ?? 'A conversation with you') }}</h4><p data-preview-booking-description>{{ old('description',$service->description ?? 'A service, session or experience worth making time for.') }}</p><div class="onboarding-preview-booking-details"><span>@include('partials.onboarding-icon',['icon'=>'clock']) <span data-preview-duration>{{ old('duration_minutes',$service->duration_minutes ?? 30) }}</span> min</span><b>₦<span data-preview-booking-price>{{ number_format((int)old('price',$service->price ?? 0)) }}</span></b></div><span class="onboarding-preview-button">Choose a time @include('partials.onboarding-icon',['icon'=>'arrow'])</span></div>
        @else
            <div class="onboarding-preview-links">@for($i=0;$i<3;$i++)<span data-preview-link="{{ $i }}" @if(!isset($previewLinks->values()[$i]) && $i>0) hidden @endif><b>{{ $previewLinks->values()[$i]['title'] ?? 'Your first link' }}</b>@include('partials.onboarding-icon',['icon'=>'external'])</span>@endfor</div>
        @endif
        <div class="onboarding-preview-credit">MyGee <span>by Contactless</span></div>
    </div>
</div>
<p class="onboarding-preview-caption">A preview of your page. You can keep refining it after setup.</p>
