@php
    $isLanding = $landing ?? false;
    $orderUrl = $isLanding ? route(auth()->check() ? 'dashboard' : 'register') : '#order';
    $howUrl = $isLanding ? '#how-it-works' : '#how';
@endphp
<header id="page-top" class="contactless-hero contactless-campaign" aria-labelledby="campaign-title">
    <div class="campaign-visual">
        <img class="campaign-image"
             src="/assets/contactless/mygee-contactless-hero-v1.webp"
             srcset="/assets/contactless/mygee-contactless-hero-v1-960.webp 960w, /assets/contactless/mygee-contactless-hero-v1.webp 1536w"
             sizes="100vw" width="1536" height="1024"
             alt="A woman holding a matte-black MyGee Contactless business card toward you."
             fetchpriority="high" decoding="async">
    </div>

    <nav class="campaign-nav" aria-label="{{ $isLanding ? 'Main navigation' : 'Contactless navigation' }}">
        <a class="app-brand campaign-brand" href="{{ route('home') }}" aria-label="MyGee by Contactless home">
            @include('partials.brand-mark', ['variant' => 'light'])
            <span>MyGee<small>by Contactless</small></span>
        </a>
        <div class="campaign-nav-links">
            @if($isLanding)
                <a href="{{ route('product') }}">Product</a>
                <a href="{{ route('templates') }}">Templates</a>
                <a href="{{ route('pricing') }}">Pricing</a>
                <a href="{{ route('contactless') }}">Contactless</a>
            @else
                <a href="#how">How it works</a>
                <a href="#design">The collection</a>
            @endif
            <a href="{{ route('contact') }}">Contact us</a>
        </div>
        <div class="campaign-nav-actions">
            @auth
                <a class="campaign-login" href="{{ route('dashboard') }}">Dashboard</a>
                <a class="campaign-nav-button" href="{{ route('card.manage') }}">My card</a>
            @else
                <a class="campaign-login" href="{{ route('login') }}">Log in</a>
                <a class="campaign-nav-button" href="{{ $isLanding ? route('register') : $orderUrl }}">{{ $isLanding ? 'Start free' : 'Get your card' }}</a>
            @endauth
        </div>
    </nav>

    <div class="campaign-main">
        <div class="campaign-copy">
            <p class="campaign-eyebrow">{{ $isLanding ? 'YOUR WORLD. ALL TOGETHER.' : 'A SMALL CARD. A WORLD OF POSSIBILITIES.' }}</p>
            @if($isLanding)<h1 id="campaign-title">Your world.<br>Your way.<span>One MyGee.</span></h1><p class="campaign-description">Your socials, your shop, your next hello.<br class="campaign-desktop-break"> Bring it all together on one page that feels like you.</p>@else<h1 id="campaign-title">Great<br>connections.<span>One simple tap.</span></h1><p class="campaign-description"><span class="campaign-description-intro">You bring the hello. We make it last.<br></span>Share your details, links and MyGee profile<br class="campaign-desktop-break"> with one beautifully simple card.</p>@endif
            <div class="campaign-actions">
                <a class="campaign-cta" href="{{ $orderUrl }}">
                    <span class="campaign-cta-label">{{ $isLanding ? (auth()->check() ? 'Open your dashboard' : 'Create your MyGee') : 'Get your MyGee card' }}</span>
                    <span class="campaign-cta-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none"><path d="M5 12h14m-6-6 6 6-6 6" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </span>
                </a>
                <a class="campaign-how" href="{{ $howUrl }}">See how it works</a>
            </div>
            <p class="campaign-price">
                @if($isLanding)
                    Start free <span aria-hidden="true">·</span> Grow at your own pace.
                @else
                    ₦62,500 <span aria-hidden="true">·</span> Your MyGee page included
                @endif
            </p>
        </div>
    </div>

    <div class="campaign-benefits">
        <p><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 5a11 11 0 0 1 0 14M8 8a6 6 0 0 1 0 8M4 10a3 3 0 0 1 0 4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>No app needed to receive</p>
        <span class="campaign-benefits-divider" aria-hidden="true"></span>
        <p><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M19 8a8 8 0 1 0 1 7M19 3v5h-5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>Update without reprinting</p>
        <span class="campaign-signoff">YOUR WORLD. ONE CARD.</span>
    </div>
</header>
@include('partials.floating-nav')
