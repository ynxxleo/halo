<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Pricing — MyGee</title><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet"><link rel="stylesheet" href="/css/styles.css"><link rel="stylesheet" href="/css/app.css">@include('partials.brand-head')<link rel="stylesheet" href="/css/plan-billing.css?v=recurring-1"></head>
<body><div class="page-preloader" aria-hidden="true"><div class="preloader-inner"><span class="preloader-brand">@include('partials.brand-mark') MyGee</span><span class="preloader-line"></span></div></div><main class="shell page-shell">@include('partials.marketing-nav')
@if(session('status'))<div class="pricing-notice">{{ session('status') }}</div>@endif
@if($errors->any())<div class="pricing-notice" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<section class="page-hero center-hero"><div style="grid-column:1/-1"><span class="kicker">Simple pricing</span><h1>Start small.<br>Glow as you grow.</h1><p>Every plan—including Free—is managed by MyGee administrators. Upgrade without losing your page, products, or audience.</p></div></section>
<div class="pricing-billing">@include('partials.plan-billing-switch',['billingRoute'=>'pricing'])</div>
@php
    $selectedBilling = request()->query('billing') === 'year' ? 'year' : 'month';
@endphp
<section class="pricing-grid dynamic-pricing-grid">@forelse($plans as $plan)
@php
    $billingInterval = $plan->supportsBillingInterval($selectedBilling) ? $selectedBilling : $plan->defaultBillingInterval();
    $billingPrice = $plan->priceForInterval($billingInterval);
    $automaticRenewal = $billingPrice > 0 && in_array($billingInterval,['month','year'],true);
    $currentSubscription = auth()->check() ? auth()->user()->planSubscriptions()->where('plan_id',$plan->id)->where('status','active')->where(fn($q)=>$q->whereNull('ends_at')->orWhere('ends_at','>',now()))->latest('id')->first() : null;
    $isCurrent = auth()->check() && auth()->user()->plan_id === $plan->id && ($billingPrice === 0 || ($currentSubscription && data_get($currentSubscription->metadata,'billing_interval',$plan->billing_interval) === $billingInterval));
@endphp
<article class="price-card {{ $plan->is_featured?'featured':'' }}">@if($plan->is_featured)<span class="price-badge">Most popular</span>@endif<h2>{{ $plan->name }}</h2><p class="plan-description">{{ $plan->description }}</p><div class="price">₦{{ number_format($billingPrice) }} <small>{{ $billingPrice === 0 ? 'forever' : ($billingInterval === 'forever' ? 'one-time' : '/ '.$billingInterval) }}</small></div><ul>@foreach(\App\Models\Plan::FEATURE_CATALOG as $key=>$label)@if($plan->hasFeature($key))<li>{{ $label }}</li>@endif @endforeach</ul>
@auth
    @if($isCurrent)<button class="pill current-plan-btn" disabled>Current {{ $billingPrice > 0 ? ($billingInterval === 'year' ? 'annual ' : 'monthly ') : '' }}plan</button>
    @else<form method="POST" action="{{ route('plans.upgrade',$plan) }}">@csrf
        @if($automaticRenewal)<input type="hidden" name="billing_interval" value="{{ $billingInterval }}"><label class="plan-renewal-consent"><input type="checkbox" name="recurring_consent" value="1" required><span>I agree to ₦{{ number_format($billingPrice) }} every {{ $billingInterval === 'year' ? 'year' : 'month' }} until I cancel renewal in Settings.</span></label>@endif
        <button class="pill {{ $plan->is_featured?'pill-dark':'' }}">{{ $billingPrice>0?'Choose':'Switch to' }} {{ $plan->name }}</button>
    </form>@endif
@else<a class="pill {{ $plan->is_featured?'pill-dark':'' }}" href="{{ route('register') }}">Choose {{ $plan->name }}</a>@endauth
</article>@empty<article class="price-card"><h2>Plans are being updated</h2><p>Please check back shortly.</p></article>@endforelse</section>
<section class="marketing-faq"><div><span class="kicker">Pricing questions</span><h2>Clear from day one.</h2></div><div><details><summary>Can I use MyGee for free?</summary><p>Yes. Choose any active free plan shown above. Its included features are clearly listed.</p></details><details><summary>What happens when I change plans?</summary><p>Your profile, links, products, orders, and audience stay intact. Your available tools change to match the new plan. If automatic renewal is on, cancel it in Settings before changing plans.</p></details><details><summary>Are prices in naira?</summary><p>Yes. Monthly prices cover one month; annual prices cover a full year. Paid subscriptions renew automatically through Paystack until you cancel.</p></details><details><summary>Can I upgrade later?</summary><p>Yes. Choose monthly or annual billing here. Cancel any existing automatic renewal in Settings before starting a different subscription.</p></details></div></section><section class="marketing-cta"><div><h2>Need help choosing?</h2><p>Tell us about your audience, team, and goals.</p></div><a class="pill pill-dark" href="{{ route('contact') }}">Contact sales ↗</a></section></main><script src="/js/script.js"></script><script src="/js/theme.js?v=mygee-1"></script></body></html>
