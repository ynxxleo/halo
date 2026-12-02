<?php

namespace App\Services\SalesAssistant\Providers;

use App\Models\SalesAssistant\PlatformSettings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class OpenAiProvider implements AiProvider
{
    public function respond(array $input, array $tools, string $instructions): array
    {
        $model = data_get(PlatformSettings::find(1)?->values, 'model') ?: config('sales_assistant.openai.model');
        if (! config('sales_assistant.openai.key') || ! $model) {
            throw new ProviderFailure('openai_not_configured');
        }
        try {
            $response = Http::withToken(config('sales_assistant.openai.key'))->acceptJson()->timeout(config('sales_assistant.http_timeout'))
                ->post('https://api.openai.com/v1/responses', ['model' => $model, 'store' => false, 'instructions' => $instructions,
                    'input' => $input, 'tools' => $tools, 'parallel_tool_calls' => false, 'max_output_tokens' => config('sales_assistant.openai.max_output_tokens')]);
        } catch (ConnectionException) {
            throw new ProviderFailure('openai_connection_failed', true);
        }
        if ($response->failed()) {
            throw new ProviderFailure('openai_http_'.$response->status(), $response->status() === 429 || $response->serverError());
        }
        $data = $response->json();
        if (! is_array($data) || ! isset($data['output'])) {
            throw new ProviderFailure('openai_invalid_response');
        }

        return $data;
    }
}
