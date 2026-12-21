@php
    $setupUser = auth()->user();
    $setupStep = trim($__env->yieldContent('onboarding-step', 'profile'));
    $setupStage = ['plan'=>1, 'profile'=>2, 'business'=>3, 'store'=>3, 'booking'=>3, 'ready'=>4][$setupStep] ?? 2;
    $setupStages = [['Your plan','plan'],['Your page','profile'],['Your next move','business'],['Ready to share','ready']];
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Make it yours') — MyGee by Contactless</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/css/app.css">
    @include('partials.brand-head')
    <link rel="stylesheet" href="/css/onboarding-workspace.css?v=guided-socials-2">
    @stack('styles')
</head>
<body class="mygee-onboarding onboarding-step-{{ $setupStep }}">
<a class="onboarding-skip" href="#onboarding-form">Skip to setup</a>
<div class="onboarding-shell">
    <header class="onboarding-topbar">
        <a class="onboarding-brand" href="{{ route('home') }}" aria-label="MyGee by Contactless home">@include('partials.brand-mark')<span>MyGee<small>by Contactless</small></span></a>
        <div class="onboarding-top-tools"><a href="{{ route('contact') }}">Need a hand? @include('partials.onboarding-icon',['icon'=>'help'])</a><a class="onboarding-billing-link" href="{{ route('billing') }}">Billing</a><span data-onboarding-theme></span><form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="onboarding-signout">Log out</button></form></div>
    </header>
    <nav class="onboarding-progress" aria-label="Setup progress">
        <ol>@foreach($setupStages as $i=>[$stageLabel,$stageKey])<li class="{{ $i+1 < $setupStage ? 'is-complete' : ($i+1 === $setupStage ? 'is-current' : '') }}" @if($i+1 === $setupStage) aria-current="step" @endif><span class="onboarding-step-number">@if($i+1 < $setupStage)@include('partials.onboarding-icon',['icon'=>'check'])@else{{ $i+1 }}@endif</span><span>{{ $stageLabel }}</span></li>@endforeach</ol>
        <span class="onboarding-step-count">Step {{ $setupStage }} of 4</span>
    </nav>
    <main class="onboarding-panel app-main" id="onboarding-form">
        <section class="onboarding-form-side" aria-labelledby="onboarding-title">
            @if(session('status'))<div class="onboarding-notice" role="status">{{ session('status') }}</div>@endif
            @if($errors->any())<div class="onboarding-notice onboarding-errors" role="alert" tabindex="-1" data-onboarding-errors><b>A few details need your attention.</b><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
            @yield('onboarding-content')
        </section>
        <aside class="onboarding-preview-side" aria-label="Setup preview">
            <div class="onboarding-preview-sticky">@yield('onboarding-preview')</div>
        </aside>
    </main>
    <div class="onboarding-bottom-note"><span>@include('partials.onboarding-icon',['icon'=>'shield']) {{ $setupUser->profile?->is_published ? 'Your page is live. Saved changes appear on your page.' : 'Your page stays a draft until you publish.' }}</span><span>Make it yours. Change it anytime.</span></div>
</div>
<script src="/js/theme.js?v=auth-2"></script>
<script src="/js/onboarding-workspace.js?v=guided-socials-2"></script>
@stack('scripts')
</body>
</html>
