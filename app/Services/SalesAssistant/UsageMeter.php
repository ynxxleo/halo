<?php

namespace App\Services\SalesAssistant;

use App\Models\SalesAssistant\PlatformSettings;
use App\Models\SalesAssistant\Usage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UsageMeter
{
    public function reserve(User $user, string $key, string $kind = 'ai', int $tokens = 0): Usage
    {
        return DB::transaction(function () use ($user, $key, $kind, $tokens) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($existing = Usage::where('event_key', $key)->first()) {
                abort_unless($existing->user_id === $user->id, 403);

                return $existing;
            }
            $query = Usage::where('user_id', $user->id)->where('created_at', '>=', now()->startOfMonth());
            $limit = app(Access::class)->limit($user, $kind === 'ai' ? 'responses' : $kind);
            $responseKey = $kind === 'ai' && preg_match('/^ai:(\d+):/', $key, $match) ? 'response:'.$match[1] : $key;
            $alreadyReserved = (clone $query)->where('response_key', $responseKey)->exists();
            $count = $kind === 'ai' ? (clone $query)->where('kind', 'ai')->distinct()->count('response_key') : (clone $query)->where('kind', $kind)->sum('requests');
            if (! $alreadyReserved && $count >= $limit) {
                throw ValidationException::withMessages(['usage' => 'Monthly '.$kind.' allowance reached. Human support is available.']);
            }
            $used = (clone $query)->sum('input_tokens') + (clone $query)->sum('output_tokens') + (clone $query)->sum('reserved_tokens');
            if ($tokens && $used + $tokens > app(Access::class)->limit($user, 'tokens')) {
                throw ValidationException::withMessages(['usage' => 'Monthly token budget reached.']);
            }
            $platform = PlatformSettings::whereKey(1)->lockForUpdate()->first();
            $cap = data_get($platform?->values, 'monthly_spend_usd');
            $inRate = config('sales_assistant.openai.input_usd_per_million');
            $outRate = config('sales_assistant.openai.output_usd_per_million');
            $reservedCost = is_numeric($inRate) && is_numeric($outRate) ? $tokens * max((float) $inRate, (float) $outRate) / 1000000 : null;
            $spend = Usage::where('created_at', '>=', now()->startOfMonth());
            if ($cap !== null && $tokens && ($kind === 'voice' || $reservedCost === null || (clone $spend)->sum('cost_usd') + (clone $spend)->sum('reserved_cost_usd') + $reservedCost > (float) $cap)) {
                throw ValidationException::withMessages(['usage' => 'Platform spending limit reached.']);
            }

            return Usage::create(['user_id' => $user->id, 'event_key' => $key, 'response_key' => $responseKey, 'kind' => $kind, 'reserved_tokens' => $tokens, 'reserved_cost_usd' => $reservedCost]);
        });
    }

    public function finish(Usage $usage, array $data, ?string $model = null): void
    {
        $input = max(0, (int) ($data['input_tokens'] ?? 0));
        $output = max(0, (int) ($data['output_tokens'] ?? 0));
        $inRate = config('sales_assistant.openai.input_usd_per_million');
        $outRate = config('sales_assistant.openai.output_usd_per_million');
        $usage->update(['status' => 'completed', 'input_tokens' => $input, 'output_tokens' => $output, 'reserved_tokens' => 0, 'reserved_cost_usd' => 0,
            'model' => $model, 'cost_usd' => is_numeric($inRate) && is_numeric($outRate) ? ($input * $inRate + $output * $outRate) / 1000000 : null]);
    }
}
