<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="description" content="{{ $profile->bio ?: $profile->display_name.' on MyGee' }}">
  <title>{{ $profile->display_name }} — MyGee</title>
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/css/styles.css">
@include('partials.brand-head')</head>
<body class="creator-body theme-{{ $profile->theme }}">
<div class="page-preloader" aria-hidden="true"><div class="preloader-inner"><span class="preloader-brand">@include('partials.brand-mark') MyGee</span><span class="preloader-line"></span></div></div>
<main class="creator-page">
  <nav class="creator-nav"><a class="brand" href="{{ route('home') }}">@include('partials.brand-mark') MyGee</a><button class="icon-button" data-share aria-label="Copy profile link">↗</button></nav>
  <header class="creator-profile">
    <div class="creator-avatar" aria-label="{{ $profile->display_name }} profile image">@if($profile->avatar_path)<img src="{{ Storage::url($profile->avatar_path) }}" alt="{{ $profile->display_name }}">@else{{ strtoupper(substr($profile->display_name,0,2)) }}@endif</div>
    <div class="creator-name"><h1>{{ $profile->display_name }}</h1><span class="verified" title="Published">✓</span></div>
    <p>{{ $profile->bio }}</p>
    <div class="creator-socials" aria-label="Social links">
      @foreach(['instagram'=>'ig','x'=>'x','tiktok'=>'tk','linkedin'=>'in','youtube'=>'▶','facebook'=>'f'] as $platform=>$label)
        @if($url=$profile->socials[$platform] ?? null)<a href="{{ $url }}" target="_blank" rel="noopener noreferrer" aria-label="{{ ucfirst($platform) }}">{{ $label }}</a>@else<span class="social-disabled" title="Add {{ ucfirst($platform) }} in MyGee">{{ $label }}</span>@endif
      @endforeach
    </div>
    <div class="profile-actions">
      <a class="creator-pill white" href="#links">Explore links</a>
      @if($profile->phone)<a class="creator-pill purple" href="tel:{{ $profile->phone }}">Call {{ $profile->display_name }} ↗</a>@endif
    </div>
  </header>

  <section class="creator-bento" id="links">
    <article class="creator-featured-card"><img src="{{ $profile->featured_image_path ? Storage::url($profile->featured_image_path) : '/assets/creator/halo-featured-editorial-v1.png' }}" alt="Featured by {{ $profile->display_name }}"><div><span class="card-label">FEATURED</span><h2>{{ $profile->display_name }}’s world, in one place.</h2><p>{{ Str::limit($profile->bio,120) }}</p></div></article>
    <article class="creator-art-card"><img src="/assets/creator/halo-bento-abstract-v1.png" alt=""><div><span>✦</span><b>Ideas in motion</b></div></article>
    <article class="bio-card mint"><span class="line-icon">◎</span><strong>{{ number_format($profile->view_count) }}</strong><h2>visits to this MyGee</h2><p>{{ $profile->links->count() }} ways to connect.</p><small>Always current</small></article>

    <article class="newsletter-card white-card"><span>✉</span><strong>Stay connected</strong><p>Get updates directly.</p><form method="POST" action="{{ route('profile.subscribe',$profile) }}">@csrf<input name="email" type="email" required placeholder="you@example.com" style="width:100%;padding:11px;border:1px solid #ddd;border-radius:10px;margin-bottom:8px"><button type="submit">Subscribe ↗</button></form></article>

    @foreach($profile->links->where('type','!=','phone') as $index=>$link)
      <article class="{{ $index % 3 === 0 ? 'service-card blush' : 'white-card article-card' }}">
        <span class="card-label">{{ strtoupper($link->type ?: 'LINK') }}</span>
        <h2>{{ $link->title }}</h2>
        <p>{{ parse_url($link->url,PHP_URL_HOST) ?: $link->url }}</p>
        <a href="{{ route('links.follow',$link) }}" @if(Str::startsWith($link->url,['http://','https://'])) target="_blank" rel="noopener noreferrer" @endif>Open link ↗</a>
      </article>
    @endforeach

    @if($profile->phone)<article class="booking-card"><div><span class="card-label">PHONE</span><h2>Let’s talk.</h2><p>{{ $profile->phone }}</p></div><div class="booking-foot"><a class="creator-pill white" href="tel:{{ $profile->phone }}">Call now ↗</a></div></article>@endif

    @foreach($profile->user->products as $product)
      <a class="shop-card white-card" href="{{ route('shop.product',[$profile,$product]) }}"><div class="shop-visual shop-visual-one">@if($product->image_path)<img src="{{ Storage::url($product->image_path) }}" alt="{{ $product->name }}">@else<span>{{ strtoupper(substr($product->name,0,2)) }}</span>@endif</div><div><span class="sale-chip">{{ strtoupper($product->type) }}</span><h2>{{ $product->name }}</h2><p>{{ Str::limit($product->description,80) }}</p><strong>₦{{ number_format($product->price) }}</strong></div></a>
    @endforeach
  </section>
  <footer class="creator-footer"><a class="brand" href="{{ route('home') }}">@include('partials.brand-mark') Made with MyGee</a><button data-share>Share this page ↗</button></footer>
</main>
<div class="toast" role="status" aria-live="polite"></div><script src="/js/script.js"></script><script src="/js/theme.js?v=mygee-1"></script>
</body></html>
