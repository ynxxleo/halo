@php
    $publicLinks = $profile->links->where('type', '!=', 'phone')->values();
    $publicProducts = $profile->user->hasPlanFeature('commerce') ? $profile->user->products : collect();
    $bookingServices = $bookingServices ?? collect();
    $publicSocials = collect(\App\Support\SocialProfiles::normalize((array) ($profile->socials ?? [])))
        ->only(array_keys(\App\Support\SocialProfiles::FIELDS))
        ->filter(fn ($url) => is_string($url) && filter_var($url, FILTER_VALIDATE_URL)
            && in_array(strtolower(parse_url($url, PHP_URL_SCHEME) ?? ''), ['http', 'https'], true));
    $profileUrl = route('profile.show', $profile->slug);
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="{{ $profile->bio ?: $profile->display_name.' on MyGee' }}">
    <meta name="profile-share-url" content="{{ $profileUrl }}">
    <link rel="canonical" href="{{ $profileUrl }}">
    <title>{{ $profile->display_name }} — MyGee</title>
    <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/css/app.css">
    @include('partials.brand-head')
    <link rel="stylesheet" href="/css/public-profile.css?v=profile-1">
    @if($bookingServices->isNotEmpty())<link rel="stylesheet" href="/css/bookings.css?v=1">@endif
</head>
<body class="public-profile-body theme-{{ $profile->theme }}">
<a class="profile-skip" href="#profile-content">Skip to profile</a>
<div class="profile-frame">
    <aside class="profile-rail" aria-label="Profile navigation">
        <a class="profile-rail-brand" href="{{ route('home') }}" aria-label="MyGee by Contactless home">@include('partials.brand-mark')</a>
        <nav aria-label="Explore this profile">
            <a class="profile-nav-link" href="#about" data-profile-section="about" aria-label="About {{ $profile->display_name }}" title="About" aria-current="location">@include('partials.public-profile-icon', ['icon'=>'person'])</a>
            @if($publicLinks->isNotEmpty())<a class="profile-nav-link" href="#links" data-profile-section="links" aria-label="Links" title="Links">@include('partials.public-profile-icon', ['icon'=>'links'])</a>@endif
            @if($publicProducts->isNotEmpty())<a class="profile-nav-link" href="#shop" data-profile-section="shop" aria-label="Shop" title="Shop">@include('partials.public-profile-icon', ['icon'=>'shop'])</a>@endif
            @if($bookingServices->isNotEmpty())<a class="profile-nav-link" href="#bookings" data-profile-section="bookings" aria-label="Bookings" title="Bookings">@include('partials.workspace-icon',['icon'=>'calendar'])</a>@endif
            <a class="profile-nav-link" href="#connect" data-profile-section="connect" aria-label="Stay connected" title="Stay connected">@include('partials.public-profile-icon', ['icon'=>'connect'])</a>
        </nav>
        <button class="profile-rail-share" type="button" data-profile-share aria-label="Share this profile" title="Share profile">@include('partials.public-profile-icon', ['icon'=>'share'])</button>
    </aside>
    <main class="profile-content" id="profile-content">
        <header class="profile-topbar"><a class="profile-wordmark" href="{{ route('home') }}">MyGee<small>by Contactless</small></a><div class="profile-topbar-tools"><span data-profile-theme></span><button class="profile-icon-button" type="button" data-profile-share aria-label="Share {{ $profile->display_name }}’s profile" title="Share profile">@include('partials.public-profile-icon', ['icon'=>'share'])</button></div></header>
        @if(session('status'))<div class="profile-notice" role="status">{{ session('status') }}</div>@endif
        <section class="profile-intro" id="about" aria-labelledby="profile-name">
            <span class="profile-eyebrow">A LITTLE WORLD. A LOT OF POSSIBILITY.</span>
            <div class="profile-avatar">@if($profile->avatar_path)<img src="{{ Storage::url($profile->avatar_path) }}" alt="{{ $profile->display_name }}">@else<span aria-hidden="true">{{ mb_strtoupper(mb_substr($profile->display_name,0,1)) }}</span>@endif</div>
            <h1 id="profile-name">{{ $profile->display_name }}</h1>
            @if($profile->bio)<p class="profile-bio">{{ $profile->bio }}</p>@endif
            @if($publicSocials->isNotEmpty())<div class="profile-socials" aria-label="Social accounts">@foreach($publicSocials as $platform=>$url)<a href="{{ $url }}" target="_blank" rel="noopener noreferrer" aria-label="{{ $platform === 'x' ? 'X / Twitter' : ucfirst($platform) }}" title="{{ $platform === 'x' ? 'X / Twitter' : ucfirst($platform) }}">@include('partials.public-profile-icon', ['icon'=>$platform])</a>@endforeach</div>@endif
            <div class="profile-discovery" data-profile-discovery hidden>
                <div class="profile-filters" role="group" aria-label="Explore profile content"><button type="button" data-profile-filter="all" aria-pressed="true">Everything</button><button type="button" data-profile-filter="link" aria-pressed="false">Links</button>@if($publicProducts->isNotEmpty())<button type="button" data-profile-filter="product" aria-pressed="false">Shop</button>@endif @if($bookingServices->isNotEmpty())<button type="button" data-profile-filter="booking" aria-pressed="false">Bookings</button>@endif</div>
                <form class="profile-search" role="search" data-profile-search><label class="profile-sr-only" for="profile-search">Search {{ $profile->display_name }}’s links and products</label><input id="profile-search" type="search" name="q" maxlength="160" placeholder="Find a link or something you love…" autocomplete="off"><button type="submit" aria-label="Search profile">@include('partials.public-profile-icon', ['icon'=>'search'])</button></form>
                <p class="profile-search-hint">A few good things, all in one place.</p>
                <div class="profile-results-status" data-profile-results role="status" aria-live="polite" hidden></div>
            </div>
        </section>
        <section class="profile-metrics" aria-label="This MyGee at a glance">
            <div><span>Public links @include('partials.public-profile-icon', ['icon'=>'links'])</span><strong>{{ number_format($profile->links->count()) }}</strong><small>Ways into my world</small></div>
            <div><span>In the shop @include('partials.public-profile-icon', ['icon'=>'shop'])</span><strong>{{ number_format($publicProducts->count()) }}</strong><small>{{ Str::plural('Good thing', $publicProducts->count()) }} to explore</small></div>
            <div><span>Profile visits @include('partials.public-profile-icon', ['icon'=>'views'])</span><strong>{{ number_format($profile->view_count) }}</strong><small>Hello, and welcome.</small></div>
        </section>
        <div class="profile-section-heading"><h2>My world, at a glance.</h2><span>Made to be explored.</span></div>
        <section class="profile-spotlight" aria-label="Featured and stay connected">
            <article class="profile-feature-card">
                @if($profile->featured_image_path)<img class="profile-feature-image" src="{{ Storage::url($profile->featured_image_path) }}" alt="Featured by {{ $profile->display_name }}">@else<div class="profile-feature-art" aria-hidden="true"><i></i><i></i><i></i><span>{{ mb_strtoupper(mb_substr($profile->display_name,0,1)) }}</span></div>@endif
                <div class="profile-feature-copy"><span class="profile-eyebrow">A SPACE FOR EVERYTHING I DO</span><h2>A little more<br>of my world.</h2><p>{{ $profile->display_name }}’s links, ideas and good things. Together in one place.</p></div>
            </article>
            <article class="profile-subscribe-card" id="connect" aria-labelledby="profile-connect-title">
                <span class="profile-card-icon">@include('partials.public-profile-icon', ['icon'=>'mail'])</span><span class="profile-eyebrow">LET’S KEEP THE CONNECTION</span><h2 id="profile-connect-title">Good things.<br>Straight to your inbox.</h2><p>Subscribe to updates from {{ $profile->display_name }}.</p>
                <form method="POST" action="{{ route('profile.subscribe', $profile) }}">@csrf<label for="profile-subscribe-email">Your email address</label><input id="profile-subscribe-email" name="email" type="email" required maxlength="255" autocomplete="email" placeholder="you@example.com" value="{{ old('email') }}" @error('email') aria-invalid="true" aria-describedby="profile-subscribe-error" @enderror>@error('email')<span class="profile-field-error" id="profile-subscribe-error" role="alert">{{ $message }}</span>@enderror<button class="profile-button profile-button-dark" type="submit">Stay connected @include('partials.public-profile-icon', ['icon'=>'mail'])</button></form>
            </article>
        </section>
        <section class="profile-links-section" id="links" aria-labelledby="profile-links-title" data-profile-results-section="link">
            <div class="profile-section-heading"><div><span class="profile-eyebrow">TAKE A LOOK AROUND</span><h2 id="profile-links-title">A few places to find me.</h2></div><span>{{ $publicLinks->count() }} {{ Str::plural('link', $publicLinks->count()) }}</span></div>
            <div class="profile-links-grid">
                @forelse($publicLinks as $index=>$link)
                    <a class="profile-link-card profile-link-card--{{ $index % 3 }}" href="{{ route('links.follow', $link) }}" data-profile-item data-profile-kind="link" data-profile-search-text="{{ $link->title.' '.($link->type ?: 'link').' '.(parse_url($link->url, PHP_URL_HOST) ?: $link->url) }}" @if(Str::startsWith($link->url,['http://','https://'])) target="_blank" rel="noopener noreferrer" @endif><div class="profile-card-top"><span class="profile-card-icon">@include('partials.public-profile-icon', ['icon'=>'links'])</span><span>{{ $link->type ?: 'Link' }}</span></div><h3>{{ $link->title }}</h3><p>{{ parse_url($link->url, PHP_URL_HOST) ?: $link->url }}</p><span class="profile-card-bottom">Open link @include('partials.public-profile-icon', ['icon'=>'links'])</span></a>
                @empty
                    <div class="profile-empty-links"><span class="profile-card-icon">@include('partials.public-profile-icon', ['icon'=>'spark'])</span><div><h3>Something good is taking shape.</h3><p>New links will appear here when they’re shared.</p></div></div>
                @endforelse
            </div>
        </section>
        @if($publicProducts->isNotEmpty())
            <section class="profile-shop-section" id="shop" aria-labelledby="profile-shop-title" data-profile-results-section="product">
                <div class="profile-section-heading"><div><span class="profile-eyebrow">MADE, FOUND, SHARED</span><h2 id="profile-shop-title">Something you might love.</h2></div><a href="{{ route('shop', $profile) }}">Visit the shop @include('partials.public-profile-icon', ['icon'=>'shop'])</a></div>
                <div class="profile-products-grid">@foreach($publicProducts as $product)<a class="profile-product-card" href="{{ route('shop.product', [$profile, $product]) }}" data-profile-item data-profile-kind="product" data-profile-search-text="{{ $product->name.' '.$product->description.' '.$product->type }}"><div class="profile-product-art">@if($product->image_path)<img src="{{ Storage::url($product->image_path) }}" alt="{{ $product->name }}" loading="lazy">@else<span aria-hidden="true">{{ mb_strtoupper(mb_substr($product->name,0,1)) }}</span><i aria-hidden="true"></i>@endif<span class="profile-product-type">{{ $product->type }}</span></div><div class="profile-product-copy"><h3>{{ $product->name }}</h3>@if($product->description)<p>{{ Str::limit($product->description,100) }}</p>@endif<div><strong>{{ $product->currency === 'NGN' ? '₦' : $product->currency.' ' }}{{ number_format($product->price) }}</strong><span class="profile-card-icon">@include('partials.public-profile-icon', ['icon'=>'shop'])</span></div></div></a>@endforeach</div>
            </section>
        @endif
        @include('partials.profile-bookings')
        <div class="profile-search-empty" data-profile-empty hidden><span class="profile-card-icon">@include('partials.public-profile-icon', ['icon'=>'search'])</span><h2>No matches just yet.</h2><p>Try another word, or explore everything on this page.</p><button class="profile-button" type="button" data-profile-reset>Show everything</button></div>
        @if($profile->phone)<section class="profile-phone-card" aria-labelledby="profile-phone-title"><span class="profile-card-icon">@include('partials.public-profile-icon', ['icon'=>'phone'])</span><div><h2 id="profile-phone-title">A hello can go a long way.</h2><p>{{ $profile->phone }}</p></div><a class="profile-button" href="tel:{{ $profile->phone }}">Call {{ $profile->display_name }} @include('partials.public-profile-icon', ['icon'=>'phone'])</a></section>@endif
        <div class="profile-bottom-invitation"><span>Your world deserves a little space, too.</span><a href="{{ route('register') }}">Create your MyGee @include('partials.public-profile-icon', ['icon'=>'spark'])</a></div>
        @include('partials.site-footer', ['fullFooter'=>false])
    </main>
</div>
<div class="profile-toast" role="status" aria-live="polite" data-profile-toast></div>
<script src="/js/theme.js?v=auth-2"></script><script src="/js/public-profile.js?v=profile-2"></script>
</body>
</html>
