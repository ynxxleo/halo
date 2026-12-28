@extends('layouts.public-workspace')
@section('title', 'WhatsApp login — MyGee')
@section('description', 'Sign in to MyGee with a code sent to your linked WhatsApp number.')
@section('public-class', 'public-utility-page')
@push('styles')<link rel="stylesheet" href="/css/public-utility-pages.css?v=utility-1">@endpush
@section('content')
<section class="utility-verification-grid">
    <div class="utility-verification-form">
        <span class="utility-icon">@include('partials.public-profile-icon',['icon'=>'phone'])</span>
        <span class="utility-eyebrow">A FAMILIAR WAY BACK IN</span>
        <h1>Sign in with<br>WhatsApp.</h1><p>We’ll send a secure code to the WhatsApp number connected to your MyGee.</p>
        @if(session('status'))<div class="utility-status" role="status">{{ session('status') }}</div>@endif
        @if($errors->any())<div class="utility-error" role="alert">{{ $errors->first() }}</div>@endif
        <form method="POST" action="{{ route('login.whatsapp.send') }}">@csrf
            <div class="form-field"><label for="whatsapp-login-phone">WhatsApp number</label><input id="whatsapp-login-phone" name="phone" type="tel" value="{{ old('phone') }}" placeholder="+234 801 234 5678" maxlength="32" autocomplete="tel" required autofocus aria-describedby="whatsapp-phone-help" @error('phone') aria-invalid="true" @enderror><small id="whatsapp-phone-help">Include your country code.</small></div>
            <button class="primary-btn wide" type="submit">Send WhatsApp code @include('partials.workspace-icon',['icon'=>'arrow'])</button>
        </form>
        <a class="utility-back-link" href="{{ route('login') }}">Use email and password @include('partials.workspace-icon',['icon'=>'arrow'])</a>
    </div>
    @include('partials.utility-verification-panel')
</section>
@endsection
