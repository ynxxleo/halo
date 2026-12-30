<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AssistantVoiceTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): User
    {
        config(['services.openai.key' => null]);
        Http::preventStrayRequests();
        $user = User::factory()->create(['name' => 'King Creator']);
        Profile::create(['user_id' => $user->id, 'display_name' => 'King', 'slug' => 'voice-'.$user->id]);
        return $user;
    }

    public function test_local_replies_address_the_user_and_save_the_same_text(): void
    {
        $user = $this->owner();
        Order::create(['seller_id' => $user->id, 'email' => 'buyer@example.test', 'status' => 'completed', 'payment_status' => 'paid', 'fulfillment_status' => 'delivered', 'currency' => 'NGN', 'subtotal' => 31000, 'total' => 31000]);
        foreach (['Hello', 'How much have I made?', 'Did I make sales today?', 'Show my latest sale', 'Help me create a service', 'Help me create a product'] as $question) {
            $reply = $this->actingAs($user)->postJson(route('halo-ai.message'), ['content' => $question])->assertOk()->json('reply');
            $this->assertSame(1, preg_match_all('/\bmy gee\b/iu', $reply));
            $this->assertSame($reply, $user->haloAssistantMessages()->where('role', 'assistant')->latest('id')->firstOrFail()->content);
            $this->assertStringNotContainsString('King', $reply);
            if ($question === 'How much have I made?') $this->assertStringContainsString('₦31,000', $reply);
        }
        Http::assertNothingSent();
    }

    public function test_product_creation_uses_the_voice_without_changing_saved_product_fields(): void
    {
        $user = $this->owner();
        foreach (['Help me create a product', 'Creator Planner', 'A planner for my next launch', 'digital', '31000', 'unlimited', 'skip', 'yes, publish it'] as $question) {
            $reply = $this->actingAs($user)->postJson(route('halo-ai.message'), ['content' => $question])->assertOk()->json('reply');
            $this->assertSame(1, preg_match_all('/\bmy gee\b/iu', $reply));
        }
        $this->assertDatabaseHas('products', ['user_id' => $user->id, 'name' => 'Creator Planner', 'description' => 'A planner for my next launch', 'price' => 31000]);
        $this->assertStringContainsString('Done, my gee', $reply);
        $this->assertStringContainsString('₦31,000', $reply);
    }

    public function test_provider_receives_tone_guidance_and_existing_address_is_not_duplicated(): void
    {
        $user = $this->owner();
        config(['services.openai.key' => 'fixture-only']);
        Http::fake(['api.openai.com/*' => Http::response(['output_text' => 'Your next step is a clear call to action, my gee.'])]);
        $reply = $this->actingAs($user)->postJson(route('halo-ai.message'), ['content' => 'Suggest a next step for my page'])->assertOk()->json('reply');
        $this->assertSame('Your next step is a clear call to action, my gee.', $reply);
        Http::assertSent(fn ($request) => str_contains($request['instructions'], '“my gee”') && !str_contains($request['instructions'], 'Address the user by first name'));
    }

    public function test_provider_fallback_address_preserves_markdown_numbers_and_urls(): void
    {
        $user = $this->owner();
        config(['services.openai.key' => 'fixture-only']);
        $content = "## Your plan\n\n- Keep ₦31,000.50 unchanged.\n- Share https://example.test/my-gee?amount=31000.50";
        Http::fake(['api.openai.com/*' => Http::response(['output_text' => $content])]);
        $reply = $this->actingAs($user)->postJson(route('halo-ai.message'), ['content' => 'Suggest a plan for my page'])->assertOk()->json('reply');
        $this->assertSame("My gee,\n\n".$content, $reply);
    }

    public function test_transaction_download_keeps_its_data_format_without_the_chat_salutation(): void
    {
        $user = $this->owner();
        $reply = $this->actingAs($user)->postJson(route('halo-ai.message'), ['content' => 'Download my transaction report'])->assertOk()->json('reply');
        $this->assertStringContainsString('my gee', mb_strtolower($reply));
        $csv = $this->get(route('halo-ai.transactions'))->assertOk()->streamedContent();
        $this->assertStringStartsWith('Order,Date,', $csv);
        $this->assertStringNotContainsString('my gee', mb_strtolower($csv));
    }
}
