@extends('layouts.auth')
@section('title', 'Create your account')
@section('auth-kind', 'signup')
@section('auth-content')
    <h1 id="auth-title">Create your account.</h1>
    <p class="auth-intro">A little more you. Everywhere you go.</p>
    @if(session('status'))<div class="auth-form-status" role="status">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="auth-form-alert" role="alert">{{ $errors->first() }}</div>@endif
    <form method="POST" action="{{ route('register.store') }}">
        @csrf
        <div class="form-field">
            <label for="register-name">Full name</label>
            <div class="auth-input">
                @include('partials.auth-field-icon', ['icon' => 'name'])
                <input id="register-name" name="name" value="{{ old('name') }}" placeholder="Your full name" autocomplete="name" required maxlength="120" @error('name') aria-invalid="true" aria-describedby="register-name-error" @enderror>
            </div>
            @error('name')<small class="auth-field-error" id="register-name-error">{{ $message }}</small>@enderror
        </div>
        <div class="form-field">
            <label for="register-email">Email address</label>
            <div class="auth-input">
                @include('partials.auth-field-icon', ['icon' => 'email'])
                <input id="register-email" name="email" type="email" value="{{ old('email') }}" placeholder="you@example.com" autocomplete="email" required maxlength="255" @error('email') aria-invalid="true" aria-describedby="register-email-error" @enderror>
            </div>
            @error('email')<small class="auth-field-error" id="register-email-error">{{ $message }}</small>@enderror
        </div>
        <div class="form-field">
            <label for="register-phone">Phone number</label>
            <div class="auth-input">
                @include('partials.auth-field-icon', ['icon' => 'phone'])
                <input id="register-phone" name="phone" type="tel" value="{{ old('phone') }}" placeholder="+234 801 234 5678" autocomplete="tel" required maxlength="32" aria-describedby="register-phone-hint @error('phone') register-phone-error @enderror" @error('phone') aria-invalid="true" @enderror>
            </div>
            <small id="register-phone-hint">Use the number you want connected to your MyGee.</small>
            @error('phone')<small class="auth-field-error" id="register-phone-error">{{ $message }}</small>@enderror
        </div>
        <div class="form-field">
            <label for="register-password">Password</label>
            <div class="auth-input">
                @include('partials.auth-field-icon', ['icon' => 'password'])
                <input id="register-password" name="password" type="password" placeholder="At least 8 characters" minlength="8" autocomplete="new-password" required @error('password') aria-invalid="true" aria-describedby="register-password-error" @enderror>
            </div>
            @error('password')<small class="auth-field-error" id="register-password-error">{{ $message }}</small>@enderror
        </div>
        <div class="form-field">
            <label for="register-password-confirmation">Confirm password</label>
            <div class="auth-input">
                @include('partials.auth-field-icon', ['icon' => 'password'])
                <input id="register-password-confirmation" name="password_confirmation" type="password" placeholder="Repeat password" autocomplete="new-password" required @error('password_confirmation') aria-invalid="true" aria-describedby="register-password-confirmation-error" @enderror>
            </div>
            @error('password_confirmation')<small class="auth-field-error" id="register-password-confirmation-error">{{ $message }}</small>@enderror
        </div>
        <button class="auth-submit" type="submit">Send verification code <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false"><path d="M5 12h14m-6-6 6 6-6 6" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
    </form>
    <p class="auth-verification-note">Next, check your email to verify your account.</p>
    <p class="auth-switch">Already have an account? <a href="{{ route('login') }}">Sign in</a></p>
@endsection
