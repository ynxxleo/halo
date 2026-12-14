<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') — MyGee by Contactless</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/css/app.css">
    @include('partials.brand-head')
    <link rel="stylesheet" href="/css/auth.css?v=auth-1">
</head>
<body class="mygee-auth-body mygee-auth--@yield('auth-kind')">
    <main class="auth-page mygee-auth-page">
        <section class="auth-main" aria-labelledby="auth-title">
            <div class="auth-form-shell">
                <a class="auth-brand" href="{{ route('home') }}" aria-label="MyGee by Contactless home">
                    @include('partials.brand-mark')
                    <span>MyGee<small>by Contactless</small></span>
                </a>
                <div class="auth-box">
                    @yield('auth-content')
                </div>
            </div>
        </section>
        @include('partials.auth-brand-panel', ['isSignup' => trim($__env->yieldContent('auth-kind')) === 'signup'])
    </main>
    <script src="/js/theme.js?v=auth-2"></script>
</body>
</html>
