<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{{ $profile->display_name }}’s shop — MyGee</title><link rel="stylesheet" href="/css/app.css">@include('partials.brand-head')<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet"><link rel="stylesheet" href="/css/storefront-hero.css?v=shop-1"></head>
@php($storeTheme=in_array($profile->store_theme,['atelier-shop','future-market','warm-goods'])?$profile->store_theme:'atelier-shop')
<body class="store-body commerce-store storefront-campaign-page store-theme-{{ $storeTheme }}" data-store="{{ $profile->slug }}">
<div class="page-preloader" aria-hidden="true"><div class="preloader-inner"><span class="preloader-brand">@include('partials.brand-mark') MyGee</span><span class="preloader-line"></span></div></div>
<main class="store-main commerce-main">
  @include('partials.storefront-hero')
  <section class="shop-benefits"><div><b>Original releases</b><span>Made and selected by {{ $profile->display_name }}</span></div><div><b>Secure ordering</b><span>Clear prices in Nigerian naira</span></div><div><b>Direct support</b><span>Buy from an independent creator</span></div></section>
  <section class="collection-head" id="collection"><div><span class="card-label">{{ $selected?'CURATED COLLECTION':'THE COLLECTION' }}</span><h2>{{ $selected?->name ?: 'Find your next favourite.' }}</h2>@if($selected?->description)<p>{{ $selected->description }}</p>@endif</div><div class="collection-tools"><input type="search" placeholder="Search products" data-product-search><select data-product-filter><option value="all">All products</option><option value="digital">Digital</option><option value="physical">Physical</option><option value="service">Services</option></select></div></section>
  @if($collections->isNotEmpty())<nav class="store-collection-nav"><a class="{{ !$selected?'active':'' }}" href="{{ route('shop',$profile) }}#collection">All</a>@foreach($collections as $collection)<a class="{{ $selected?->is($collection)?'active':'' }}" href="{{ route('shop',[$profile,'collection'=>$collection->slug]) }}#collection">{{ $collection->name }} <small>{{ $collection->products_count }}</small></a>@endforeach</nav>@endif
  <section class="commerce-product-grid">
  @forelse($products as $product)
    <article class="commerce-product-card" data-product-card data-name="{{ strtolower($product->name) }}" data-type="{{ $product->type }}">
      <div class="commerce-product-image">@if($product->image_path)<img src="{{ Storage::url($product->image_path) }}" alt="{{ $product->name }}">@else<div class="product-monogram">{{ strtoupper(substr($product->name,0,2)) }}</div>@endif<button class="favourite-button" type="button" data-favourite data-id="{{ $product->id }}" data-name="{{ $product->name }}" data-url="{{ route('shop.product',[$profile,$product]) }}" aria-label="Add {{ $product->name }} to wishlist">♡</button><span class="product-type-chip">{{ ucfirst($product->type) }}</span></div>
      <div class="commerce-product-copy"><div><h3><a href="{{ route('shop.product',[$profile,$product]) }}">{{ $product->name }}</a></h3><p>{{ Str::limit($product->description,92) }}</p></div><div class="product-buy-row"><strong>₦{{ number_format($product->price) }}</strong><a href="{{ route('shop.product',[$profile,$product]) }}">View product ↗</a></div></div>
    </article>
  @empty<div class="card empty-state"><h3>The collection is being prepared.</h3><p>Check back soon for new releases.</p></div>@endforelse
  </section>
  {{ $products->links() }}
  <section class="commerce-story"><span>WHY SHOP HERE</span><h2>Thoughtful products.<br>Human connection.</h2><p>{{ $profile->bio }}</p><a href="{{ route('profile.show',$profile->slug) }}">Meet {{ $profile->display_name }} ↗</a></section>
</main>
<aside class="wishlist-drawer" id="storefront-wishlist" data-wishlist-drawer aria-label="Wishlist" aria-hidden="true" inert><div class="wishlist-head"><div><small>YOUR SAVED ITEMS</small><h2>Wishlist</h2></div><button type="button" data-wishlist-close aria-label="Close wishlist">×</button></div><div data-wishlist-items></div><p class="wishlist-empty" data-wishlist-empty>Tap the heart on a product to save it here.</p></aside><div class="wishlist-backdrop" data-wishlist-close></div>
<script src="/js/app.js?v=mygee-1"></script><script src="/js/shop.js"></script><script src="/js/theme.js?v=mygee-1"></script><script src="/js/storefront-hero.js?v=shop-1"></script>
</body></html>
