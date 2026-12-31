<section class="workspace-assistant account-ai-context" id="dashboard-ai" aria-labelledby="workspace-title">
    <span class="workspace-eyebrow">A LITTLE MORE POSSIBILITY, EVERY DAY.</span>
    <h1 id="workspace-title">Welcome back, {{ strtok($user->name, ' ') }}.</h1>
    <p class="workspace-intro">What would you like to work on today?</p>
    @if($canUseAI)
        <div class="workspace-ai-modes" role="group" aria-label="MyGee assistance">
            <button type="button" aria-pressed="true" data-workspace-mode="ask">@include('partials.workspace-icon', ['icon' => 'ai']) Ask MyGee</button>
            <button type="button" aria-pressed="false" data-workspace-mode="create">Create</button>
            <button type="button" aria-pressed="false" data-workspace-mode="grow">Grow</button>
        </div>
        @include('partials.account-ai-language')
        <div class="workspace-chat-log{{ $aiMessages->isEmpty() ? ' is-empty' : '' }}" data-ai-messages role="log" aria-label="Your conversation with MyGee" aria-live="polite" aria-relevant="additions">
            @foreach($aiMessages as $message)
                <div class="message {{ $message->role === 'user' ? 'user' : '' }}">
                    @if($message->role !== 'user')<span class="bot-face mygee-bot-mark">@include('partials.brand-mark')</span>@endif
                    @if($message->role === 'user')<div class="bubble">{{ $message->content }}</div>
                    @else<div class="bubble ai-rich-text">{!! Str::markdown($message->content, ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}</div>@endif
                </div>
                @if(data_get($message->metadata, 'action.url'))<a class="ai-action-card" href="{{ data_get($message->metadata, 'action.url') }}"><span>↗</span><b>{{ data_get($message->metadata, 'action.label') }}</b></a>@endif
            @endforeach
        </div>
        <form class="workspace-composer" data-account-ai-form>
            <label class="workspace-sr-only" for="workspace-ai-input">Ask MyGee about your page, sales or next idea</label>
            <textarea id="workspace-ai-input" name="content" rows="2" maxlength="3000" placeholder="Ask about your page, sales or next idea…" required></textarea>
            <div class="workspace-composer-tools"><span>@include('partials.brand-mark')<span>MyGee AI<span class="workspace-composer-context"> · Your workspace, connected</span></span></span><button type="submit" aria-label="Send message">@include('partials.workspace-icon', ['icon' => 'arrow'])</button></div>
        </form>
        <div class="workspace-prompts quick-replies" aria-label="Start a conversation"><button type="button">How are my links performing?</button><button type="button">Did I make sales today?</button><button type="button">How can I grow my audience?</button></div>
        <div class="workspace-ai-footnote"><span>MyGee can make mistakes. Check important details.</span><a href="{{ route('halo-ai') }}">Open full chat @include('partials.workspace-icon', ['icon' => 'external'])</a></div>
    @else
        <div class="workspace-ai-locked"><span class="workspace-ai-locked-mark">@include('partials.brand-mark')</span><div><h2>Meet your next helping hand.</h2><p>Choose a plan with MyGee AI to ask about your account and create with a little help.</p></div><a class="workspace-button workspace-button-dark" href="{{ route('pricing') }}">Explore AI plans @include('partials.workspace-icon', ['icon' => 'arrow'])</a></div>
    @endif
</section>
