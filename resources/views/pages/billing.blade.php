@extends('layouts.workspace')
@section('title','Billing')
@section('heading','Billing')
@section('actions')<a class="ghost-btn" href="{{ route('pricing') }}">View plans ↗</a>@endsection
@push('styles')<link rel="stylesheet" href="/css/plan-billing.css?v=recurring-1">@endpush
@section('content')
<div class="page-heading"><div><h2>Your plan. Your choice.</h2><p>See your billing period, update your payment method, or stop future renewals.</p></div></div>
<article class="card"><div class="card-head"><div><h3>{{ $user->planRecord?->name ?: ucfirst($user->plan) }}</h3><p>Prices are in Nigerian naira. Annual payments cover a full year.</p></div><a class="ghost-btn" href="{{ route('pricing') }}">Choose a plan</a></div>
@forelse($subscriptions as $subscription)
<section class="billing-record" aria-label="{{ $subscription->plan?->name }} subscription">
    <h4>{{ $subscription->plan?->name ?? 'MyGee plan' }} · {{ $subscription->billing_interval === 'year' ? 'Annual' : 'Monthly' }}</h4>
    <p>₦{{ number_format($subscription->amount) }} every {{ $subscription->billing_interval === 'year' ? 'year' : 'month' }}</p>
    <p class="billing-renewal-status">{{ match($subscription->status) { 'active'=>'Automatic renewal is on.', 'past_due'=>'The latest renewal payment needs attention.', 'not_renewing','disabled'=>'Automatic renewal is off.', default=>'Your checkout or subscription confirmation is pending.' } }}</p>
    @if($subscription->paid_through_at)<p>Paid access through {{ $subscription->paid_through_at->timezone('Africa/Lagos')->format('j M Y') }}.</p>@endif
    @if(in_array($subscription->id,$billingReviews,true))<p>A payment was confirmed after you changed plans. <a href="{{ route('contact') }}">Contact support</a> so we can review this payment with you.</p>@endif
    @if($subscription->next_payment_at && !$subscription->cancelled_at && !in_array($subscription->status,['not_renewing','disabled'],true))<p>Next payment: {{ $subscription->next_payment_at->timezone('Africa/Lagos')->format('j M Y') }}.</p>@endif
    <div class="billing-record-actions">
        @if($subscription->provider_subscription_code)
        <form method="POST" action="{{ route('billing.manage',$subscription) }}">@csrf<button class="ghost-btn" type="submit">Manage payment with Paystack ↗</button></form>
        @if(!$subscription->cancelled_at && !in_array($subscription->status,['not_renewing','disabled'],true))<form method="POST" action="{{ route('billing.cancel',$subscription) }}" onsubmit="return confirm('Stop automatic renewal? Your already-paid access will continue until its end date.')">@csrf<button class="ghost-btn" type="submit">Cancel automatic renewal</button></form>@endif
        @elseif(in_array($subscription->status,['pending','initializing','awaiting_subscription'],true))
            @if($checkoutUrl = data_get($subscription->planSubscription?->metadata,'authorization_url'))<a class="ghost-btn" href="{{ $checkoutUrl }}">Return to checkout ↗</a>@endif
            <a class="ghost-btn" href="{{ route('contact') }}">Get help with this checkout</a>
        @endif
    </div>
</section>
@empty
    <div class="billing-record"><p>You have no automatic subscription.</p>@if($latestSubscription?->ends_at)<p>Your current paid period ends {{ $latestSubscription->ends_at->timezone('Africa/Lagos')->format('j M Y') }}.</p>@endif<p>Existing one-time payments stay as they are. To start automatic renewal, choose a monthly or annual plan and agree to its recurring charge at checkout.</p></div>
@endforelse
</article>
<article class="card"><h3>You stay in control.</h3><p>Cancel automatic renewal here before changing to another plan. Cancelling renewal keeps your already-paid access until its end date. A failed payment does not extend the paid period.</p><p>Paystack handles your payment details. MyGee does not store card numbers.</p></article>
@endsection
