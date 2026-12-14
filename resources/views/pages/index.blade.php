<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="MyGee by Contactless. Great connections, one simple tap. Share your profile, links and contact details with a premium NFC card.">
  <title>MyGee by Contactless — Great connections. One simple tap.</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/css/styles.css">
  @include('partials.brand-head')
  <link rel="stylesheet" href="/css/contactless-hero.css?v=landing-2">
  <link rel="stylesheet" href="/css/floating-nav.css?v=floating-1">
  <link rel="preload" as="image" href="/assets/contactless/mygee-contactless-hero-v1.webp" imagesrcset="/assets/contactless/mygee-contactless-hero-v1-960.webp 960w, /assets/contactless/mygee-contactless-hero-v1.webp 1536w" imagesizes="100vw">
</head>
<body class="mygee-landing has-floating-nav">
<a class="contactless-skip-link" href="#landing-content">Skip to content</a><div class="page-preloader" aria-hidden="true"><div class="preloader-inner"><span class="preloader-brand">@include('partials.brand-mark') MyGee</span><span class="preloader-line"></span></div></div>
  @include('partials.contactless-campaign-hero', ['landing' => true])
  <main class="shell" id="landing-content">
    <section class="contactless-banner">
      <div>
        <span class="kicker">Meet Contactless</span>
        <h2>Your MyGee,<br>in your hand.</h2>
        <p>One premium NFC card that shares your live profile with a tap. Order the card, build your page with MyGee AI, and update it forever.</p>
        <a class="pill pill-blue" href="{{ route('contactless') }}">Explore the card <span>↗</span></a>
      </div>
      <div class="landing-nfc-card">
        <span class="brand">@include('partials.brand-mark') contactless</span>
        <strong>Tap into you.</strong>
        <small>mygee.ng/maya</small>
        <i>)))</i>
      </div>
    </section>

    <section class="trust">
      <p>The link in bio for people going places.</p>
      <div class="logo-row" aria-label="Featured customers"><span>NOTION</span><span>freelance</span><span>SONOS</span><span>metalab</span><span>◉ orbit</span></div>
    </section>

    <section class="section split" id="stories">
      <div>
        <span class="kicker">A living homepage</span>
        <h2>It learns what<br>your people love.</h2>
      </div>
      <div class="section-copy">
        <p>MyGee quietly studies what gets attention, then brings the right links to the right visitors. Less guessing. More connection.</p>
        <a href="{{ auth()->check() ? route('halo-ai') : route('login') }}" class="underlink">{{ auth()->check() ? 'Ask MyGee AI' : 'Meet MyGee AI' }} ↗</a>
      </div>
    </section>

    <section class="marketing-feature-section">
      <div class="marketing-section-head"><span class="kicker">Everything in one place</span><h2>Built for the whole journey.</h2><p>Start with a conversation, publish a page, grow an audience, sell products, and share it in person without stitching together five different tools.</p></div>
      <div class="marketing-card-grid"><article><span>01</span><h3>MyGee AI onboarding</h3><p>Describe your work in plain language. MyGee turns the conversation into a structured profile you can review before publishing.</p></article><article><span>02</span><h3>Creator commerce</h3><p>List digital products, physical goods, or services in naira. Track inventory and customer orders from one dashboard.</p></article><article><span>03</span><h3>Audience ownership</h3><p>Collect subscribers, understand link performance, export your contacts, and build relationships beyond an algorithm.</p></article><article><span>04</span><h3>Contactless sharing</h3><p>Connect a premium NFC card to your live page, direct URL, or contact card and change the destination whenever you need.</p></article></div>
    </section>
    <section class="marketing-steps" id="how-it-works"><div><span class="kicker">From idea to live</span><h2>Three steps.<br>One useful link.</h2></div><ol><li><b>Tell MyGee about you</b><p>Share your name, goals, audience, key links, and visual direction.</p></li><li><b>Review and refine</b><p>Edit every link, social account, phone number, product, color, and detail.</p></li><li><b>Publish and learn</b><p>Share your URL or NFC card and use real engagement data to improve it.</p></li></ol></section>
    <section class="marketing-cta"><div><span class="kicker">Ready when you are</span><h2>Your next introduction can do more.</h2><p>Create a free MyGee or talk to our team about Contactless and Studio plans.</p></div><div>@auth<a class="pill pill-dark" href="{{ route('dashboard') }}">Open {{ strtok(auth()->user()->name,' ') }}’s dashboard ↗</a>@else<a class="pill pill-dark" href="{{ route('register') }}">Create my MyGee ↗</a>@endauth<a class="underlink" href="{{ route('contact') }}">Contact us</a></div></section>
  </main>

  <div class="demo-modal" role="dialog" aria-modal="true" aria-label="Product demo" hidden>
    <button class="modal-close" aria-label="Close demo">×</button>
    <div class="demo-stage">
      @include('partials.brand-mark')
      <h2>Meet the link that adapts.</h2>
      <p>MyGee reorders your content for every visitor, so your best next click is always first.</p>
      <a class="pill pill-blue" href="product.html">Explore product ↗</a>
    </div>
  </div>
  <script src="/js/script.js"></script>
<script src="/js/theme.js?v=mygee-1"></script></body>
</html>
