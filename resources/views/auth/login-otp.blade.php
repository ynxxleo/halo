@extends('layouts.public-workspace')
@section('title', 'Verify login — MyGee')
@section('description', 'Verify your email code to continue to your MyGee workspace.')
@section('public-class', 'public-utility-page')
@push('styles')<link rel="stylesheet" href="/css/public-utility-pages.css?v=utility-1">@endpush
@section('content')
<section class="utility-verification-grid">
    <div class="utility-verification-form">
        <span class="utility-icon">@include('partials.public-profile-icon',['icon'=>'mail'])</span>
        <span class="utility-eyebrow">A LITTLE CLOSER TO YOUR MYGEE</span>
        <h1>{{ session('login_otp_signup') ? 'Verify your new account.' : 'Check your email.' }}</h1>
        <p>Enter the six-digit code sent to <strong>{{ session('login_otp_email','your email address') }}</strong>. It expires after 10 minutes.</p>
        @if(session('status'))<div class="utility-status" role="status">{{ session('status') }}</div>@endif
        @if($errors->any())<div class="utility-error" role="alert">{{ $errors->first() }}</div>@endif
        <form method="POST" action="{{ route('login.otp.verify') }}">
            @csrf
            <div class="form-field"><label for="email-verification-code">Verification code</label><input class="utility-otp-input" id="email-verification-code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" minlength="6" maxlength="6" placeholder="000000" required autofocus aria-describedby="email-code-help" @error('code') aria-invalid="true" @enderror><small id="email-code-help">Use the latest code in your inbox.</small></div>
            <button class="primary-btn wide" type="submit">Verify and sign in @include('partials.workspace-icon',['icon'=>'arrow'])</button>
        </form>
        <form class="utility-resend-form" method="POST" action="{{ route('login.otp.resend') }}">@csrf<button class="ghost-btn wide" type="submit">Send a new code</button></form>
        <a class="utility-back-link" href="{{ route('login') }}">Start sign-in again @include('partials.workspace-icon',['icon'=>'arrow'])</a>
    </div>
    @include('partials.utility-verification-panel')
</section>
@endsection
