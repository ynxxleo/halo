<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') — MyGee</title>
    <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/css/app.css">
@include('partials.brand-head')</head>
<body>
<div class="page-preloader" aria-hidden="true"><div class="preloader-inner"><span class="preloader-brand">@include('partials.brand-mark') MyGee</span><span class="preloader-line"></span></div></div>
<main class="app-layout">
<aside class="sidebar">
    <a class="app-brand" href="{{ route('home') }}">@include('partials.brand-mark') MyGee</a>
    <nav class="side-nav">
        @if(auth()->user()->hasPlanFeature('halo_ai'))<a class="{{ request()->routeIs('halo-ai') ? 'active' : '' }}" href="{{ route('halo-ai') }}"><span>✦</span> MyGee AI</a>@endif
        @if(config('sales_assistant.enabled'))<a class="{{ request()->routeIs('sales.*') ? 'active' : '' }}" href="{{ route('sales.index') }}"><span>◎</span> WhatsApp AI</a>@endif
        @foreach([
            'dashboard'=>['⌂','Overview',null],'links'=>['↗','Links','link_pages'],'analytics'=>['⌁','Analytics','analytics'],
            'appearance'=>['◉','Appearance',null],'audience'=>['♙','Audience',null],'commerce'=>['▣','Commerce','commerce'],'withdrawals'=>['₦','Withdrawals','withdrawals'],
            'card.manage'=>[')))','Contactless','contactless'],'settings'=>['⚙','Settings',null]
        ] as $routeName=>$item)
            @continue($item[2] && !auth()->user()->hasPlanFeature($item[2]))
            <a class="{{ request()->routeIs($routeName) ? 'active' : '' }}" href="{{ route($routeName) }}"><span>{{ $item[0] }}</span>{{ $item[1] }}</a>
        @endforeach
    </nav>
    <div class="sidebar-bottom">
        <div class="user-chip"><span class="user-avatar">{{ strtoupper(substr(auth()->user()->name,0,1)).strtoupper(substr(strrchr(auth()->user()->name,' ') ?: auth()->user()->name,1,1)) }}</span><div><b>{{ auth()->user()->name }}</b><small>{{ auth()->user()->planRecord?->name ?: ucfirst(auth()->user()->plan) }} plan</small></div></div>
        <form method="POST" action="{{ route('logout') }}">@csrf<button class="ghost-btn wide" type="submit">Log out</button></form>
    </div>
</aside>
<section class="app-main">
    <header class="topbar"><button class="mobile-menu" data-mobile-menu>☰</button><h1>@yield('heading')</h1><div class="top-actions">@yield('actions')<form class="topbar-logout" method="POST" action="{{ route('logout') }}">@csrf<button class="ghost-btn" type="submit">Log out</button></form></div></header>
    <div class="page-content">
        @if(session('status'))<div class="card flash-message">{{ session('status') }}</div>@endif
        @if($errors->any())<div class="card error-message"><b>Please correct the following:</b><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        @yield('content')
    </div>
</section>
</main>
<div class="toast-app"></div><script src="/js/app.js?v=mygee-1"></script><script src="/js/theme.js?v=mygee-1"></script>
</body></html>
