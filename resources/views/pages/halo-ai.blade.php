<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="halo-ai-endpoint" content="{{ route('halo-ai.message') }}">
    <title>Halo AI — Account assistant</title>
    <link rel="stylesheet" href="/css/app.css">
</head>
<body class="ai-locked-body no-global-footer">
<div class="page-preloader" aria-hidden="true"><div class="preloader-inner"><span class="preloader-brand"><i>h</i> halo</span><span class="preloader-line"></span></div></div>
<main class="account-ai-page">
    <header class="ai-fixed-head">
        <a class="app-brand" href="{{ route('dashboard') }}"><i>h</i> halo ai</a>
        <div><a class="ghost-btn" href="{{ route('dashboard') }}">Dashboard</a></div>
    </header>
    <section class="account-ai-context">
        <div><span class="bot-face">h</span><div><h1>Ask about your Halo.</h1><p>Create products, manage account details, understand revenue and orders, or get thoughtful audience and link insights.</p></div></div>
        <div class="quick-replies">
            <button type="button">How much have I made?</button>
            <button type="button">What is my most sold product?</button>
            <button type="button">How can I grow my audience?</button>
            <button type="button">How are my links performing?</button>
            <button type="button">Help me create a product</button>
        </div>
        @unless($aiConfigured)<p class="ai-config-note">Halo’s analysis service is temporarily unavailable. Account-aware answers remain available.</p>@endunless
    </section>
    <section class="ai-scroll-messages" data-ai-messages>
        @forelse($messages as $message)
            <div class="message {{ $message->role==='user'?'user':'' }}">
                @if($message->role!=='user')<span class="bot-face">h</span>@endif
                @if($message->role==='user')
                    <div class="bubble">{{ $message->content }}</div>
                @else
                    <div class="bubble ai-rich-text">{!! Str::markdown($message->content, ['html_input'=>'strip','allow_unsafe_links'=>false]) !!}</div>
                @endif
            </div>
            @if(data_get($message->metadata,'action.url'))<a class="ai-action-card" href="{{ data_get($message->metadata,'action.url') }}"><span>↗</span><b>{{ data_get($message->metadata,'action.label') }}</b></a>@endif
        @empty
            <div class="message"><span class="bot-face">h</span><div class="bubble ai-rich-text"><p>Hi {{ strtok(auth()->user()->name,' ') }}. It’s good to see you. What would you like to understand about your Halo today?</p></div></div>
        @endforelse
    </section>
    <footer class="ai-fixed-composer">
        <form class="chat-form" data-account-ai-form>
            <textarea aria-label="Ask Halo AI" placeholder="Ask about revenue, products, audience, or growth…" maxlength="3000"></textarea>
            <button type="submit" aria-label="Send message">↑</button>
        </form>
        <small>Halo can make mistakes. Verify important business decisions against your dashboard.</small>
    </footer>
</main>
<script src="/js/app.js"></script><script src="/js/halo-ai.js"></script><script src="/js/theme.js"></script>
</body>
</html>
