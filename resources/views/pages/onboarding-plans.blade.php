@extends('layouts.onboarding')
@section('title','Choose your MyGee plan')
@section('onboarding-step','plan')
@push('styles')<link rel="stylesheet" href="/css/plan-billing.css?v=recurring-1">@endpush
@section('onboarding-content')
<div class="onboarding-intro"><span class="onboarding-eyebrow">YOUR NEXT CHAPTER STARTS HERE</span><h1 id="onboarding-title">A little space.<br>A lot of possibility.</h1><p>Choose the tools that fit what you do. Start with a free link-in-bio page, or make room for your business with a paid plan.</p></div>
@include('partials.plan-billing-switch',['billingRoute'=>'onboarding.plans'])
@php
    $selectedBilling = request()->query('billing') === 'year' ? 'year' : 'month';
@endphp
<div class="onboarding-plan-list">@forelse($plans as $plan)
@php
    $billingInterval = $plan->supportsBillingInterval($selectedBilling) ? $selectedBilling : $plan->defaultBillingInterval();
    $billingPrice = $plan->priceForInterval($billingInterval);
    $automaticRenewal = $billingPrice > 0 && in_array($billingInterval,['month','year'],true);
@endphp
<article class="onboarding-plan {{ $plan->is_featured ? 'is-featured' : '' }}">@if($plan->is_featured)<span class="onboarding-plan-badge">Featured</span>@endif<div class="onboarding-plan-heading"><div><h2>{{ $plan->name }}</h2><p>{{ $plan->description }}</p></div><div class="onboarding-plan-price">{{ $billingPrice === 0 ? 'Free' : '₦'.number_format($billingPrice) }}@if($billingPrice > 0)<small>{{ $billingInterval === 'forever' ? 'one-time' : ($billingInterval === 'year' ? '/ year' : '/ month') }}</small>@else<small>No payment needed</small>@endif</div></div>
<ul>@foreach(\App\Models\Plan::FEATURE_CATALOG as $key=>$label)@if($plan->hasFeature($key))<li>@include('partials.onboarding-icon',['icon'=>'check']){{ $label }}</li>@endif @endforeach</ul>
<form method="POST" action="{{ route('plans.upgrade',$plan) }}">@csrf<input type="hidden" name="onboarding" value="1">
@if($automaticRenewal)<input type="hidden" name="billing_interval" value="{{ $billingInterval }}"><label class="plan-renewal-consent"><input type="checkbox" name="recurring_consent" value="1" required><span>I agree to ₦{{ number_format($billingPrice) }} every {{ $billingInterval === 'year' ? 'year' : 'month' }} until I cancel renewal in Settings.</span></label>@endif
<button class="{{ $plan->is_featured || $billingPrice === 0 ? 'onboarding-primary' : 'onboarding-secondary' }}" type="submit">{{ $billingPrice === 0 ? 'Continue with '.$plan->name : 'Choose '.$plan->name }}@include('partials.onboarding-icon',['icon'=>'arrow'])</button>@if($billingPrice>0)<small class="onboarding-checkout-note">{{ $automaticRenewal ? 'Secure card checkout with Paystack.' : 'Secure checkout before paid features are activated.' }}</small>@endif</form></article>
@empty<div class="onboarding-empty"><h2>We’re getting your plans ready.</h2><p>Please <a href="{{ route('contact') }}">contact support</a> for help getting started.</p></div>@endforelse</div>
<p class="onboarding-footnote">Your profile and links stay with you when you change plans. Included features are shown above.</p>
@endsection
@section('onboarding-preview')
<div class="onboarding-plan-story"><span class="onboarding-eyebrow">ONE PAGE. YOUR POSSIBILITIES.</span><div class="onboarding-story-tiles" aria-hidden="true"><span class="story-tile story-links">@include('partials.onboarding-icon',['icon'=>'link'])<b>Your links</b><i></i><i></i><i></i></span><span class="story-tile story-store">@include('partials.onboarding-icon',['icon'=>'store'])<b>Your business</b><span>↗</span></span><span class="story-tile story-calendar">@include('partials.onboarding-icon',['icon'=>'calendar'])<b>Your time</b><span>30 min</span></span></div><h2>Begin with you.<br>Grow into more.</h2><p>A beautiful home for your links. A storefront for what you make. A booking page for what you know.</p><div class="onboarding-story-line">@include('partials.onboarding-icon',['icon'=>'spark'])<span>Pick your plan, then we’ll build your page together.</span></div></div>
@endsection
