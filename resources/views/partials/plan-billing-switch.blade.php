@php
    $chosenBilling = request()->query('billing') === 'year' ? 'year' : 'month';
@endphp
<nav class="plan-billing-switch" aria-label="Subscription billing period">
    <a href="{{ route($billingRoute, ['billing'=>'month']) }}" class="{{ $chosenBilling === 'month' ? 'is-active' : '' }}" @if($chosenBilling === 'month') aria-current="true" @endif>Monthly</a>
    <a href="{{ route($billingRoute, ['billing'=>'year']) }}" class="{{ $chosenBilling === 'year' ? 'is-active' : '' }}" @if($chosenBilling === 'year') aria-current="true" @endif>Annually</a>
</nav>
<p class="plan-billing-help">{{ $chosenBilling === 'year' ? 'One payment covers a full year. Your subscription renews annually until you cancel.' : 'Your subscription renews each month until you cancel.' }} Free stays free.</p>
