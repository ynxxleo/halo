<?php

namespace Tests\Feature;

use App\Models\HaloAssistantMessage;
use App\Models\Order;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AccountBusinessIntentsTest extends TestCase
{
    use RefreshDatabase;

    private string $previousTimezone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousTimezone = date_default_timezone_get();
        date_default_timezone_set('UTC');
        config(['services.openai.key' => null, 'app.timezone' => 'UTC']);
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->previousTimezone);
        parent::tearDown();
    }

    private function owner(): User
    {
        $user = User::factory()->create();
        Profile::create(['user_id' => $user->id, 'slug' => 'owner-'.$user->id, 'display_name' => $user->name]);
        return $user;
    }

    private function sale(User $owner, string $number, string $date, string $payment = 'paid', int $total = 12500): Order
    {
        $order = Order::create(['seller_id' => $owner->id, 'number' => $number, 'email' => 'buyer@example.test', 'status' => 'confirmed', 'payment_status' => $payment, 'fulfillment_status' => 'processing', 'currency' => 'NGN', 'subtotal' => $total, 'total' => $total]);
        $order->forceFill(['created_at' => $date])->save();
        $order->items()->create(['name' => 'Item '.$number, 'quantity' => 2, 'unit_price' => (int) ($total / 2), 'total' => $total]);
        return $order;
    }

    public function test_recent_sales_paraphrases_use_owned_paid_orders_and_actual_details(): void
    {
        $owner = $this->owner(); $other = $this->owner();
        $this->sale($owner, 'OWN-OLDER', '2026-12-25 09:00:00');
        $this->sale($owner, 'OWN-LATEST', '2026-12-27 12:35:00', 'paid', 18000);
        $this->sale($owner, 'OWN-UNPAID', '2026-12-28 08:00:00', 'pending');
        $foreign = $this->sale($other, 'FOREIGN-PRIVATE', '2026-12-28 09:00:00');
        $foreign->update(['customer_id' => $owner->id]);
        foreach (['what is my most recent sales', 'Show my latest sale', 'What was my last sale?', 'Show recent sales', 'What did I last sell?'] as $question) {
            $response = $this->actingAs($owner)->postJson(route('halo-ai.message'), ['content' => $question])->assertOk();
            $reply = $response->json('reply');
            foreach (['OWN-LATEST', '₦18,000', '27 Dec 2026, 12:35 UTC', 'Item OWN-LATEST × 2', 'Payment: Paid', 'order: Confirmed', 'fulfilment: Processing'] as $fact) $this->assertStringContainsString($fact, $reply);
            $this->assertStringNotContainsString('OWN-UNPAID', $reply);
            $this->assertStringNotContainsString('FOREIGN-PRIVATE', $reply);
            $response->assertJsonPath('action.url', route('commerce'));
        }
        Http::assertNothingSent();
    }

    public function test_recent_orders_include_unpaid_status_and_respect_requested_count(): void
    {
        $owner = $this->owner();
        $this->sale($owner, 'PAID-OLDER', '2026-12-25 09:00:00');
        $this->sale($owner, 'PENDING-NEWEST', '2026-12-27 09:00:00', 'pending', 7000);
        foreach (['Show my latest order', 'What is my most recent order?', 'Show my last 1 orders'] as $question) {
            $reply = $this->actingAs($owner)->postJson(route('halo-ai.message'), ['content' => $question])->assertOk()->json('reply');
            $this->assertStringContainsString('PENDING-NEWEST', $reply);
            $this->assertStringContainsString('Payment: Pending', $reply);
            $this->assertStringContainsString('₦7,000', $reply);
            $this->assertStringNotContainsString('PAID-OLDER', $reply);
        }
    }

    public function test_no_paid_sales_does_not_misrepresent_unpaid_orders_or_other_accounts(): void
    {
        $owner = $this->owner();
        $this->sale($owner, 'UNPAID-ONLY', '2026-12-27 09:00:00', 'pending');
        $this->sale($this->owner(), 'SOMEONE-ELSE', '2026-12-27 10:00:00');
        $this->actingAs($owner)->postJson(route('halo-ai.message'), ['content' => 'What is my most recent sales?'])->assertOk()->assertJsonPath('reply', "My gee,\n\nYou do not have any paid sales recorded yet. Unpaid orders are not counted as sales.");
    }

    public function test_recent_sales_today_and_original_currency_are_reported_without_conversion(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 28)->setTime(12, 0));
        $owner = $this->owner();
        $this->sale($owner, 'YESTERDAY', '2026-12-27 10:00:00');
        $order = $this->sale($owner, 'USD-TODAY', '2026-12-28 10:00:00', 'paid', 250);
        $order->update(['currency' => 'USD']);
        $reply = $this->actingAs($owner)->postJson(route('halo-ai.message'), ['content' => 'My latest sales today'])->assertOk()->json('reply');
        $this->assertStringContainsString('USD 250', $reply);
        $this->assertStringNotContainsString('₦250', $reply);
        $this->assertStringNotContainsString('YESTERDAY', $reply);
    }

    public function test_service_creation_paraphrases_open_native_form_without_creating_records(): void
    {
        $owner = $this->owner();
        foreach (["i’ll like to create a service", 'Help me add services', 'Set up bookings', 'I want to offer consultations', 'Create an appointment', 'Start accepting bookings'] as $question) {
            $response = $this->actingAs($owner)->postJson(route('halo-ai.message'), ['content' => $question])->assertOk()->assertJsonPath('action.url', route('bookings.index').'#new-booking-service');
            $this->assertStringContainsString('time zone', $response->json('reply'));
            $this->assertStringContainsString('haven’t created or published a service', $response->json('reply'));
        }
        $this->assertDatabaseCount('booking_services', 0);
        $this->assertDatabaseCount('products', 0);
        $this->assertDatabaseCount('halo_assistant_actions', 0);
        Http::assertNothingSent();
    }

    public function test_bookings_plan_guard_is_preserved_and_ai_endpoint_still_requires_its_plan_feature(): void
    {
        $owner = $this->owner();
        $plan = $owner->planRecord; $features = $plan->features; $features['bookings'] = false; $plan->update(['features' => $features]);
        $this->actingAs($owner)->postJson(route('halo-ai.message'), ['content' => 'Create a service'])->assertOk()->assertJsonPath('action.url', route('pricing'))->assertJsonPath('reply', fn ($reply) => str_contains($reply, 'does not include services and bookings'));
        $this->assertDatabaseCount('booking_services', 0);
        $features['halo_ai'] = false; $plan->update(['features' => $features]); $owner->unsetRelation('planRecord');
        $this->actingAs($owner)->postJson(route('halo-ai.message'), ['content' => 'My latest sale'])->assertForbidden();
    }

    public function test_account_questions_and_service_requests_do_not_advance_an_active_product_draft(): void
    {
        $owner = $this->owner();
        $this->sale($owner, 'OWN-SALE', '2026-12-27 09:00:00');
        $this->actingAs($owner)->postJson(route('halo-ai.message'), ['content' => 'Help me create a product'])->assertOk();
        $draft = $owner->haloAssistantActions()->firstOrFail();
        $this->postJson(route('halo-ai.message'), ['content' => 'What is my latest sale?'])->assertOk()->assertJsonPath('reply', fn ($reply) => str_contains($reply, 'OWN-SALE'));
        $this->postJson(route('halo-ai.message'), ['content' => 'I would like to create a service'])->assertOk()->assertJsonPath('action.url', route('bookings.index').'#new-booking-service');
        $this->assertSame('name', $draft->fresh()->step);
        $this->assertSame([], $draft->fresh()->payload);
        foreach (['Consultation product', 'skip', 'service', '15000', 'unlimited', 'skip', 'yes, publish it'] as $message) $this->postJson(route('halo-ai.message'), ['content' => $message])->assertOk();
        $this->assertDatabaseHas('products', ['user_id' => $owner->id, 'name' => 'Consultation product', 'type' => 'service', 'price' => 15000]);
        $this->assertDatabaseCount('booking_services', 0);
    }

    public function test_known_business_intents_still_use_verified_local_data_when_a_provider_is_configured(): void
    {
        config(['services.openai.key' => 'fixture-only']);
        $owner = $this->owner();
        $this->sale($owner, 'VERIFIED-OWNED-SALE', '2026-12-27 10:00:00');
        $this->actingAs($owner)->postJson(route('halo-ai.message'), ['content' => 'Show my latest sale'])->assertOk()->assertJsonPath('reply', fn ($reply) => str_contains($reply, 'VERIFIED-OWNED-SALE'));
        $this->postJson(route('halo-ai.message'), ['content' => 'Help me create a service'])->assertOk()->assertJsonPath('action.url', route('bookings.index').'#new-booking-service');
        Http::assertNothingSent();
    }

    public function test_configured_provider_history_is_preserved_without_duplicating_current_question(): void
    {
        config(['services.openai.key' => 'fixture-only', 'services.openai.model' => 'configured-model']);
        Http::fake(['api.openai.com/*' => Http::response(['output_text' => 'A useful account summary.'])]);
        $owner = $this->owner();
        HaloAssistantMessage::create(['user_id' => $owner->id, 'role' => 'user', 'content' => 'Earlier question']);
        HaloAssistantMessage::create(['user_id' => $owner->id, 'role' => 'assistant', 'content' => 'Earlier answer']);
        HaloAssistantMessage::create(['user_id' => $this->owner()->id, 'role' => 'user', 'content' => 'Foreign conversation']);
        $this->actingAs($owner)->postJson(route('halo-ai.message'), ['content' => 'Summarize my account'])->assertOk()->assertJsonPath('reply', "My gee,\n\nA useful account summary.");
        Http::assertSent(function ($request) {
            $contents = array_column($request['input'], 'content');
            return $request['model'] === 'configured-model' && count(array_keys($contents, 'Summarize my account', true)) === 1 && array_slice($contents, -3) === ['Earlier question', 'Earlier answer', 'Summarize my account'] && !in_array('Foreign conversation', $contents, true);
        });
    }
}
