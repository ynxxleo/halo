<header class="nav">
  <a class="brand" href="{{ route('home') }}" aria-label="MyGee by Contactless home">@include('partials.brand-mark')<span>MyGee<small>by Contactless</small></span></a>
  <button class="menu-toggle" aria-label="Open menu" aria-expanded="false">Menu</button>
  <nav class="nav-links" aria-label="Main navigation">
    <a href="{{ route('product') }}" @if(request()->routeIs('product')) aria-current="page" @endif>Product</a>
    <a href="{{ route('templates') }}" @if(request()->routeIs('templates')) aria-current="page" @endif>Templates</a>
    <a href="{{ route('pricing') }}" @if(request()->routeIs('pricing')) aria-current="page" @endif>Pricing</a>
    <a href="{{ route('contactless') }}" @if(request()->routeIs('contactless')) aria-current="page" @endif>Contactless</a>
    <a href="{{ route('contact') }}" @if(request()->routeIs('contact')) aria-current="page" @endif>Contact us</a>
    <div class="mobile-nav-auth">@auth<a href="{{ route('dashboard') }}">Hi, {{ strtok(auth()->user()->name,' ') }}</a><a class="pill pill-blue" href="{{ route('dashboard') }}">Dashboard ↗</a>@else<a href="{{ route('login') }}">Log in</a><a class="pill pill-blue" href="{{ route('register') }}">Start free ↗</a>@endauth</div>
  </nav>
  <div class="nav-actions">
    @auth
      <a class="signed-in-name" href="{{ route('dashboard') }}">Hi, {{ strtok(auth()->user()->name,' ') }}</a>
      <a class="pill pill-blue" href="{{ route('dashboard') }}">Dashboard <span>↗</span></a>
    @else
      <a href="{{ route('login') }}">Log in</a>
      <a class="pill pill-blue" href="{{ route('register') }}">Start free <span>↗</span></a>
    @endauth
  </div>
</header>
