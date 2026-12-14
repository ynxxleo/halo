@extends('layouts.auth')
@section('title', 'Sign in')
@section('auth-kind', 'login')
@section('auth-content')
    <h1 id="auth-title">Sign in.</h1>
    <p class="auth-intro">Welcome back. Your world is right where you left it.</p>
    @if(session('status'))<div class="auth-form-status" role="status">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="auth-form-alert" role="alert">{{ $errors->first() }}</div>@endif
    <form method="POST" action="{{ route('login.store') }}">
        @csrf
        <div class="form-field">
            <label for="login-email">Email address</label>
            <div class="auth-input">
                @include('partials.auth-field-icon', ['icon' => 'email'])
                <input id="login-email" name="email" type="email" value="{{ old('email') }}" placeholder="you@example.com" autocomplete="username" required autofocus @error('email') aria-invalid="true" aria-describedby="login-email-error" @enderror>
            </div>
            @error('email')<small class="auth-field-error" id="login-email-error">{{ $message }}</small>@enderror
        </div>
        <div class="form-field">
            <label for="login-password">Password</label>
            <div class="auth-input">
                @include('partials.auth-field-icon', ['icon' => 'password'])
                <input id="login-password" name="password" type="password" placeholder="Enter your password" autocomplete="current-password" required @error('password') aria-invalid="true" aria-describedby="login-password-error" @enderror>
            </div>
            @error('password')<small class="auth-field-error" id="login-password-error">{{ $message }}</small>@enderror
        </div>
        <div class="auth-form-meta">
            <label class="auth-remember" for="login-remember"><input id="login-remember" type="checkbox" name="remember" @checked(old('remember'))>Remember me</label>
            <a href="{{ route('password.request') }}">Forgot password?</a>
        </div>
        <button class="auth-submit" type="submit">Sign in <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false"><path d="M5 12h14m-6-6 6 6-6 6" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
    </form>
    <p class="auth-verification-note">We’ll email a code to finish signing in.</p>
    <p class="auth-switch">New to MyGee? <a href="{{ route('register') }}">Create an account</a></p>
    <div class="auth-divider"><span>OR</span></div>
    <a class="ghost-btn wide whatsapp-login-button" href="{{ route('login.whatsapp') }}">
        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false"><path d="M20.5 11.5a9 9 0 0 1-13.4 7.8L3 21l1.4-4.5a9 9 0 1 1 16.1-5Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/><path d="m8 7 1.5 2.5-1 1a8 8 0 0 0 4 4l1-1L16 15c-.5 1.5-2 2-3.5 1.5a10 10 0 0 1-6-6C6 9 6.5 7.5 8 7Z" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round"/></svg>
        Continue with WhatsApp
    </a>
@endsection
