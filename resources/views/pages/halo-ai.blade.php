@extends('layouts.dashboard')
@section('title','MyGee AI')
@section('heading','A little help. More possibility.')
@section('content')
<div class="workspace-ai-page">
<section class="workspace-assistant account-ai-context" id="dashboard-ai" aria-labelledby="workspace-title">
    <span class="workspace-eyebrow">YOUR WORKSPACE, CONNECTED.</span>
    <h2 id="workspace-title">Ask about your MyGee.</h2>
    <p class="workspace-intro">Ask about your page, create a product, or find your next opportunity to grow.</p>
    @unless($aiConfigured)<p class="ai-config-note">MyGee’s analysis service is temporarily unavailable. Account-aware answers remain available.</p>@endunless
    @include('partials.account-ai-language')
    <div class="workspace-chat-log" data-ai-messages role="log" aria-label="Your conversation with MyGee" aria-live="polite" aria-relevant="additions">
        @forelse($messages as $message)
            <div class="message {{ $message->role==='user'?'user':'' }}">
                @if($message->role!=='user')<span class="bot-face mygee-bot-mark">@include('partials.brand-mark')</span>@endif
                @if($message->role==='user')
                    <div class="bubble">{{ $message->content }}</div>
                @else
                    <div class="bubble ai-rich-text">{!! Str::markdown($message->content, ['html_input'=>'strip','allow_unsafe_links'=>false]) !!}</div>
                @endif
            </div>
            @if(data_get($message->metadata,'action.url'))<a class="ai-action-card" href="{{ data_get($message->metadata,'action.url') }}"><span>↗</span><b>{{ data_get($message->metadata,'action.label') }}</b></a>@endif
        @empty
            <div class="message"><span class="bot-face mygee-bot-mark">@include('partials.brand-mark')</span><div class="bubble ai-rich-text"><p>{{ app(\App\Services\AccountAssistantLanguage::class)->greeting(app(\App\Services\AccountAssistantLanguage::class)->preference(auth()->user()) === 'pcm' ? 'pcm' : 'en') }}</p></div></div>
        @endforelse
    </div>
    <form class="workspace-composer" data-account-ai-form>
        <label class="workspace-sr-only" for="workspace-ai-input">Ask MyGee AI</label>
        <textarea id="workspace-ai-input" name="content" rows="2" placeholder="Ask about revenue, products, audience, or growth…" maxlength="3000" required></textarea>
        <div class="workspace-composer-tools"><span>@include('partials.brand-mark')<span>MyGee AI · Your workspace, connected</span></span><button type="submit" aria-label="Send message">@include('partials.workspace-icon', ['icon'=>'arrow'])</button></div>
    </form>
    <div class="workspace-prompts quick-replies" aria-label="Start a conversation"><button type="button">How much have I made?</button><button type="button">How are my links performing?</button><button type="button">Help me create a product</button></div>
    <div class="workspace-ai-footnote"><span>MyGee can make mistakes. Check important details.</span></div>
</section>
</div>
@endsection
