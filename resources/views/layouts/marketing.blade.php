<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="@yield('description', 'Meet MyGee, your WhatsApp AI sales assistant. Help customers explore your products, confirm orders and reach checkout, with you in control.')">
    <meta name="theme-color" content="#18382e">
    <meta property="og:title" content="@yield('title', 'MyGee — Your next sale starts with a chat')">
    <meta property="og:description" content="Product questions, confirmed orders and a human touch. Put your business to work on WhatsApp with MyGee.">
    <meta property="og:image" content="{{ asset('assets/brand/nextgen/mygee-merchant-hero-v1.webp') }}">
    <title>@yield('title', 'MyGee — Your next sale starts with a chat')</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @include('partials.brand-head')
    <link rel="stylesheet" href="/css/mygee-marketing.css?v=nextgen-1">
    <script src="/js/mygee-marketing.js?v=nextgen-1" defer></script>
</head>
<body class="mygee-marketing">
<a class="mg-skip" href="#main-content">Skip to content</a>
<header class="mg-nav" data-marketing-nav>
    <div class="mg-nav-inner mg-container">
        <a class="mg-brand" href="{{ route('home') }}" aria-label="MyGee home">@include('partials.brand-mark', ['variant' => 'light'])<span>MyGee</span></a>
        <button class="mg-menu-toggle" type="button" aria-expanded="false" aria-controls="mygee-navigation" data-marketing-menu>Menu</button>
        <nav class="mg-nav-links" id="mygee-navigation" aria-label="Main navigation">
            <a href="{{ route('product') }}" @if(request()->routeIs('product')) aria-current="page" @endif>The assistant</a>
            <a href="{{ route('home') }}#how-it-works">How it works</a>
            <a href="{{ route('pricing') }}" @if(request()->routeIs('pricing')) aria-current="page" @endif>Pricing</a>
            <a href="{{ route('contact') }}" @if(request()->routeIs('contact')) aria-current="page" @endif>Let’s talk</a>
            @auth
                <a class="mg-member" href="{{ route('dashboard') }}">Hi, {{ strtok(auth()->user()->name, ' ') }}</a>
                <a class="mg-button mg-button-lime mg-nav-cta" href="{{ route('dashboard') }}">Open dashboard</a>
            @else
                <a class="mg-member" href="{{ route('login') }}">Log in</a>
                <a class="mg-button mg-button-lime mg-nav-cta" href="{{ route('register') }}">Get started</a>
            @endauth
        </nav>
    </div>
</header>
<main id="main-content">@yield('content')</main>
<footer class="mg-footer">
    <div class="mg-container mg-footer-grid">
        <div><a class="mg-brand" href="{{ route('home') }}">@include('partials.brand-mark', ['variant' => 'light'])<span>MyGee</span></a><p>Good conversations.<br>Great business.</p><small>AI assistance. Your human touch.</small></div>
        <nav aria-label="Product links"><b>Make it happen</b><a href="{{ route('product') }}">WhatsApp AI</a><a href="{{ route('pricing') }}">Plans & pricing</a><a href="{{ route('contact', ['topic' => 'whatsapp']) }}">Get setup help</a></nav>
        <nav aria-label="More MyGee products"><b>More from MyGee</b><a href="{{ route('templates') }}">Your business page</a><a href="{{ route('contactless') }}">Contactless cards</a><a href="{{ route('login') }}">Your account</a></nav>
        <nav aria-label="Company links"><b>Stay connected</b><a href="{{ route('contact') }}">Contact us</a><a href="{{ route('terms') }}">Terms of service</a><a href="{{ route('legal') }}">Legal & privacy</a></nav>
    </div>
    <div class="mg-container mg-footer-bottom"><small>© {{ date('Y') }} MyGee by Contactless.</small><small>WhatsApp connection and activation required. Available features depend on your plan.</small></div>
</footer>
</body>
</html>
