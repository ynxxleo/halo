<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Plan;
use App\Models\PlanSubscription;
use App\Models\Profile;
use App\Models\User;
use App\Services\PaystackService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PaystackCallbackTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Http::preventStrayRequests();
        config([
            'services.payments.driver' => 'paystack',
            'services.paystack.secret_key' => 'sk_test_callback_fixture',
            'services.paystack.base_url' => 'https://api.paystack.co',
        ]);
    }

    private function pendingSubscription(?string $reference = null): PlanSubscription
    {
        $free = Plan::where('slug', 'free')->firstOrFail();
        $paid = Plan::where('slug', 'glow')->firstOrFail();
        $user = User::factory()->create([
            'plan' => $free->slug, 'plan_id' => $free->id,
            'plan_selected_at' => null, 'profile_setup_at' => null,
            'onboarding_completed_at' => null, 'onboarding_business_mode' => null,
        ]);
        Profile::create(['user_id' => $user->id, 'display_name' => $user->name, 'slug' => 'callback-'.$user->id]);

        return PlanSubscription::create([
            'user_id' => $user->id, 'plan_id' => $paid->id, 'status' => 'pending',
            'amount' => $paid->price, 'currency' => 'NGN',
            'payment_reference' => $reference ?? 'halo-plan-callback-'.$user->id,
            'starts_at' => now(),
            'metadata' => ['onboarding' => true, 'billing_interval' => $paid->billing_interval],
        ]);
    }

    private function verifiedData(PlanSubscription $subscription, array $overrides = []): array
    {
        return array_merge([
            'id' => 72654, 'status' => 'success', 'currency' => 'NGN',
            'amount' => $subscription->amount * 100, 'reference' => $subscription->payment_reference,
        ], $overrides);
    }

    private function assertStillPending(PlanSubscription $subscription): void
    {
        $this->assertSame('pending', $subscription->fresh()->status);
        $owner = $subscription->user->fresh();
        $this->assertSame(Plan::where('slug', 'free')->value('id'), $owner->plan_id);
        $this->assertNull($owner->plan_selected_at);
        $this->assertFalse($owner->hasPlanFeature('commerce'));
    }

    public function test_trxref_only_verifies_and_continues_the_owners_onboarding(): void
    {
        $subscription = $this->pendingSubscription();
        Http::fake(['api.paystack.co/transaction/verify/*' => Http::response(['status' => true, 'data' => $this->verifiedData($subscription)])]);

        $this->actingAs($subscription->user)
            ->get(route('paystack.callback', ['trxref' => $subscription->payment_reference]))
            ->assertRedirect(route('onboarding'))
            ->assertSessionHasNoErrors();

        $this->assertSame('active', $subscription->fresh()->status);
        $this->assertSame($subscription->plan_id, $subscription->user->fresh()->plan_id);
        $this->assertNotNull($subscription->user->fresh()->plan_selected_at);
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->url() === 'https://api.paystack.co/transaction/verify/'.$subscription->payment_reference);
    }

    public function test_matching_aliases_are_accepted_and_repeated_callback_does_not_extend_the_plan(): void
    {
        $subscription = $this->pendingSubscription('halo-plan.valid_ref=1-2');
        Http::fake(['api.paystack.co/transaction/verify/*' => Http::response(['status' => true, 'data' => $this->verifiedData($subscription)])]);
        $query = ['reference' => $subscription->payment_reference, 'trxref' => $subscription->payment_reference];

        $this->actingAs($subscription->user)->get(route('paystack.callback', $query))->assertRedirect(route('onboarding'));
        $started = $subscription->fresh()->starts_at->toIso8601String();
        $ends = $subscription->fresh()->ends_at->toIso8601String();
        $this->travel(3)->days();
        $this->get(route('paystack.callback', $query))->assertRedirect(route('onboarding'));

        $this->assertSame($started, $subscription->fresh()->starts_at->toIso8601String());
        $this->assertSame($ends, $subscription->fresh()->ends_at->toIso8601String());
        $this->assertSame(1, $subscription->user->planSubscriptions()->where('status', 'active')->count());
    }

    public function test_invalid_or_conflicting_callback_references_never_reach_paystack(): void
    {
        $subscription = $this->pendingSubscription();
        Http::fake();
        $invalidQueries = [
            [],
            ['reference' => ''],
            ['reference' => ['nested' => $subscription->payment_reference]],
            ['trxref' => [$subscription->payment_reference]],
            ['reference' => $subscription->payment_reference, 'trxref' => ['nested' => 'value']],
            ['reference' => $subscription->payment_reference, 'trxref' => 'another-reference'],
            ['reference' => 'bad/reference'],
            ['reference' => 'bad?reference'],
            ['reference' => "bad\nreference"],
            ['reference' => str_repeat('a', 256)],
        ];

        foreach ($invalidQueries as $query) {
            $this->get(route('paystack.callback', $query))
                ->assertRedirect(route('pricing'))
                ->assertSessionHasErrors('payment');
            $this->assertStillPending($subscription);
        }

        Http::assertNothingSent();
    }

    public function test_unknown_local_reference_does_not_make_an_external_verification_request(): void
    {
        $subscription = $this->pendingSubscription();
        Http::fake();

        $this->get(route('paystack.callback', ['reference' => 'halo-plan-unknown-fixture']))
            ->assertRedirect(route('pricing'))->assertSessionHasErrors('payment');

        Http::assertNothingSent();
        $this->assertStillPending($subscription);
    }

    public function test_verification_response_for_another_payment_cannot_activate_either_plan(): void
    {
        $requested = $this->pendingSubscription();
        $other = $this->pendingSubscription();
        Http::fake(['api.paystack.co/transaction/verify/*' => Http::response(['status' => true, 'data' => $this->verifiedData($other)])]);

        $this->actingAs($requested->user)->get(route('paystack.callback', ['reference' => $requested->payment_reference]))
            ->assertRedirect(route('onboarding.plans'))->assertSessionHasErrors('payment');

        Http::assertSentCount(1);
        $this->assertStillPending($requested);
        $this->assertStillPending($other);
    }

    public function test_connection_failure_has_one_bounded_attempt_and_leaves_payment_pending(): void
    {
        $subscription = $this->pendingSubscription();
        $attempts = 0;
        $seenOptions = [];
        Http::fake(function ($request, $options) use (&$attempts, &$seenOptions) {
            $attempts++;
            $seenOptions = $options;
            throw new ConnectionException('Fixture connection timeout');
        });

        $this->actingAs($subscription->user)->get(route('paystack.callback', ['reference' => $subscription->payment_reference]))
            ->assertRedirect(route('onboarding.plans'))->assertSessionHasErrors('payment');

        $this->assertSame(1, $attempts);
        $this->assertSame(3, $seenOptions['connect_timeout']);
        $this->assertSame(8, $seenOptions['timeout']);
        $this->assertStillPending($subscription);
    }

    public function test_provider_503_is_not_retried_by_the_browser_callback(): void
    {
        $subscription = $this->pendingSubscription();
        $attempts = 0;
        $seenOptions = [];
        Http::fake(function ($request, $options) use (&$attempts, &$seenOptions) {
            $attempts++;
            $seenOptions = $options;
            return Http::response(['status' => false, 'message' => 'Fixture unavailable'], 503);
        });

        $this->get(route('paystack.callback', ['reference' => $subscription->payment_reference]))
            ->assertRedirect(route('pricing'))->assertSessionHasErrors('payment');

        $this->assertSame(1, $attempts);
        $this->assertSame(3, $seenOptions['connect_timeout']);
        $this->assertSame(8, $seenOptions['timeout']);
        Http::assertSentCount(1);
        $this->assertStillPending($subscription);
    }

    public function test_signed_webhook_recovers_after_callback_timeout_and_replay_is_idempotent(): void
    {
        $subscription = $this->pendingSubscription();
        Http::fake(fn () => throw new ConnectionException('Fixture timeout'));
        $this->actingAs($subscription->user)->get(route('paystack.callback', ['reference' => $subscription->payment_reference]))
            ->assertRedirect(route('onboarding.plans'));
        $this->assertStillPending($subscription);

        $body = json_encode(['event' => 'charge.success', 'data' => $this->verifiedData($subscription)], JSON_THROW_ON_ERROR);
        $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $body, 'sk_test_callback_fixture')];
        $this->call('POST', route('paystack.webhook'), [], [], [], $headers, $body)->assertOk();
        $started = $subscription->fresh()->starts_at->toIso8601String();
        $ends = $subscription->fresh()->ends_at->toIso8601String();
        $this->travel(2)->days();
        $this->call('POST', route('paystack.webhook'), [], [], [], $headers, $body)->assertOk();

        $this->assertSame('active', $subscription->fresh()->status);
        $this->assertSame($subscription->plan_id, $subscription->user->fresh()->plan_id);
        $this->assertNotNull($subscription->user->fresh()->plan_selected_at);
        $this->assertSame($started, $subscription->fresh()->starts_at->toIso8601String());
        $this->assertSame($ends, $subscription->fresh()->ends_at->toIso8601String());
        $this->assertSame(1, $subscription->user->planSubscriptions()->where('status', 'active')->count());
    }

    public function test_known_store_order_callback_keeps_its_existing_success_redirect(): void
    {
        $seller = User::factory()->create();
        $order = Order::create([
            'seller_id' => $seller->id, 'email' => 'buyer@example.test',
            'subtotal' => 2000, 'total' => 2000, 'payment_status' => 'processing',
            'payment_reference' => 'halo-order-callback-fixture',
        ]);
        Http::fake(['api.paystack.co/transaction/verify/*' => Http::response(['status' => true, 'data' => [
            'id' => 72655, 'status' => 'success', 'currency' => 'NGN',
            'reference' => $order->payment_reference, 'amount' => 200000,
        ]])]);

        $this->get(route('paystack.callback', ['trxref' => $order->payment_reference]))
            ->assertRedirect(route('order.success', $order))->assertSessionHasNoErrors();

        $this->assertSame('paid', $order->fresh()->payment_status);
        Http::assertSentCount(1);
    }

    public function test_general_worker_verification_keeps_its_existing_timeout_and_retry_behavior(): void
    {
        $attempts = 0;
        Http::fake(function ($request, $options) use (&$attempts) {
            $attempts++;
            $this->assertSame(25, $options['timeout']);
            return $attempts === 1
                ? Http::response(['status' => false], 503)
                : Http::response(['status' => true, 'data' => ['reference' => 'worker-ref', 'status' => 'success']]);
        });

        $data = app(PaystackService::class)->verify('worker-ref');

        $this->assertSame('worker-ref', $data['reference']);
        $this->assertSame(2, $attempts);
        Http::assertSentCount(2);
    }

    public function test_general_worker_no_retry_option_keeps_its_existing_twenty_second_timeout(): void
    {
        $attempts = 0;
        Http::fake(function ($request, $options) use (&$attempts) {
            $attempts++;
            $this->assertSame(20, $options['timeout']);
            return Http::response(['status' => true, 'data' => ['reference' => 'worker-ref', 'status' => 'success']]);
        });

        $this->assertSame('worker-ref', app(PaystackService::class)->verify('worker-ref', false)['reference']);
        $this->assertSame(1, $attempts);
    }
}
