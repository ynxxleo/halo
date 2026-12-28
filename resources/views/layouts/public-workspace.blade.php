@php($publicCampaign = trim($__env->yieldContent('public-campaign')) === 'yes')
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="description" content="@yield('description', 'Your links, social accounts, shop and bookings. Together on one MyGee page.')">
    <meta name="theme-color" content="#123b2e">
    <title>@yield('title', 'MyGee by Contactless')</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/css/styles.css">
    <link rel="stylesheet" href="/css/app.css">
    @include('partials.brand-head')
    <link rel="stylesheet" href="/css/contactless-hero.css?v=landing-2">
    <link rel="stylesheet" href="/css/floating-nav.css?v=overlay-2">
    <link rel="stylesheet" href="/css/marketing-workspace.css?v=workspace-public-green-2">
    @if($publicCampaign)<link rel="preload" as="image" href="/assets/contactless/mygee-contactless-hero-v1.webp" imagesrcset="/assets/contactless/mygee-contactless-hero-v1-960.webp 960w, /assets/contactless/mygee-contactless-hero-v1.webp 1536w" imagesizes="100vw">@endif
    @stack('styles')
</head>
<body class="mygee-public-workspace has-floating-nav @yield('public-class')" @unless($publicCampaign) id="page-top" @endunless>
<a class="contactless-skip-link" href="#public-content">Skip to content</a>
@yield('hero')
<main class="shell public-workspace-shell {{ $publicCampaign ? '' : 'page-shell' }}" id="public-content">
    @unless($publicCampaign)@include('partials.marketing-nav')@endunless
    @yield('content')
</main>
@unless($publicCampaign)@include('partials.floating-nav')@endunless
@include('partials.site-footer', ['fullFooter' => true])
<script src="/js/script.js"></script>
<script src="/js/public-workspace.js?v=workspace-public-1"></script>
<script src="/js/theme.js?v=mygee-1"></script>
@stack('scripts')
</body>
</html>
