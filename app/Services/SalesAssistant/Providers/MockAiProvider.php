<?php

namespace App\Services\SalesAssistant\Providers;

class MockAiProvider implements AiProvider
{
    public function respond(array $input, array $tools, string $instructions): array
    {
        $last = end($input);
        if (($last['type'] ?? '') === 'function_call_output') {
            $result = json_decode($last['output'], true) ?? [];
            if (isset($result['error'])) {
                $reply = $result['error'];
            } elseif (isset($result['products'])) {
                $reply = $result['products'] ? collect($result['products'])->map(fn ($p) => '#'.$p['id'].' '.$p['name'].' — '.$p['currency'].' '.number_format($p['price']).($p['stock'] === 0 ? ' (unavailable)' : '').($p['url'] ? "\n".$p['url'] : ''))->join("\n\n")."\n\nTo try checkout, send ADD <product ID> <quantity>." : 'I couldn’t find a matching product. Please describe what you need or ask for a human.';
            } elseif (isset($result['items'])) {
                $reply = 'Your cart contains '.count($result['items']).' product(s). Subtotal: NGN '.number_format($result['subtotal']).'. '.(! $result['email_supplied'] ? 'Send DETAILS Name | email@example.com | address | delivery or pickup or digital | zone.' : 'Send CHECKOUT to review your order.');
            } elseif (isset($result['name'])) {
                $reply = $result['name'].': '.($result['description'] ?? 'Ask the merchant for more information.');
            } else {
                $reply = json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }

            return $this->text($reply);
        }
        $text = (string) ($last['content'] ?? '');
        if (preg_match('/^ADD\s+(\d+)\s+(\d+)$/i', trim($text), $m)) {
            return $this->call('add_to_cart', ['product_id' => (int) $m[1], 'quantity' => (int) $m[2]]);
        }
        if (preg_match('/^REMOVE\s+(\d+)$/i', trim($text), $m)) {
            return $this->call('remove_from_cart', ['product_id' => (int) $m[1]]);
        }
        if (preg_match('/^DETAILS\s+(.+)$/is', trim($text), $m)) {
            $parts = array_map('trim', explode('|', $m[1]));

            return $this->call('update_cart', ['name' => $parts[0] ?? null, 'email' => $parts[1] ?? null, 'address' => ($parts[2] ?? '') ?: null, 'method' => ($parts[3] ?? '') ?: null, 'zone' => ($parts[4] ?? '') ?: null]);
        }
        if (preg_match('/^(checkout|place order|create order)$/i', trim($text))) {
            return $this->call('create_order', []);
        }
        if (preg_match('/\b(my cart|view cart)\b/i', $text)) {
            return $this->call('get_cart', []);
        }
        if (preg_match('/\b(refund|policy|hours|delivery)\b/i', $text)) {
            return $this->call('get_business_policies', ['query' => mb_substr($text, 0, 200)]);
        }
        if (preg_match('/^(hi|hello|hey)[!. ]*$/i', trim($text))) {
            return $this->text('Hi, I’m your business’s AI sales assistant. How can I help? Ask to see products, or ask for a human anytime.');
        }

        return $this->call('search_products', ['query' => mb_substr($text, 0, 200)]);
    }

    private function text(string $text): array
    {
        return ['model' => 'mock', 'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => $text]]]], 'usage' => ['input_tokens' => 0, 'output_tokens' => 0]];
    }

    private function call(string $name, array $args): array
    {
        return ['model' => 'mock', 'output' => [['type' => 'function_call', 'call_id' => 'mock-call', 'name' => $name, 'arguments' => json_encode((object) $args)]], 'usage' => ['input_tokens' => 0, 'output_tokens' => 0]];
    }
}
