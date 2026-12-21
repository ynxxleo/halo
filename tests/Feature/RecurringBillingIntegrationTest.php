<?php

namespace Tests\Feature;

use App\Models\{Plan, PlanSubscription, Profile, RecurringSubscription, User};
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http, Mail};
use Tests\TestCase;

class RecurringBillingIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-01-31 12:00:00 UTC'));
        Mail::fake();
        Http::preventStrayRequests();
        config(['services.payments.driver' => 'paystack', 'services.paystack.secret_key' => 'sk_test_billing_integration', 'services.paystack.base_url' => 'https://api.paystack.co']);
    }

    private function fake(array $responses): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake($responses);
    }

    private function member(): User
    {
        $free = Plan::where('slug', 'free')->firstOrFail();
        $user = User::factory()->create(['plan_id' => $free->id, 'plan' => $free->slug]);
        Profile::create(['user_id' => $user->id, 'display_name' => $user->name, 'slug' => 'billing-integration-'.$user->id]);
        return $user;
    }

    private function pending(?User $user = null): array
    {
        $user ??= $this->member();
        $plan = Plan::where('slug', 'glow')->firstOrFail();
        $remotePlan = ['id' => 840, 'plan_code' => 'PLN_integration', 'amount' => $plan->price * 100, 'currency' => 'NGN', 'interval' => 'monthly', 'domain' => 'test'];
        $this->fake([
            'api.paystack.co/plan' => Http::response(['status' => true, 'data' => $remotePlan]),
            'api.paystack.co/plan/*' => Http::response(['status' => true, 'data' => $remotePlan]),
            'api.paystack.co/transaction/initialize' => Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/integration']]),
        ]);
        $this->actingAs($user)->post(route('plans.upgrade', $plan), ['billing_interval' => 'month', 'recurring_consent' => 1])
            ->assertSessionHasNoErrors()->assertRedirect('https://checkout.paystack.com/integration');
        $local = $user->planSubscriptions()->latest('id')->firstOrFail();
        $recurring = RecurringSubscription::where('plan_subscription_id', $local->id)->firstOrFail();
        return [$user, $local, $recurring];
    }

    private function charge(PlanSubscription $local, array $extra = []): array
    {
        return array_replace_recursive(['id' => 65000 + $local->id, 'reference' => $local->payment_reference,
            'status' => 'success', 'domain' => 'test', 'currency' => 'NGN', 'amount' => $local->amount * 100,
            'paid_at' => now()->toIso8601String(), 'customer' => ['customer_code' => 'CUS_'.$local->user_id],
            'plan' => ['plan_code' => 'PLN_integration'], 'subscription' => ['subscription_code' => 'SUB_'.$local->user_id]], $extra);
    }

    private function subscription(PlanSubscription $local, array $extra = []): array
    {
        return array_replace_recursive(['subscription_code' => 'SUB_'.$local->user_id, 'status' => 'active',
            'amount' => $local->amount * 100, 'customer' => ['customer_code' => 'CUS_'.$local->user_id],
            'plan' => ['plan_code' => 'PLN_integration']], $extra);
    }

    private function webhook(string $event, array $data, bool $signed = true)
    {
        $body = json_encode(compact('event', 'data'));
        return $this->call('POST', route('paystack.webhook'), [], [], [], ['CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => $signed ? hash_hmac('sha512', $body, 'sk_test_billing_integration') : 'invalid-signature'], $body);
    }

    private function active(): array
    {
        [$user, $local, $recurring] = $this->pending();
        $this->webhook('charge.success', $this->charge($local))->assertOk();
        $this->assertSame('active', $local->fresh()->status);
        return [$user->fresh(), $local->fresh(), $recurring->fresh()];
    }

    private function invoice(PlanSubscription $local): array
    {
        $start = CarbonImmutable::parse($local->ends_at);
        return ['invoice_code' => 'INV_integration', 'status' => 'success', 'paid' => true,
            'amount' => $local->amount * 100, 'period_start' => $start->toIso8601String(),
            'period_end' => $start->addMonthNoOverflow()->toIso8601String(),
            'subscription' => ['subscription_code' => 'SUB_'.$local->user_id],
            'customer' => ['customer_code' => 'CUS_'.$local->user_id],
            'transaction' => ['reference' => 'integration-renewal-'.$local->id]];
    }

    public function test_signed_webhook_activates_and_renews_once_even_when_subscription_event_arrives_first(): void
    {
        [$user, $local, $recurring] = $this->pending();
        $charge = $this->charge($local);
        $this->webhook('charge.success', $charge, false)->assertUnauthorized();
        $this->assertSame('pending', $local->fresh()->status);
        $this->assertSame('free', $user->fresh()->plan);
        $this->webhook('subscription.create', $this->subscription($local))->assertOk();
        $this->assertNull($recurring->fresh()->provider_subscription_code);
        $this->assertFalse($user->fresh()->hasPlanFeature('commerce'));
        $this->webhook('charge.success', $charge)->assertOk();
        $this->assertSame('active', $local->fresh()->status);
        $this->assertSame('active', $recurring->fresh()->status);
        $this->assertSame('SUB_'.$user->id, $recurring->fresh()->provider_subscription_code);
        $this->assertSame('2026-02-28 12:00:00', $local->fresh()->ends_at->utc()->format('Y-m-d H:i:s'));
        $this->assertTrue($user->fresh()->hasPlanFeature('commerce'));
        $this->webhook('charge.success', $charge)->assertOk();
        $this->assertSame(1, DB::table('recurring_billing_receipts')->where('kind', 'initial')->count());

        $local->refresh();
        $invoice = $this->invoice($local);
        $this->travelTo(CarbonImmutable::parse($local->ends_at));
        $renewalCharge = $this->charge($local, ['reference' => $invoice['transaction']['reference']]);
        $this->fake(['api.paystack.co/transaction/verify/*' => Http::response(['status' => true, 'data' => $renewalCharge])]);
        $originalEnd = $local->ends_at->copy();
        $this->webhook('charge.success', $renewalCharge)->assertOk();
        $this->assertTrue($local->fresh()->ends_at->equalTo($originalEnd));
        $this->webhook('invoice.update', $invoice, false)->assertUnauthorized();
        Http::assertNothingSent();
        $this->webhook('invoice.update', $invoice)->assertOk();
        $this->assertSame('2026-03-28 12:00:00', $local->fresh()->ends_at->utc()->format('Y-m-d H:i:s'));
        $this->webhook('invoice.update', $invoice)->assertOk();
        $this->assertSame(1, DB::table('recurring_billing_receipts')->where('kind', 'renewal')->count());
        Http::assertSentCount(1);
    }

    public function test_delayed_first_payment_activation_uses_paid_at_instead_of_the_webhook_arrival_time(): void
    {
        [$user, $local, $recurring] = $this->pending();
        $charge = $this->charge($local);
        $this->travelTo(CarbonImmutable::parse('2026-02-06 12:00:00 UTC'));
        $this->webhook('charge.success', $charge)->assertOk();
        $this->assertSame('2026-01-31 12:00:00', $local->fresh()->starts_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-02-28 12:00:00', $local->fresh()->ends_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-01-31 12:00:00', $recurring->fresh()->initial_paid_at->utc()->format('Y-m-d H:i:s'));
        $this->assertTrue($user->fresh()->hasPlanFeature('commerce'));
    }

    public function test_invalid_initial_payment_date_cannot_activate_the_account(): void
    {
        [$user, $local, $recurring] = $this->pending();
        foreach ([null, '', 'not-a-date', now()->addDay()->toIso8601String(), now()->subDay()->toIso8601String()] as $paidAt) {
            $this->webhook('charge.success', $this->charge($local, ['paid_at' => $paidAt]))->assertStatus(500);
            $this->assertSame('pending', $local->fresh()->status);
            $this->assertSame('free', $user->fresh()->plan);
            $this->assertNull($recurring->fresh()->initial_paid_at);
        }
        $this->assertDatabaseCount('recurring_billing_receipts', 0);
    }

    public function test_billing_page_and_management_actions_only_expose_the_signed_in_owners_subscription(): void
    {
        [$owner, $local, $recurring] = $this->active();
        [$other, , $foreign] = $this->active();
        $this->fake([]);
        $this->actingAs($owner)->get(route('billing'))->assertOk()
            ->assertViewHas('subscriptions', fn ($records) => $records->pluck('id')->all() === [$recurring->id])
            ->assertSee(route('billing.cancel', $recurring), false)->assertDontSee(route('billing.cancel', $foreign), false)
            ->assertDontSee($recurring->credential_fingerprint)->assertDontSee($recurring->customer_code)->assertDontSee($recurring->provider_subscription_code);
        $this->post(route('billing.cancel', $foreign))->assertForbidden();
        $this->post(route('billing.manage', $foreign))->assertForbidden();
        Http::assertNothingSent();
        $this->assertSame('active', $foreign->fresh()->status);

        $url = 'https://paystack.com/manage/subscriptions/SUB_'.$owner->id.'?subscription_token=provider-token';
        $this->fake(['api.paystack.co/subscription/SUB_'.$owner->id.'/manage/link' => Http::response(['status' => true, 'data' => ['link' => $url]])]);
        $this->post(route('billing.manage', $recurring))->assertRedirect($url);
        $this->assertStringNotContainsString('provider-token', json_encode(DB::table('recurring_subscriptions')->where('id', $recurring->id)->first()));
        $this->post(route('logout'))->assertRedirect(route('home'));
        $this->get(route('billing'))->assertRedirect(route('login'));
    }

    public function test_cancellation_route_confirms_paystack_and_keeps_the_existing_paid_period(): void
    {
        [$user, $local, $recurring] = $this->active();
        $paidThrough = $local->ends_at->copy();
        $this->fake([
            'api.paystack.co/subscription/SUB_'.$user->id => Http::response(['status' => true, 'data' => $this->subscription($local, ['email_token' => 'ephemeral-token'])]),
            'api.paystack.co/subscription/disable' => Http::response(['status' => true]),
        ]);
        $this->actingAs($user)->from(route('billing'))->post(route('billing.cancel', $recurring))->assertRedirect(route('billing'))->assertSessionHasNoErrors();
        $this->assertSame('not_renewing', $recurring->fresh()->status);
        $this->assertNotNull($recurring->fresh()->cancelled_at);
        $this->assertSame('active', $local->fresh()->status);
        $this->assertTrue($local->fresh()->ends_at->equalTo($paidThrough));
        $this->assertTrue($user->fresh()->hasPlanFeature('commerce'));
        $this->assertStringNotContainsString('ephemeral-token', json_encode(DB::table('recurring_subscriptions')->first()));
        Http::assertSent(fn ($request) => $request->method() === 'POST' && $request->url() === 'https://api.paystack.co/subscription/disable' && $request['token'] === 'ephemeral-token');
        $this->webhook('subscription.create', $this->subscription($local))->assertOk();
        $this->assertSame('not_renewing', $recurring->fresh()->status);
        $this->assertTrue($local->fresh()->ends_at->equalTo($paidThrough));
    }

    public function test_failed_cancellation_and_account_deletion_leave_the_account_and_billing_unchanged(): void
    {
        [$user, $local, $recurring] = $this->active();
        $paidThrough = $local->ends_at->copy();
        $this->fake([
            'api.paystack.co/subscription/SUB_'.$user->id => Http::response(['status' => true, 'data' => $this->subscription($local, ['email_token' => 'ephemeral-token'])]),
            'api.paystack.co/subscription/disable' => Http::response(['status' => false], 503),
        ]);
        $this->actingAs($user)->from(route('billing'))->post(route('billing.cancel', $recurring))->assertRedirect(route('billing'))->assertSessionHasErrors('billing');
        $this->from(route('settings'))->delete(route('account.destroy'), ['password' => 'password'])->assertRedirect(route('settings'))->assertSessionHasErrors('billing');
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->assertDatabaseHas('profiles', ['user_id' => $user->id]);
        $this->assertSame('active', $recurring->fresh()->status);
        $this->assertNull($recurring->fresh()->cancelled_at);
        $this->assertSame('active', $local->fresh()->status);
        $this->assertTrue($local->fresh()->ends_at->equalTo($paidThrough));
    }

    public function test_account_deletion_cannot_leave_an_unresolved_checkout_charging_later(): void
    {
        [$user, $local, $recurring] = $this->pending();
        $this->fake([]);
        $this->actingAs($user)->from(route('settings'))->delete(route('account.destroy'), ['password' => 'password'])->assertRedirect(route('settings'))->assertSessionHasErrors('account');
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->assertSame('pending', $local->fresh()->status);
        $this->assertSame('pending', $recurring->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_account_is_deleted_only_after_the_provider_confirms_automatic_renewal_is_disabled(): void
    {
        [$user, $local, $recurring] = $this->active();
        $this->fake([
            'api.paystack.co/subscription/SUB_'.$user->id => Http::response(['status' => true, 'data' => $this->subscription($local, ['email_token' => 'ephemeral-token'])]),
            'api.paystack.co/subscription/disable' => Http::response(['status' => true]),
        ]);
        $this->actingAs($user)->delete(route('account.destroy'), ['password' => 'wrong-password'])->assertSessionHasErrors('password');
        Http::assertNothingSent();
        $this->delete(route('account.destroy'), ['password' => 'password'])->assertRedirect(route('home'))->assertSessionHasNoErrors();
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('profiles', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('recurring_subscriptions', ['id' => $recurring->id]);
        $this->assertDatabaseMissing('plan_subscriptions', ['id' => $local->id]);
        Http::assertSent(fn ($request) => $request->method() === 'POST' && $request->url() === 'https://api.paystack.co/subscription/disable');
    }
}
