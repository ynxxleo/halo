@php
    $accountAiLanguage = \App\Models\SalesAssistant\Settings::query()
        ->where('user_id', auth()->id())
        ->value('language_preference') ?? 'en';
    $accountAiLanguage = in_array($accountAiLanguage, ['en', 'pcm', 'auto'], true) ? $accountAiLanguage : 'en';
    $accountAiLanguageInput = old('language_preference', $accountAiLanguage);
@endphp
@once
    @push('styles')
        <style>
            .account-ai-language { display: flex; align-items: center; justify-content: center; flex-wrap: wrap; gap: 8px 12px; max-width: 760px; margin: 18px auto 0; color: var(--workspace-muted); text-align: left; }
            .account-ai-language label { margin: 0; color: var(--workspace-muted); font-size: 11px; font-weight: 500; }
            .account-ai-language select { width: auto; max-width: 100%; min-width: 0; min-height: 44px; padding: 10px 34px 10px 14px; border: 1px solid var(--workspace-line); border-radius: 14px; background-color: var(--workspace-surface); color: var(--workspace-ink); font-family: inherit; font-size: 12px; line-height: 1.5; cursor: pointer; }
            .account-ai-language select:focus-visible { outline: 2px solid #8798ba; outline-offset: 3px; }
            .account-ai-language select:disabled { opacity: .65; cursor: wait; }
            .account-ai-language [data-ai-language-status] { flex: 0 0 100%; margin: 0; color: var(--workspace-muted); font-size: 11px; line-height: 1.5; text-align: center; overflow-wrap: anywhere; }
            .account-ai-language [data-ai-language-status][data-error="true"] { color: #a54e5b; }
            .account-ai-language button { min-height: 44px; padding: 9px 14px; border: 1px solid var(--workspace-line); border-radius: 12px; background: var(--workspace-surface); color: var(--workspace-ink); font-size: 12px; }
            html[data-theme="dark"] .account-ai-language select { background-color: #252a37; color-scheme: dark; }
            html[data-theme="dark"] .account-ai-language [data-ai-language-status][data-error="true"] { color: #e3a2ad; }
            @media (max-width: 700px) {
                .account-ai-language { gap: 7px; max-width: 100%; }
                .account-ai-language label { flex: 0 0 100%; text-align: center; }
                .account-ai-language select { width: min(100%, 300px); font-size: 16px; }
            }
        </style>
    @endpush
@endonce
<form class="account-ai-language" method="POST" action="{{ route('halo-ai.language') }}" data-account-ai-language data-saved-value="{{ $accountAiLanguage }}">
    @csrf
    <label for="account-ai-language">Reply language</label>
    <select id="account-ai-language" name="language_preference" aria-describedby="account-ai-language-status" @error('language_preference') aria-invalid="true" @enderror>
        <option value="en" @selected($accountAiLanguageInput === 'en')>English</option>
        <option value="pcm" @selected($accountAiLanguageInput === 'pcm')>Nigerian Pidgin</option>
        <option value="auto" @selected($accountAiLanguageInput === 'auto')>Automatic language detection</option>
    </select>
    <noscript><button type="submit">Save language</button></noscript>
    <p id="account-ai-language-status" data-ai-language-status role="status" aria-live="polite" aria-atomic="true">@error('language_preference'){{ $message }}@enderror</p>
</form>
