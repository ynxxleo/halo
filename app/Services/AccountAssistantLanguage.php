<?php

namespace App\Services;

use App\Models\SalesAssistant\Settings;
use App\Models\User;
use App\Services\SalesAssistant\LanguagePolicy;

/** Shared business preference with a separate context for each existing chat channel. */
class AccountAssistantLanguage
{
    public function preference(User $user): string
    {
        return app(LanguagePolicy::class)->preference(Settings::where('user_id', $user->id)->value('language_preference'));
    }

    public function locale(string $preference, string $text, iterable $history = [], string $fallback = 'en'): string
    {
        $messages = collect($history);
        $previous = $messages->reverse()->first(fn ($message) => data_get($message, 'role') === 'assistant' && in_array(data_get($message, 'metadata.language'), ['en', 'pcm'], true));

        return app(LanguagePolicy::class)->forText($preference, $text, $messages->where('role', 'user')->reverse()->pluck('content'), data_get($previous, 'metadata.language', $fallback));
    }

    public function isGreeting(string $text): bool
    {
        return (bool) preg_match('/^(?:(?:hi|hello|hey|how far|how you dey|how body|wetin dey (?:happen|sup)|good (?:morning|afternoon|evening))(?:[\s,!?.]*(?:my gee|mygee|gee|there))?)[\s,!?.]*$/iu', trim($text));
    }

    public function greeting(string $locale): string
    {
        return $locale === 'pcm'
            ? 'How far, my gee? I dey here to help. Wetin you wan work on today?'
            : 'Hello, my gee. What would you like to work on today?';
    }
}
