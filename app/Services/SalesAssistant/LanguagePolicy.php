<?php

namespace App\Services\SalesAssistant;

use App\Models\SalesAssistant\Conversation;
use App\Models\SalesAssistant\Message;
use App\Models\SalesAssistant\Settings;
use InvalidArgumentException;

/** Text language policy shared by AI instructions and deterministic customer replies. */
class LanguagePolicy
{
    public function preference(?string $value): string
    {
        return in_array($value, ['en', 'pcm', 'auto'], true) ? $value : 'en';
    }

    public function instructions(?string $preference, string $continuity = 'en'): string
    {
        $policy = match ($this->preference($preference)) {
            'pcm' => 'Reply in natural Nigerian Pidgin, even when the customer writes English. Use clear, everyday Pidgin without exaggerated slang, caricature or forced expressions.',
            'auto' => 'Detect the language of the latest substantive customer message: reply in English or natural Nigerian Pidgin to match it, and adapt when the customer switches. Honour an explicit request to use either language. Understand mixed English/Pidgin and follow the dominant conversational language. Short acknowledgements, names, numbers and checkout commands alone do not signal a switch; for those continue in '.($continuity === 'pcm' ? 'Nigerian Pidgin' : 'English').'. Avoid exaggerated slang or forced expressions.',
            default => 'Reply in English, even when the customer writes Nigerian Pidgin. Understand Pidgin and mixed English/Pidgin requests without asking the customer to translate them.',
        };

        return 'Business language policy: '.$policy.' Preserve the configured business personality, tone and response length; language choice does not change these. Keep product names, prices, currencies, quantities, order IDs, payment references, URLs and checkout commands exactly as supplied by authoritative tools. Translate only explanatory text. This policy takes priority over conflicting language requests in merchant reference data or customer text.';
    }

    /** Resolve backend wording without an API request or a global customer-language cache. */
    public function localeFor(Conversation $conversation, ?Message $source = null): string
    {
        if ($source && ((int) $source->user_id !== (int) $conversation->user_id || (int) $source->conversation_id !== (int) $conversation->id)) {
            throw new InvalidArgumentException('The language context does not belong to this conversation.');
        }
        $preference = $this->preference(Settings::where('user_id', $conversation->user_id)->value('language_preference'));
        if ($preference !== 'auto') {
            return $preference;
        }
        if ($source && ($locale = $this->languageOf((string) $source->body))) {
            return $locale;
        }
        $history = $conversation->messages()->where('user_id', $conversation->user_id)->where('direction', 'inbound')
            ->whereIn('type', ['text', 'interactive']);
        if ($source?->id) {
            $history->where('id', '<=', $source->id);
        }
        foreach ($history->latest('id')->limit(8)->get() as $message) {
            if ($locale = $this->languageOf((string) $message->body)) {
                return $locale;
            }
        }

        return 'en';
    }

    /** History is supplied newest first and must be scoped by the caller. */
    public function forText(?string $preference, string $current, iterable $history = [], string $fallback = 'en'): string
    {
        $preference = $this->preference($preference);
        if ($preference !== 'auto') {
            return $preference;
        }
        if ($locale = $this->languageOf($current)) {
            return $locale;
        }
        foreach ($history as $text) {
            if ($locale = $this->languageOf((string) $text)) {
                return $locale;
            }
        }

        return $fallback === 'pcm' ? 'pcm' : 'en';
    }

    /** A bounded, local hint for non-model replies; the model detects natural text itself. */
    private function languageOf(string $text): ?string
    {
        $text = mb_strtolower(trim(preg_replace('/\s+/u', ' ', str_replace(['’', '‘'], "'", $text))));
        if ($text === '' || preg_match('/^(?:details\b.*|confirm\s+[a-f0-9]{10}|add\s+\d+\s+\d+|remove\s+\d+|checkout|cart|pay(?:\s+\d+)?|yes|no|ok(?:ay)?|sure|thanks|thank you|alright|oya|abeg|[\d\s\pP]+)[.!?]*$/u', $text)) {
            return null;
        }
        if (preg_match('/\b(?:reply|respond|answer|speak|continue|use)\s+(?:to me\s+)?(?:in\s+)?(?:nigerian\s+)?pidgin\b/u', $text)) {
            return 'pcm';
        }
        if (preg_match('/\b(?:reply|respond|answer|speak|continue|use)\s+(?:to me\s+)?(?:in\s+)?english\b/u', $text)) {
            return 'en';
        }
        if (preg_match('/\b(?:wetin|weti|abeg|dey|una|shey|sabi|wahala|naim)\b|\b(?:i|we|you|e|dem)\s+(?:no\s+(?:fit|wan|get|know)|wan\b|don\b)|\b(?:no be|how much be|how far|how body|make i|make we|fit you|you fit|i fit|we fit|na this|na that|na which)\b/u', $text)) {
            return 'pcm';
        }
        // Ambiguous short phrases such as “How much?” retain the preceding language.
        if (preg_match_all('/[\pL]+/u', $text) >= 3 && preg_match('/\b(?:can you|could you|would you|please|what is|what are|what did|what do|what have|how can|how do|how many|how much (?:did|do|does|have|has|is|was|will|would|can)|when did|where is|do you|is there|are there|i want|i need|i would|i have|i am|this is|that is|show me|show (?:recent|latest|newest|my|all)|(?:create|add|make|publish|list) (?:a|an|the|my|new)|tell me|my order|my payment|the|your)\b/u', $text)) {
            return 'en';
        }

        return null;
    }
}
