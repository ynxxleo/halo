@php
    $workspaceUser = auth()->user();
    $canUseAI = $canUseAI ?? $workspaceUser->hasPlanFeature('halo_ai');
    $workspaceOverview = request()->routeIs('dashboard');
    $workspaceChat = $canUseAI && ($workspaceOverview || request()->routeIs('halo-ai'));
    $workspaceSection = !$workspaceOverview;
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @if($workspaceChat)<meta name="halo-ai-endpoint" content="{{ route('halo-ai.message') }}">@endif
    <title>@yield('title', 'Your workspace') — MyGee by Contactless</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/css/app.css">
    @include('partials.brand-head')
    <link rel="stylesheet" href="/css/dashboard.css?v=workspace-2">
    @stack('styles')
    @if($workspaceSection)<link rel="stylesheet" href="/css/workspace-pages.css?v=sections-1">@endif
</head>
<body class="dashboard-workspace{{ $workspaceSection ? ' workspace-section-page' : '' }}">
<a class="workspace-skip" href="#workspace-content">Skip to workspace</a>
<div class="workspace-frame">
    <aside class="workspace-rail" id="workspace-navigation" aria-label="Workspace navigation">
        <a class="workspace-logo" href="{{ route('home') }}" aria-label="MyGee by Contactless home">@include('partials.brand-mark')</a>
        <button class="workspace-rail-close" type="button" aria-label="Close navigation" data-workspace-close>@include('partials.workspace-icon', ['icon' => 'close'])</button>
        <nav class="workspace-nav" aria-label="Your MyGee tools">
            @foreach([
                ['dashboard','Overview','home',null], ['links','Links','links','link_pages'],
                ['analytics','Analytics','analytics','analytics'], ['appearance','Appearance','appearance',null],
                ['audience','Audience','audience',null], ['commerce','Commerce','commerce','commerce'],
                ['bookings.index','Bookings','calendar','bookings'],
                ['withdrawals','Withdrawals','withdrawals','withdrawals'], ['card.manage','Contactless','card','contactless'],
                ['settings','Settings','settings',null],
            ] as [$destination, $label, $glyph, $feature])
                @continue($feature && !$workspaceUser->hasPlanFeature($feature))
                <a class="workspace-nav-link" href="{{ route($destination) }}" aria-label="{{ $label }}" title="{{ $label }}" @if(request()->routeIs($destination) || ($destination === 'commerce' && request()->routeIs('collections')) || ($destination === 'bookings.index' && request()->routeIs('bookings.*', 'booking-services.*')) || ($destination === 'appearance' && request()->routeIs('onboarding', 'review', 'published'))) aria-current="page" @endif>@include('partials.workspace-icon', ['icon' => $glyph])<span class="workspace-nav-label">{{ $label }}</span></a>
            @endforeach
            @if($canUseAI)<a class="workspace-nav-link workspace-nav-ai" href="{{ $workspaceOverview ? '#dashboard-ai' : route('halo-ai') }}" @if(request()->routeIs('halo-ai')) aria-current="page" @endif aria-label="Ask MyGee AI" title="Ask MyGee AI">@include('partials.workspace-icon', ['icon' => 'ai'])<span class="workspace-nav-label">MyGee AI</span></a>@endif
            @if(config('sales_assistant.enabled') && $workspaceUser->hasPlanFeature('whatsapp_ai'))<a class="workspace-nav-link" href="{{ route('sales.index') }}" @if(request()->routeIs('sales.*')) aria-current="page" @endif aria-label="WhatsApp AI" title="WhatsApp AI">@include('partials.workspace-icon', ['icon' => 'commerce'])<span class="workspace-nav-label">WhatsApp AI</span></a>@endif
        </nav>
        <a class="workspace-rail-user" href="{{ route('settings') }}" aria-label="Account settings" title="Account settings">{{ mb_strtoupper(mb_substr($workspaceUser->name, 0, 1)) }}</a>
    </aside>
    <button class="workspace-nav-backdrop" type="button" aria-label="Close navigation" data-workspace-close hidden></button>
    <main class="workspace-main app-main" id="workspace-content">
        <header class="workspace-topbar">
            <div class="workspace-location"><button class="workspace-menu" type="button" aria-label="Open navigation" aria-expanded="false" aria-controls="workspace-navigation" data-workspace-menu>@include('partials.workspace-icon', ['icon' => 'menu'])</button><span>MyGee<span class="workspace-breadcrumb" aria-hidden="true">/</span><b>@yield('title', 'Workspace')</b></span></div>
            <div class="workspace-tools">
                <a class="workspace-tool" href="{{ route('contact') }}" aria-label="Help and support" title="Help and support">@include('partials.workspace-icon', ['icon' => 'help'])</a>
                <span data-workspace-theme></span>
                <details class="workspace-account">
                    <summary aria-label="Your account"><span class="workspace-avatar">{{ mb_strtoupper(mb_substr($workspaceUser->name, 0, 1)) }}</span><span class="workspace-account-name">{{ strtok($workspaceUser->name, ' ') }}</span>@include('partials.workspace-icon', ['icon' => 'chevron'])</summary>
                    <div class="workspace-account-menu"><b>{{ $workspaceUser->name }}</b><small>{{ $workspaceUser->planRecord?->name ?: ucfirst($workspaceUser->plan) }} plan</small><a href="{{ route('settings') }}">Account settings</a><form method="POST" action="{{ route('logout') }}">@csrf<button type="submit">Log out @include('partials.workspace-icon', ['icon' => 'logout'])</button></form></div>
                </details>
            </div>
        </header>
        @if(session('status'))<div class="workspace-flash" role="status">{{ session('status') }}</div>@endif
        @if($errors->any())<div class="workspace-flash workspace-error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        @if($workspaceSection)
            <header class="workspace-page-header"><div><span class="workspace-eyebrow">YOUR MYGEE, CONNECTED.</span><h1>@yield('heading', 'Your workspace')</h1></div><div class="workspace-page-actions">@yield('actions')</div></header>
            <div class="workspace-page-content">@yield('content')</div>
        @else
            @yield('content')
        @endif
    </main>
</div>
<div class="workspace-toast" role="status" aria-live="polite" data-workspace-toast></div>
@if($workspaceChat)<script src="/js/halo-ai.js?v=mygee-language-20261231"></script>@endif
<script src="/js/theme.js?v=auth-2"></script>
<script src="/js/dashboard.js?v=workspace-2"></script>
@if($workspaceSection)<script src="/js/workspace-pages.js?v=sections-1"></script>@endif
@stack('scripts')
</body>
</html>
