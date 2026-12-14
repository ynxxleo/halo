<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="description" content="Great connections. One simple tap. Share your contact details, links and MyGee profile with a premium Contactless NFC business card.">
    <title>Contactless — The MyGee NFC card</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/css/app.css">
    @include('partials.brand-head')
    <link rel="stylesheet" href="/css/contactless-hero.css?v=contactless-1">
    <link rel="preload" as="image" href="/assets/contactless/mygee-contactless-hero-v1.webp" imagesrcset="/assets/contactless/mygee-contactless-hero-v1-960.webp 960w, /assets/contactless/mygee-contactless-hero-v1.webp 1536w" imagesizes="100vw">
</head>
<body class="contactless-body">
<a class="contactless-skip-link" href="#contactless-content">Skip to content</a>
<div class="page-preloader" aria-hidden="true">
    <div class="preloader-inner">
        <span class="preloader-brand">@include('partials.brand-mark') MyGee</span>
        <span class="preloader-line"></span>
    </div>
</div>

<header class="contactless-hero contactless-campaign" aria-labelledby="contactless-title">
    <div class="campaign-visual">
        <img class="campaign-image"
             src="/assets/contactless/mygee-contactless-hero-v1.webp"
             srcset="/assets/contactless/mygee-contactless-hero-v1-960.webp 960w, /assets/contactless/mygee-contactless-hero-v1.webp 1536w"
             sizes="100vw" width="1536" height="1024"
             alt="A woman holding a matte-black MyGee Contactless NFC business card toward you."
             fetchpriority="high" decoding="async">
    </div>

    <nav class="campaign-nav" aria-label="Contactless navigation">
        <a class="app-brand campaign-brand" href="{{ route('home') }}" aria-label="MyGee home">
            @include('partials.brand-mark', ['variant' => 'light'])
            <span>MyGee <small>Contactless</small></span>
        </a>
        <div class="campaign-nav-links">
            <a href="#how">How it works</a>
            <a href="#design">The collection</a>
            <a href="{{ route('contact') }}">Contact us</a>
        </div>
        <div class="campaign-nav-actions">
            @auth
                <a class="campaign-login" href="{{ route('dashboard') }}">Dashboard</a>
                <a class="campaign-nav-button" href="{{ route('card.manage') }}">My card</a>
            @else
                <a class="campaign-login" href="{{ route('login') }}">Log in</a>
                <a class="campaign-nav-button" href="#order">Get your card</a>
            @endauth
        </div>
    </nav>

    <div class="campaign-main">
        <div class="campaign-copy">
            <p class="campaign-eyebrow">A SMALL CARD. A WORLD OF POSSIBILITIES.</p>
            <h1 id="contactless-title">Great<br>connections.<span>One simple tap.</span></h1>
            <p class="campaign-description"><span class="campaign-description-intro">You bring the hello. We make it last.<br></span>Share your details, links and MyGee profile<br class="campaign-desktop-break"> with one beautifully simple NFC card.</p>
            <div class="campaign-actions">
                <a class="campaign-cta" href="#order">
                    <span class="campaign-cta-label">Get your MyGee card</span>
                    <span class="campaign-cta-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none"><path d="M5 12h14m-6-6 6 6-6 6" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </span>
                </a>
                <a class="campaign-how" href="#how">See how it works</a>
            </div>
            <p class="campaign-price">₦62,500 <span aria-hidden="true">·</span> Your MyGee page included</p>
        </div>
    </div>

    <div class="campaign-benefits">
        <p><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 5a11 11 0 0 1 0 14M8 8a6 6 0 0 1 0 8M4 10a3 3 0 0 1 0 4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>No app needed to receive</p>
        <span class="campaign-benefits-divider" aria-hidden="true"></span>
        <p><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M19 8a8 8 0 1 0 1 7M19 3v5h-5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>Update without reprinting</p>
        <span class="campaign-signoff">YOUR WORLD. ONE CARD.</span>
    </div>
</header>
<main id="contactless-content"><section class="contactless-section" id="how"><div class="contactless-section-head"><span class="card-label">ONE CARD. ALWAYS CURRENT.</span><h2>The last card you’ll ever need.</h2><p>Contactless joins the physical confidence of a premium card with a profile that can change as often as you do.</p></div><div class="steps-grid"><article class="step-card"><span>1</span><h3>Order your card</h3><p>Choose a finish and personalize the name printed on your card.</p></article><article class="step-card"><span>2</span><h3>Build with MyGee AI</h3><p>Create your account, chat with MyGee, and let it shape your complete profile.</p></article><article class="step-card"><span>3</span><h3>Tap, share, update</h3><p>Your card opens your MyGee instantly. Change links and details anytime from the dashboard.</p></article></div></section>
<section class="contactless-section" id="design"><div class="contactless-section-head"><span class="card-label">PICK YOUR FINISH</span><h2>Designed to be handed over.</h2><p>Durable, matte, and made to feel as good as the introduction.</p></div><div class="card-options"><button class="card-option active" data-card-option="mint"><div class="card-swatch mint"><b>contactless</b><span>)))</span></div><h3>MyGee mint</h3><p>Fresh, luminous, unmistakable.</p></button><button class="card-option" data-card-option="black"><div class="card-swatch black"><b>contactless</b><span>)))</span></div><h3>Studio black</h3><p>Quiet confidence, soft-touch finish.</p></button><button class="card-option" data-card-option="pearl"><div class="card-swatch pearl"><b>contactless</b><span>)))</span></div><h3>Soft pearl</h3><p>Warm, minimal, subtly reflective.</p></button></div></section>
<section class="contactless-section" id="order"><div class="order-layout"><div class="order-preview"><span class="card-label">YOUR CONTACTLESS CARD</span><div class="nfc-card"><span class="app-brand">@include('partials.brand-mark', ['variant' => 'dark']) contactless</span><strong>{{ auth()->user()?->name ?? 'Your name' }}</strong><small>Tap to connect</small><span class="tap-rings">)))</span></div><ul><li>Premium NFC card</li><li>Free worldwide shipping</li><li>MyGee page included</li><li>Unlimited profile updates</li></ul></div><form class="card" method="POST" action="{{ route('contactless.order') }}">@csrf<span class="card-label">ORDER DETAILS</span><h2>Get your Contactless.</h2><p>After checkout, you’ll {{ auth()->check()?'manage the card in your existing dashboard':'create your MyGee account and profile' }}.</p><div class="form-field"><label for="card-name">Name on card</label><input id="card-name" name="printed_name" value="{{ old('printed_name',auth()->user()?->name) }}" placeholder="Maya Okafor" required maxlength="28"></div><div class="form-field"><label for="finish">Card finish</label><select id="finish" name="finish" required><option value="mint">MyGee mint</option><option value="black">Studio black</option><option value="pearl">Soft pearl</option></select></div><div class="form-field"><label for="order-email">Order email</label><input id="order-email" type="email" name="email" value="{{ old('email',auth()->user()?->email) }}" placeholder="you@example.com" required></div><div class="form-field"><label for="country">Shipping country</label><select id="country" name="country" required><option value="">Choose country</option><option>Nigeria</option><option>United Kingdom</option><option>United States</option><option>Canada</option><option>Ghana</option><option>South Africa</option></select></div><div class="form-field"><label for="address">Shipping address</label><textarea id="address" name="address" rows="3" placeholder="Street, city, region and postal code" required></textarea></div><div class="summary-row"><span>Contactless card</span><b>₦62,500</b></div><div class="summary-row"><span>Shipping</span><b>Free</b></div><div class="summary-row total"><b>Total</b><b>₦62,500</b></div><button class="primary-btn purple wide" type="submit">Order {{ auth()->check()?'my card':'& create my MyGee' }} ↗</button><p class="legal">Payment processing remains in manual test mode.</p></form></div></section><section class="contactless-section"><div class="contactless-section-head"><span class="card-label">BUILT FOR REAL INTRODUCTIONS</span><h2>Useful long after the first tap.</h2><p>Track lifetime taps, pause a card instantly, switch between your MyGee, a campaign URL, or contact card, and keep every printed card useful as your work changes.</p></div><div class="steps-grid"><article class="step-card"><span>✓</span><h3>Private by design</h3><p>The NFC chip contains only the destination required to open your chosen experience.</p></article><article class="step-card"><span>↻</span><h3>Change without reprinting</h3><p>Update your destination, phone, socials, products, and links from the dashboard.</p></article><article class="step-card"><span>⌁</span><h3>Measure every tap</h3><p>See lifetime activity and the most recent tap directly beside your card settings.</p></article></div></section></main><div class="toast-app"></div><script src="/js/app.js?v=mygee-1"></script><script src="/js/theme.js?v=mygee-1"></script></body></html>
