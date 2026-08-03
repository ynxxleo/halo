<header class="nav">
  <a class="brand" href="{{ route('home') }}" aria-label="Halo home"><span class="brand-mark">h</span> halo</a>
  <button class="menu-toggle" aria-label="Open menu" aria-expanded="false">Menu</button>
  <nav class="nav-links" aria-label="Main navigation">
    <a href="{{ route('product') }}">Product</a>
    <a href="{{ route('templates') }}">Templates</a>
    <a href="{{ route('pricing') }}">Pricing</a>
    <a href="{{ route('contactless') }}">Contactless</a>
    <a href="{{ route('contact') }}">Contact us</a>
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
