@extends('layouts.public-workspace')
@section('title', 'Verify WhatsApp — MyGee')
@section('description', 'Enter your WhatsApp code to continue to MyGee.')
@section('public-class', 'public-utility-page')
@push('styles')<link rel="stylesheet" href="/css/public-utility-pages.css?v=utility-1">@endpush
@section('content')
<section class="utility-verification-grid">
    <div class="utility-verification-form">
        <span class="utility-icon">@include('partials.public-profile-icon',['icon'=>'connect'])</span>
        <span class="utility-eyebrow">YOUR MYGEE IS RIGHT HERE</span>
        <h1>Check WhatsApp.</h1><p>Enter the six-digit code MyGee sent you. It expires after 10 minutes.</p>
        @if(session('status'))<div class="utility-status" role="status">{{ session('status') }}</div>@endif
        @if($errors->any())<div class="utility-error" role="alert">{{ $errors->first() }}</div>@endif
        <form method="POST" action="{{ route('login.whatsapp.verify.store') }}">@csrf
            <div class="form-field"><label for="whatsapp-verification-code">Verification code</label><input class="utility-otp-input" id="whatsapp-verification-code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" minlength="6" maxlength="6" placeholder="000000" required autofocus aria-describedby="whatsapp-code-help" @error('code') aria-invalid="true" @enderror><small id="whatsapp-code-help">Use the latest code in your WhatsApp messages.</small></div>
            <button class="primary-btn wide" type="submit">Verify and sign in @include('partials.workspace-icon',['icon'=>'arrow'])</button>
        </form>
        <p class="utility-form-note">Need another code? <a href="{{ route('login.whatsapp') }}">Start WhatsApp sign-in again</a>.</p>
        <a class="utility-back-link" href="{{ route('login') }}">Use email and password @include('partials.workspace-icon',['icon'=>'arrow'])</a>
    </div>
    @include('partials.utility-verification-panel')
</section>
@endsection
