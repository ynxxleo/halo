<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Profile;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AccountRevenueIntentsTest extends TestCase
{
    use RefreshDatabase;

    private CarbonImmutable $end;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.openai.key' => null, 'app.timezone' => 'Africa/Lagos']);
        Http::preventStrayRequests();
        $this->travelTo(CarbonImmutable::parse('2027-03-31 12:00:00', 'Africa/Lagos'));
        $this->end = CarbonImmutable::now('Africa/Lagos');
    }

    private function owner(): User
    {
        $owner = User::factory()->create();
        Profile::create(['user_id' => $owner->id, 'slug' => 'revenue-owner-'.$owner->id, 'display_name' => $owner->name]);
        return $owner;
    }

    private function order(User $owner, int $amount, CarbonImmutable $when, string $payment = 'paid', string $currency = 'NGN'): Order
    {
        $order = Order::create(['seller_id' => $owner->id, 'email' => 'buyer@example.test', 'status' => 'completed', 'payment_status' => $payment, 'fulfillment_status' => 'delivered', 'currency' => $currency, 'subtotal' => $amount, 'total' => $amount]);
        $order->forceFill(['created_at' => $when])->save();
        return $order;
    }

    public function test_screenshot_revenue_question_uses_paid_owned_bounded_data_without_changing_the_product_draft(): void
    {
        $owner = $this->owner(); $start = $this->end->subDays(30);
        $this->order($owner, 100, $start);
        $this->order($owner, 200, $this->end);
        $this->order($owner, 300, $this->end->subDay());
        $this->order($owner, 40000, $start->subSecond());
        $this->order($owner, 50000, $this->end->addSecond());
        $this->order($owner, 60000, $this->end->subDay(), 'pending');
        $this->order($owner, 70000, $this->end->subDay(), 'refunded');
        $foreign = $this->order($this->owner(), 80000, $this->end->subDay());
        $foreign->update(['customer_id' => $owner->id]);
        $this->actingAs($owner)->postJson(route('halo-ai.message'), ['content' => 'Help me create a product'])->assertOk();
        $draft = $owner->haloAssistantActions()->firstOrFail();
        $ordersBefore = Order::orderBy('id')->get()->toArray();
        $reply = $this->postJson(route('halo-ai.message'), ['content' => 'can you tell me how much i have made in the last 30 days'])->assertOk()->json('reply');
        foreach (['**₦600**', 'the last 30 days', '**3 paid orders**', '01 Mar 2027, 12:00:00 WAT', '31 Mar 2027, 12:00:00 WAT', 'order date', 'my gee'] as $fact) $this->assertStringContainsString($fact, $reply);
        $this->assertSame(1, substr_count($reply, 'my gee'));
        $this->assertSame('name', $draft->fresh()->step);
        $this->assertSame([], $draft->fresh()->payload);
        $this->assertDatabaseCount('products', 0);
        $this->assertEquals($ordersBefore, Order::orderBy('id')->get()->toArray());
        Http::assertNothingSent();
    }

    public function test_rolling_week_and_month_requests_have_exact_boundaries_including_month_end(): void
    {
        $periods = [
            ['How much have I earned in the last week?', $this->end->subWeek()],
            ['Show my revenue for the past two weeks', $this->end->subWeeks(2)],
            ['Tell me my income in the last month', $this->end->subMonthNoOverflow()],
            ['Calculate my revenue for the last 3 months', $this->end->subMonthsNoOverflow(3)],
            ['What is my revenue for the last thirty days?', $this->end->subDays(30)],
        ];
        foreach ($periods as [$question, $start]) {
            $owner = $this->owner();
            $this->order($owner, 1250, $start);
            $this->order($owner, 99000, $start->subSecond());
            $reply = $this->actingAs($owner)->postJson(route('halo-ai.message'), ['content' => $question])->assertOk()->json('reply');
            $this->assertStringContainsString('**₦1,250**', $reply);
            $this->assertStringContainsString($start->format('d M Y, H:i:s T'), $reply);
            $this->assertStringNotContainsString('₦100,250', $reply);
        }
    }

    public function test_all_time_totals_still_exclude_unpaid_future_and_foreign_orders(): void
    {
        $owner = $this->owner();
        $this->order($owner, 1000, $this->end->subYears(15));
        $this->order($owner, 2000, $this->end);
        $this->order($owner, 30000, $this->end->addDay());
        $this->order($owner, 40000, $this->end->subDay(), 'failed');
        $this->order($this->owner(), 50000, $this->end->subDay());
        foreach (['What is my all-time revenue?', 'Show my lifetime earnings', 'How much have I made?'] as $question) {
            $reply = $this->actingAs($owner)->postJson(route('halo-ai.message'), ['content' => $question])->assertOk()->json('reply');
            $this->assertStringContainsString('**₦3,000**', $reply);
            $this->assertStringContainsString('in total', $reply);
            $this->assertStringContainsString('**2 paid orders**', $reply);
        }
    }

    public function test_currency_totals_remain_separate_and_are_not_converted_or_combined(): void
    {
        $owner = $this->owner();
        $this->order($owner, 1200, $this->end->subDay());
        $this->order($owner, 50, $this->end->subDay(), 'paid', 'USD');
        $this->order($owner, 70, $this->end->subDay(), 'paid', 'GBP');
        $reply = $this->actingAs($owner)->postJson(route('halo-ai.message'), ['content' => 'Show my revenue for the last 30 days'])->assertOk()->json('reply');
        foreach (['**₦1,200**', '**USD 50**', '**GBP 70**', 'currencies are kept separate', '**3 paid orders**'] as $fact) $this->assertStringContainsString($fact, $reply);
        $this->assertStringNotContainsString('₦1,320', $reply);
    }

    public function test_unsupported_and_compound_ranges_clarify_without_reporting_all_time_or_advancing_the_draft(): void
    {
        $owner = $this->owner();
        $this->order($owner, 345678, $this->end->subDay());
        $this->actingAs($owner)->postJson(route('halo-ai.message'), ['content' => 'Create a product'])->assertOk();
        $draft = $owner->haloAssistantActions()->firstOrFail();
        foreach (['How much have I made in the last year?', 'Show my revenue since January 1', 'What is my revenue between March 1 and March 15?', 'Compare my revenue for the last 30 days and previous 30 days', 'Show my revenue for the last 0 days', 'Show my revenue for the last 4000 days', 'Show my revenue for the last 30 days excluding weekends', 'What is my revenue tomorrow?', 'Show my revenue for the last 30 days and next 30 days', 'Show my revenue for the next 30 days', 'Show my revenue for the last 30 days and 7 days', 'Show my monthly revenue'] as $question) {
            $reply = $this->postJson(route('halo-ai.message'), ['content' => $question])->assertOk()->json('reply');
            $this->assertStringContainsString('Which reporting period should I use', $reply, $question);
            $this->assertStringNotContainsString('345,678', $reply);
            $this->assertSame('name', $draft->fresh()->step);
            $this->assertSame([], $draft->fresh()->payload);
        }
    }

    public function test_revenue_mentions_in_product_field_answers_remain_usable_and_explicit_questions_can_interrupt(): void
    {
        $owner = $this->owner();
        $this->order($owner, 500, $this->end->subDay());
        $this->actingAs($owner)->postJson(route('halo-ai.message'), ['content' => 'Help me create a product'])->assertOk();
        $this->postJson(route('halo-ai.message'), ['content' => 'Revenue Playbook'])->assertOk();
        $description = 'A guide to revenue and what I made in the last 30 days';
        $this->postJson(route('halo-ai.message'), ['content' => $description])->assertOk();
        $draft = $owner->haloAssistantActions()->firstOrFail();
        $payload = $draft->payload;
        $this->assertSame($description, $payload['description']);
        $this->assertSame('type', $draft->step);
        $this->postJson(route('halo-ai.message'), ['content' => 'How much have I made in the last 30 days?'])->assertOk()->assertJsonPath('reply', fn ($reply) => str_contains($reply, '**₦500**'));
        $this->assertSame('type', $draft->fresh()->step);
        $this->assertSame($payload, $draft->fresh()->payload);
        $this->postJson(route('halo-ai.message'), ['content' => 'digital'])->assertOk();
        $this->assertSame('price', $draft->fresh()->step);
    }

    public function test_financial_words_in_copywriting_and_product_creation_requests_are_not_account_queries(): void
    {
        $owner = $this->owner();
        $this->order($owner, 25000, $this->end->subDay());
        $intents = app(\App\Services\AccountBusinessIntents::class);
        foreach (['Can you write a product description for my Revenue Playbook?', 'Can you create a product called Earn Money', 'Please draft a caption about my earnings'] as $question) {
            $this->assertNull($intents->handle($owner, $question));
        }
        $this->actingAs($owner)->postJson(route('halo-ai.message'), ['content' => 'Can you create a product called Earn Money'])->assertOk();
        $draft = $owner->haloAssistantActions()->firstOrFail();
        $this->assertSame('Earn Money', $draft->payload['name']);
        $this->assertSame('description', $draft->step);
    }

    public function test_zero_orders_and_zero_price_paid_orders_are_distinguished(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner)->postJson(route('halo-ai.message'), ['content' => 'How much have I made in the last 30 days?'])->assertOk()->assertJsonPath('reply', fn ($reply) => str_contains($reply, '**0 paid orders**'));
        $this->order($owner, 0, $this->end->subDay());
        $reply = $this->postJson(route('halo-ai.message'), ['content' => 'How much have I made in the last 30 days?'])->assertOk()->json('reply');
        $this->assertStringContainsString('**₦0**', $reply);
        $this->assertStringContainsString('**1 paid order**', $reply);
    }

    public function test_known_revenue_questions_use_no_provider_even_when_configured_and_do_not_claim_profit(): void
    {
        config(['services.openai.key' => 'fixture-only']);
        $owner = $this->owner();
        $this->order($owner, 250, $this->end->subDay());
        $this->actingAs($owner)->postJson(route('halo-ai.message'), ['content' => 'What is my revenue for the last 30 days?'])->assertOk()->assertJsonPath('reply', fn ($reply) => str_contains($reply, '**₦250**'));
        $reply = $this->postJson(route('halo-ai.message'), ['content' => 'What is my profit for the last 30 days?'])->assertOk()->json('reply');
        $this->assertStringContainsString('do not have the costs', $reply);
        $this->assertStringNotContainsString('₦250', $reply);
        Http::assertNothingSent();
    }
}
