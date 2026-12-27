@extends('layouts.onboarding')
@section('title','Choose what comes next')
@section('onboarding-step','business')
@section('onboarding-content')
<div class="onboarding-intro"><span class="onboarding-eyebrow">YOUR PAGE IS TAKING SHAPE</span><h1 id="onboarding-title">What would you<br>like to offer?</h1><p>Products to share? Time and expertise to book? Choose where you’d like to start. Your link-in-bio page is already saved.</p></div>
<form method="POST" action="{{ route('onboarding.business.save') }}" class="onboarding-form" data-onboarding-business>@csrf
    <fieldset class="onboarding-business-choices"><legend class="onboarding-visually-hidden">Choose your next step</legend>
    @foreach([['store','store','Set up my store','Add your first physical or digital product.','commerce'],['bookings','calendar','Offer a booking','Create a service people can book with you.','bookings'],['skip','link','Just my links for now','Finish your page. You can add more later.',null]] as [$value,$glyph,$label,$description,$feature])
        @php($available = !$feature || auth()->user()->onboardingHasFeature($feature))
        <label class="onboarding-business-choice {{ !$available ? 'is-locked' : '' }}"><input type="radio" name="mode" value="{{ $value }}" @checked(old('mode') === $value || (!old('mode') && $value === 'skip')) @disabled(!$available) required><span class="onboarding-choice-icon">@include('partials.onboarding-icon',['icon'=>$glyph])</span><span class="onboarding-choice-copy"><b>{{ $label }}</b><small>{{ $description }}</small>@if(!$available)<span class="onboarding-locked-label">Available on a plan with {{ $value === 'store' ? 'commerce' : 'bookings' }}</span>@endif</span><span class="onboarding-radio-dot" aria-hidden="true"></span></label>
    @endforeach</fieldset>
    @if(!auth()->user()->onboardingHasFeature('commerce') || !auth()->user()->onboardingHasFeature('bookings'))<div class="onboarding-upgrade-note">@include('partials.onboarding-icon',['icon'=>'spark'])<p>Want to do more? <a href="{{ route('onboarding.plans') }}">Explore plans</a> with the tools you need.</p></div>@endif
    <div class="onboarding-form-actions"><a class="onboarding-back" href="{{ route('onboarding') }}">@include('partials.onboarding-icon',['icon'=>'back']) Your page</a><button class="onboarding-primary" type="submit">Continue @include('partials.onboarding-icon',['icon'=>'arrow'])</button></div>
</form>
@endsection
@section('onboarding-preview')@include('partials.onboarding-preview',['mode'=>'profile'])@endsection
