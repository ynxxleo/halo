@extends('layouts.marketing')
@section('title', 'A plan for your next chapter — MyGee')
@section('content')
<section class="mg-page-hero mg-centered-hero"><div class="mg-container"><p class="mg-eyebrow">Room to start. Room to grow.</p><h1>Find your fit.<br><span>Make it yours.</span></h1><p class="mg-lede">Choose from the current MyGee plans below. Your business page, products and audience stay with you when you switch.</p></div></section>
<section class="mg-section mg-container">
    @if(session('status'))<div class="mg-notice" role="status">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="mg-notice mg-notice-error" role="alert">{{ $errors->first() }}</div>@endif
    <p class="mg-plan-note">Looking for WhatsApp AI? Choose a plan that lists “WhatsApp AI sales assistant”. Connection, approval and activation are required. <a href="{{ route('contact', ['topic' => 'whatsapp']) }}">We can help you choose.</a></p>
    <div class="mg-pricing-grid">
        @forelse($plans as $plan)
        <article class="mg-price-card {{ $plan->is_featured ? 'mg-price-featured' : '' }}">
            @if($plan->is_featured)<span class="mg-price-badge">Featured plan</span>@endif
            <h2>{{ $plan->name }}</h2><p>{{ $plan->description }}</p>
            <div class="mg-price">₦{{ number_format($plan->price) }}<small>/ {{ $plan->billing_interval }}</small></div>
            <ul>@foreach(\App\Models\Plan::FEATURE_CATALOG as $key => $label)@if($plan->hasFeature($key))<li>{{ $label }}</li>@endif @endforeach</ul>
            @auth
                @if(auth()->user()->plan_id === $plan->id)<button class="mg-button mg-button-forest" disabled>Current plan</button>
                @else<form method="POST" action="{{ route('plans.upgrade', $plan) }}" data-confirm-plan="Switch your MyGee account to the {{ $plan->name }} plan?">@csrf<button class="mg-button mg-button-forest" type="submit">{{ $plan->price > 0 ? 'Upgrade to' : 'Switch to' }} {{ $plan->name }}</button></form>@endif
            @else<a class="mg-button mg-button-forest" href="{{ route('register') }}">Choose {{ $plan->name }}</a>@endauth
        </article>
        @empty<article class="mg-price-card"><h2>A little update.</h2><p>Plans are being updated. Please check back, or talk with us about what you need.</p><a class="mg-button mg-button-forest" href="{{ route('contact') }}">Let’s talk</a></article>@endforelse
    </div>
</section>
<section class="mg-section mg-container mg-faq"><div><p class="mg-eyebrow">Clear from day one</p><h2>Good questions.<br>Simple answers.</h2></div><div class="mg-faq-list"><details><summary>Are prices in Nigerian naira?</summary><p>Yes. The plan prices shown here are in Nigerian naira.</p></details><details><summary>Does every plan include WhatsApp AI?</summary><p>Only plans that explicitly list WhatsApp AI sales assistant include access to that feature. Contact us if you do not see an eligible plan.</p></details><details><summary>What happens when I change plans?</summary><p>Your profile, links, products, orders and audience stay intact. The tools you can use change to match your selected plan.</p></details><details><summary>Can I start on a free plan?</summary><p>If an active free plan is listed above, you can choose it. Check its feature list to see what is included.</p></details><details><summary>What should I know before activating WhatsApp AI?</summary><p>Complete WhatsApp connection and approval, configure payments where needed, and review your available options. We can help you understand the setup.</p></details></div></section>
<section class="mg-final-cta"><div class="mg-container"><p class="mg-eyebrow">Let’s find your next step</p><h2>Your business<br>is worth a conversation.</h2><a class="mg-button mg-button-forest" href="{{ route('contact', ['topic' => 'whatsapp']) }}">Talk to us</a></div></section>
@endsection
