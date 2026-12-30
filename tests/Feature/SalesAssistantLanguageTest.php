<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Product;
use App\Models\Profile;
use App\Models\SalesAssistant\Connection;
use App\Models\SalesAssistant\Conversation;
use App\Models\SalesAssistant\Message;
use App\Models\SalesAssistant\Settings;
use App\Models\User;
use App\Services\SalesAssistant\Assistant;
use App\Services\SalesAssistant\CustomerMessages;
use App\Services\SalesAssistant\Inbox;
use App\Services\SalesAssistant\LanguagePolicy;
use App\Services\SalesAssistant\Providers\ProviderFailure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SalesAssistantLanguageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['sales_assistant.enabled' => true, 'sales_assistant.simulator' => true,
            'sales_assistant.ai_provider' => 'openai', 'sales_assistant.whatsapp_provider' => 'meta',
            'sales_assistant.openai.key' => 'fixture-only', 'sales_assistant.openai.model' => 'existing-model-fixture']);
        Queue::fake();
        Http::preventStrayRequests();
    }

    private function conversation(string $language = 'en', string $tone = 'professional'): Conversation
    {
        $plan = Plan::firstOrCreate(['slug' => 'language-test'], ['name' => 'Language test', 'features' => ['whatsapp_ai' => true], 'limits' => ['whatsapp_responses' => 1000, 'whatsapp_tokens' => 5000000]]);
        $owner = User::factory()->create(['plan_id' => $plan->id]);
        Profile::create(['user_id' => $owner->id, 'slug' => 'language-'.$owner->id, 'display_name' => 'The Everyday Store']);
        Settings::create(['user_id' => $owner->id, 'enabled' => true, 'language_preference' => $language, 'tone' => $tone, 'name' => 'Ada', 'response_length' => 'medium', 'instructions' => 'Keep the boutique voice calm and respectful.']);
        $connection = Connection::create(['user_id' => $owner->id, 'provider' => 'meta', 'status' => 'connected', 'phone_number_id' => 'fixture-'.$owner->id, 'waba_id' => 'fixture-waba-'.$owner->id, 'access_token' => 'fixture-token']);

        return Conversation::create(['user_id' => $owner->id, 'connection_id' => $connection->id, 'customer_key' => '2348000'.$owner->id, 'last_customer_at' => now()]);
    }

    private function inbound(Conversation $conversation, string $text): Message
    {
        return app(Inbox::class)->message($conversation->connection, ['id' => 'language-'.str()->uuid(), 'from' => $conversation->customer_key, 'type' => 'text', 'text' => ['body' => $text], 'timestamp' => now()->timestamp]);
    }

    private function response(string $text): array
    {
        return ['model' => 'existing-model-fixture', 'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => $text]]]], 'usage' => ['input_tokens' => 10, 'output_tokens' => 10]];
    }

    public function test_fixed_languages_override_input_language_without_changing_model_tone_or_call_count(): void
    {
        foreach (['en' => ['Abeg, wetin una get for sale?', 'Reply in English'], 'pcm' => ['Could you show me the available products?', 'Reply in natural Nigerian Pidgin']] as $language => [$text, $instruction]) {
            $conversation = $this->conversation($language, 'luxury');
            Http::fake(['api.openai.com/v1/responses' => Http::response($this->response('Fixture reply.'))]);
            $reply = app(Assistant::class)->reply($conversation, $this->inbound($conversation, $text));
            $this->assertSame('Fixture reply.', $reply);
            Http::assertSentCount(1);
            Http::assertSent(fn ($request) => $request['model'] === 'existing-model-fixture'
                && str_contains($request['instructions'], $instruction)
                && str_contains($request['instructions'], 'Tone: luxury')
                && str_contains($request['instructions'], 'Response length: medium')
                && str_contains($request['instructions'], 'boutique voice calm and respectful')
                && str_contains($request['instructions'], 'Keep product names, prices, currencies')
                && $request['max_output_tokens'] === config('sales_assistant.openai.max_output_tokens')
                && $request['store'] === false && $request['parallel_tool_calls'] === false);
        }
    }

    public function test_auto_switches_both_directions_and_uses_existing_history_without_detection_calls(): void
    {
        $conversation = $this->conversation('auto');
        $other = $this->conversation('pcm');
        $this->inbound($other, 'FOREIGN PRIVATE CUSTOMER MESSAGE');
        $requests = [];
        Http::fake(function ($request) use (&$requests) {
            $requests[] = $request->data();

            return Http::response($this->response('Fixture answer.'));
        });
        foreach (['Abeg show me wetin una get', 'Could you tell me the delivery options?', 'I wan buy this one, how much e dey?'] as $text) {
            $source = $this->inbound($conversation, $text);
            app(Assistant::class)->reply($conversation, $source);
            Message::create(['user_id' => $conversation->user_id, 'conversation_id' => $conversation->id, 'direction' => 'outbound', 'actor' => 'ai', 'type' => 'text', 'body' => 'Fixture answer.', 'status' => 'accepted', 'idempotency_key' => 'fixture-reply:'.$source->id]);
        }
        Http::assertSentCount(3);
        foreach ($requests as $index => $request) {
            $this->assertStringContainsString('Detect the language of the latest substantive customer message', $request['instructions']);
            $this->assertStringContainsString('adapt when the customer switches', $request['instructions']);
            $this->assertStringNotContainsString('FOREIGN PRIVATE', json_encode($request));
            $this->assertSame('existing-model-fixture', $request['model']);
            $this->assertLessThanOrEqual(9, count($request['input'])); // Existing eight-message history plus current source, if needed.
            $this->assertSame(['Abeg show me wetin una get', 'Could you tell me the delivery options?', 'I wan buy this one, how much e dey?'][$index], end($request['input'])['content']);
        }
        $this->assertStringContainsString('continue in Nigerian Pidgin', $requests[0]['instructions']);
        $this->assertStringContainsString('continue in English', $requests[1]['instructions']);
        $this->assertStringContainsString('continue in Nigerian Pidgin', $requests[2]['instructions']);
        $this->assertDatabaseHas('sales_settings', ['user_id' => $conversation->user_id, 'language_preference' => 'auto']);
    }

    public function test_backend_auto_language_is_conversation_scoped_and_retained_across_checkout_commands(): void
    {
        $policy = app(LanguagePolicy::class);
        $pidgin = $this->conversation('auto');
        $english = $this->conversation('auto');
        $this->inbound($pidgin, 'Abeg I wan buy this guide');
        $this->inbound($english, 'Could you help me with my order?');
        $command = $this->inbound($pidgin, 'CONFIRM A1B2C3D4E5');
        // A later queued English message must not affect an older source turn.
        $switch = $this->inbound($pidgin, 'Please continue in English');
        $this->assertSame('pcm', $policy->localeFor($pidgin, $command));
        $this->assertSame('en', $policy->localeFor($pidgin, $switch));
        $this->assertSame('en', $policy->localeFor($english, $this->inbound($english, 'Okay')));
        $this->assertSame('pcm', $policy->localeFor($pidgin, $this->inbound($pidgin, 'Reply in Nigerian Pidgin')));
        $this->assertSame('pcm', $policy->localeFor($pidgin, $this->inbound($pidgin, 'How much?')));
        Http::assertNothingSent();
    }

    public function test_mixed_messages_are_understood_as_context_and_fixed_business_choice_still_wins(): void
    {
        $policy = app(LanguagePolicy::class);
        $this->assertSame('pcm', $policy->forText('auto', 'Abeg, can you check if the Blue Guide dey available?'));
        $this->assertSame('en', $policy->forText('en', 'Abeg, can you check if Blue Guide dey available?'));
        $this->assertSame('pcm', $policy->forText('pcm', 'Please reply in English.'));
        $this->assertSame('en', $policy->forText('auto', 'Could you show me the guide?', ['Abeg show products']));
        $this->assertSame('pcm', $policy->forText('auto', 'DETAILS Buyer | buyer@example.test | | digital', ['Abeg show products']));
        $this->assertSame('en', $policy->forText('not-supported', 'Abeg show products'));
        Http::assertNothingSent();
    }

    public static function languages(): array
    {
        return [['en'], ['pcm'], ['auto']];
    }

    #[DataProvider('languages')]
    public function test_recommendation_and_inventory_tools_keep_authoritative_names_prices_and_stock_in_all_languages(string $language): void
    {
        $conversation = $this->conversation($language);
        $product = Product::create(['user_id' => $conversation->user_id, 'name' => 'The Original Blue Guide', 'slug' => 'blue-guide', 'type' => 'digital', 'price' => 31000, 'stock' => 4, 'currency' => 'NGN', 'is_active' => true]);
        $source = $this->inbound($conversation, 'Abeg check Blue Guide, e dey available?');
        foreach (['recommend_products' => ['query' => 'Blue Guide'], 'check_inventory' => ['product_id' => $product->id]] as $tool => $arguments) {
            Http::swap(new Factory);
            Http::preventStrayRequests();
            $outputs = [];
            Http::fake(function ($request) use (&$outputs, $tool, $arguments) {
                $outputs[] = $request->data();
                if (count($outputs) === 1) {
                    return Http::response(['output' => [['type' => 'function_call', 'call_id' => 'language-call', 'name' => $tool, 'arguments' => json_encode($arguments)]]]);
                }

                return Http::response($this->response('The Original Blue Guide — NGN 31,000.'));
            });
            $this->assertSame('The Original Blue Guide — NGN 31,000.', app(Assistant::class)->reply($conversation, $source));
            Http::assertSentCount(2);
            $toolOutput = json_decode(collect($outputs[1]['input'])->firstWhere('type', 'function_call_output')['output'], true);
            $fact = $tool === 'recommend_products' ? $toolOutput['products'][0] : $toolOutput;
            $this->assertSame('The Original Blue Guide', $fact['name']);
            $this->assertSame(31000, $fact['price']);
            $this->assertSame(4, $fact['stock']);
            $this->assertSame('NGN', $fact['currency']);
            $this->assertSame($outputs[0]['instructions'], $outputs[1]['instructions']);
            $this->assertSame('existing-model-fixture', $outputs[1]['model']);
        }
        $this->assertSame(4, $product->fresh()->stock);
    }

    public function test_foreign_conversation_sources_are_rejected_before_provider_use(): void
    {
        $owner = $this->conversation('en');
        $other = $this->conversation('pcm');
        $source = $this->inbound($other, 'Abeg show products');
        try {
            app(Assistant::class)->reply($owner, $source);
            $this->fail('A foreign customer message was accepted.');
        } catch (ProviderFailure $failure) {
            $this->assertSame('invalid_conversation_context', $failure->reason);
        }
        try {
            app(LanguagePolicy::class)->localeFor($owner, $source);
            $this->fail('A foreign language context was accepted.');
        } catch (\InvalidArgumentException) {
            $this->assertTrue(true);
        }
        Http::assertNothingSent();
    }

    #[DataProvider('languages')]
    public function test_local_simulator_uses_saved_language_and_auto_switches_without_provider_requests(string $language): void
    {
        $conversation = $this->conversation($language);
        $conversation->connection->update(['provider' => 'mock']);
        config(['sales_assistant.simulator_ai_provider' => 'mock']);
        $reply = app(Assistant::class)->reply($conversation, $this->inbound($conversation, 'Abeg, wetin una get?'));
        $this->assertStringStartsWith($language === 'en' ? 'I couldn’t find' : 'I no see product', $reply);
        $reply = app(Assistant::class)->reply($conversation, $this->inbound($conversation, 'Could you show me the products?'));
        $this->assertStringStartsWith($language === 'pcm' ? 'I no see product' : 'I couldn’t find', $reply);
        Http::assertNothingSent();
    }

    public function test_pidgin_checkout_history_stays_private_and_language_does_not_add_an_api_turn(): void
    {
        $conversation = $this->conversation('pcm');
        $quote = app(CustomerMessages::class)->checkout($conversation, ['items' => [['name' => 'Original Guide', 'quantity' => 1, 'total' => 31000]], 'subtotal' => 31000], ['shipping' => 0, 'total' => 31000, 'code' => 'A1B2C3D4E5'], ['name' => 'PRIVATE BUYER NAME', 'email' => 'private-buyer@example.test', 'address' => 'PRIVATE STREET ADDRESS', 'method' => 'delivery']);
        Message::create(['user_id' => $conversation->user_id, 'conversation_id' => $conversation->id, 'direction' => 'outbound', 'actor' => 'ai', 'type' => 'text', 'body' => $quote, 'status' => 'accepted', 'idempotency_key' => 'private-quote-fixture']);
        Http::fake(['api.openai.com/v1/responses' => Http::response($this->response('Fixture answer.'))]);
        app(Assistant::class)->reply($conversation, $this->inbound($conversation, 'Wetin I go do next?'));
        Http::assertSentCount(1);
        Http::assertSent(function ($request) {
            $input = json_encode($request['input']);

            return str_contains($input, 'backend sent a checkout summary') && ! str_contains($input, 'PRIVATE BUYER') && ! str_contains($input, 'PRIVATE STREET') && ! str_contains($input, 'private-buyer');
        });
    }
}
