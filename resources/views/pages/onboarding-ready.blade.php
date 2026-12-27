@extends('layouts.onboarding')
@section('title','Ready to share your MyGee')
@section('onboarding-step','ready')
@push('styles')<link rel="stylesheet" href="/css/plan-billing.css?v=recurring-1">@endpush
@section('onboarding-content')
@php
    $reviewAmount = $pendingCheckout?->amount ?? ($selectedPlan?->priceForInterval($billingInterval) ?? 0);
    $reviewRecurring = $pendingCheckout ? (bool)data_get($pendingCheckout->metadata,'recurring') : in_array($billingInterval,['month','year'],true);
@endphp
<div class="onboarding-intro"><span class="onboarding-eyebrow">LOOK AT WHAT YOU’VE MADE</span><div class="onboarding-ready-symbol" aria-hidden="true">@include('partials.onboarding-icon',['icon'=>'check'])</div><h1 id="onboarding-title">Your world.<br>Ready to share.</h1><p>{{ $needsPayment ? 'Your page and business details are saved. Review everything, then pay securely with Paystack to finish your setup.' : 'Your page is saved. Take a moment to review it, then publish when you’re ready to let people in.' }}</p></div>
<div class="onboarding-review-list"><article><span class="onboarding-review-icon">@include('partials.onboarding-icon',['icon'=>'link'])</span><div><span>YOUR LINK-IN-BIO PAGE</span><h2>{{ $profile->display_name }}</h2><p>{{ $profile->bio }}</p><small>{{ $profile->links->where('is_active',true)->count() }} {{ Str::plural('link',$profile->links->where('is_active',true)->count()) }} ready to share</small><ul class="onboarding-review-saved-links">@foreach($profile->links->where('is_active',true) as $link)<li><b>{{ $link->title }}</b><small>{{ $link->url }}</small></li>@endforeach</ul></div><a href="{{ route('onboarding') }}">Edit<span class="onboarding-visually-hidden"> your profile</span></a></article>
@if(isset($product) && $product)<article><span class="onboarding-review-icon">@include('partials.onboarding-icon',['icon'=>'store'])</span><div><span>YOUR FIRST PRODUCT</span><h2>{{ $product->name }}</h2><p>₦{{ number_format($product->price) }} · {{ ucfirst($product->type) }}</p></div><a href="{{ route('onboarding.store') }}">Edit<span class="onboarding-visually-hidden"> your product</span></a></article>@endif
@if(isset($service) && $service)<article><span class="onboarding-review-icon">@include('partials.onboarding-icon',['icon'=>'calendar'])</span><div><span>YOUR FIRST BOOKING</span><h2>{{ $service->name }}</h2><p>{{ $service->duration_minutes }} minutes · {{ str_replace('_',' ',$service->timezone) }}</p></div><a href="{{ route('onboarding.booking') }}">Edit<span class="onboarding-visually-hidden"> your booking service</span></a></article>@endif
<article class="onboarding-review-address"><span class="onboarding-review-icon">@include('partials.onboarding-icon',['icon'=>'external'])</span><div><span>YOUR PUBLIC ADDRESS</span><b>{{ route('profile.show',$profile->slug) }}</b><small>{{ $profile->is_published ? 'Your page is live.' : 'This address goes live when you publish.' }}</small></div></article></div>
<div class="onboarding-publish-panel">
    <h2>{{ $needsPayment ? 'One final step. Make it yours.' : 'Let your next connection find you.' }}</h2>
    @if($selectedPlan)<p><b>{{ $selectedPlan->name }}</b> · {{ $reviewAmount === 0 ? 'Free' : '₦'.number_format($reviewAmount).' '.($billingInterval === 'year' ? 'per year' : ($billingInterval === 'month' ? 'per month' : 'one-time')) }} <a href="{{ route('onboarding.plans',['billing'=>$billingInterval]) }}">Change plan</a></p>@endif
    @if($needsPayment)
        <p>Your details stay saved while you pay. After payment is confirmed, return here to publish your page.</p>
        <form method="POST" action="{{ route('onboarding.checkout') }}">@csrf
            <input type="hidden" name="selected_plan_id" value="{{ $selectedPlan->id }}">
            <input type="hidden" name="billing_interval" value="{{ $billingInterval }}">
            <input type="hidden" name="checkout_amount" value="{{ $reviewAmount }}">
            @if($reviewRecurring)<label class="plan-renewal-consent"><input type="checkbox" name="recurring_consent" value="1" required><span>I agree to ₦{{ number_format($reviewAmount) }} every {{ $billingInterval === 'year' ? 'year' : 'month' }} until I cancel renewal in Settings.</span></label>@endif
            <button class="onboarding-primary" type="submit">Pay with Paystack @include('partials.onboarding-icon',['icon'=>'arrow'])</button>
        </form>
    @else
        <p>{{ $reviewAmount === 0 ? 'No payment needed. Publish whenever you are ready.' : 'Your payment is confirmed. Publish whenever you are ready.' }}</p>
        <form method="POST" action="{{ route('profile.publish') }}">@csrf<button class="onboarding-primary" type="submit">{{ $profile->is_published ? 'Continue to my page' : 'Publish my MyGee' }} @include('partials.onboarding-icon',['icon'=>'arrow'])</button></form>
    @endif
    <a class="onboarding-back" href="{{ route('onboarding.business') }}">@include('partials.onboarding-icon',['icon'=>'back']) Back to setup</a>
</div>
@endsection
@section('onboarding-preview')@include('partials.onboarding-preview',['mode'=>isset($service) && $service ? 'booking' : (isset($product) && $product ? 'store' : 'profile')])@endsection
