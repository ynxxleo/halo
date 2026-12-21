<?php

namespace Tests\Feature;

use App\Models\{Plan, PlanSubscription, Profile, RecurringSubscription, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Http, Mail};
use Tests\TestCase;

class PlanBillingIntervalsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Http::preventStrayRequests();
        config(['services.payments.driver' => 'paystack', 'services.paystack.secret_key' => 'sk_test_intervals', 'services.paystack.base_url' => 'https://api.paystack.co']);
    }

    private function member(array $attributes = []): User
    {
        $free = Plan::where('slug', 'free')->firstOrFail();
        $user = User::factory()->create($attributes + ['plan' => 'free', 'plan_id' => $free->id]);
        Profile::create(['user_id' => $user->id, 'display_name' => $user->name, 'slug' => 'interval-'.$user->id]);
        return $user;
    }

    private function planData(Plan $plan, array $overrides = []): array
    {
        return array_replace(['name' => $plan->name, 'slug' => $plan->slug, 'description' => $plan->description,
            'price' => $plan->price, 'billing_interval' => $plan->billing_interval, 'features' => ['link_pages', 'commerce'],
            'is_active' => 1, 'is_featured' => 0, 'sort_order' => $plan->sort_order], $overrides);
    }

    private function fakeCheckout(int $amount, string $interval): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        $data = ['id' => 333, 'plan_code' => 'PLN_'.$interval.'_'.$amount, 'amount' => $amount * 100,
            'currency' => 'NGN', 'interval' => $interval === 'year' ? 'annually' : 'monthly', 'domain' => 'test'];
        Http::fake([
            'https://api.paystack.co/plan' => Http::response(['status' => true, 'data' => $data]),
            'https://api.paystack.co/plan/*' => Http::response(['status' => true, 'data' => $data]),
            'https://api.paystack.co/transaction/initialize' => Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/interval-test']]),
        ]);
    }

    private function checkout(User $user, Plan $plan, string $interval): PlanSubscription
    {
        $this->fakeCheckout($plan->priceForInterval($interval), $interval);
        $this->actingAs($user)->post(route('plans.upgrade', $plan), ['billing_interval' => $interval, 'recurring_consent' => 1])
            ->assertSessionHasNoErrors()->assertRedirect('https://checkout.paystack.com/interval-test');
        return $user->planSubscriptions()->latest('id')->firstOrFail();
    }

    private function paidWebhook(PlanSubscription $subscription): void
    {
        $recurring = RecurringSubscription::where('plan_subscription_id', $subscription->id)->firstOrFail();
        $body = json_encode(['event' => 'charge.success', 'data' => ['id' => 7234, 'status' => 'success', 'domain' => 'test',
            'currency' => 'NGN', 'amount' => $subscription->amount * 100, 'reference' => $subscription->payment_reference,
            'paid_at' => now()->toIso8601String(), 'customer' => ['customer_code' => 'CUS_intervaltest'],
            'plan' => ['plan_code' => $recurring->provider_plan_code], 'subscription' => ['subscription_code' => 'SUB_interval'.$subscription->id]]]);
        $this->call('POST', route('paystack.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $body, 'sk_test_intervals'),
        ], $body)->assertOk();
    }

    public function test_default_prices_offer_monthly_and_twelve_month_annual_totals(): void
    {
        foreach (['glow' => 14500, 'studio' => 38500] as $slug => $monthly) {
            $plan = Plan::where('slug', $slug)->firstOrFail();
            $this->assertSame($monthly, $plan->price);
            $this->assertSame($monthly * 12, $plan->annual_price);
            $this->assertSame(['month', 'year'], $plan->supportedBillingIntervals());
            $this->assertSame('month', $plan->defaultBillingInterval());
            $this->assertTrue($plan->canChooseBillingInterval());
            $this->assertSame($monthly, $plan->priceForInterval('month'));
            $this->assertSame($monthly * 12, $plan->priceForInterval('year'));
        }
        $free = Plan::where('slug', 'free')->firstOrFail();
        $this->assertSame(['forever'], $free->supportedBillingIntervals());
        $this->assertSame(0, $free->annual_price);
        $this->assertFalse($free->canChooseBillingInterval());
    }

    public function test_annual_migration_is_repeatable_and_preserves_custom_yearly_and_one_time_prices(): void
    {
        $monthly = Plan::create(['name' => 'Monthly custom', 'slug' => 'monthly-custom', 'price' => 8000, 'billing_interval' => 'month']);
        $yearly = Plan::create(['name' => 'Legacy annual', 'slug' => 'legacy-annual', 'price' => 90001, 'billing_interval' => 'year']);
        $lifetime = Plan::create(['name' => 'Legacy lifetime', 'slug' => 'legacy-lifetime', 'price' => 150000, 'billing_interval' => 'forever']);
        $migration = require database_path('migrations/2026_12_18_000100_add_annual_plan_prices.php');
        $migration->up();
        $this->assertSame(96000, $monthly->fresh()->annual_price);
        $monthly->update(['annual_price' => 85000]);
        $migration->up();
        $this->assertSame(85000, $monthly->fresh()->annual_price);
        $this->assertSame(['year'], $yearly->supportedBillingIntervals());
        $this->assertSame(90001, $yearly->fresh()->priceForInterval('year'));
        $this->assertFalse($yearly->supportsBillingInterval('month'));
        $this->assertSame(['forever'], $lifetime->supportedBillingIntervals());
        $this->assertSame(150000, $lifetime->fresh()->priceForInterval('forever'));
    }

    public function test_paid_explicit_intervals_require_consent_and_reject_unavailable_cycles(): void
    {
        $user = $this->member();
        $glow = Plan::where('slug', 'glow')->firstOrFail();
        foreach ([[], ['recurring_consent' => false], ['recurring_consent' => 'no']] as $data) {
            $this->actingAs($user)->post(route('plans.upgrade', $glow), ['billing_interval' => 'month'] + $data)->assertSessionHasErrors('recurring_consent');
        }
        foreach (['weekly', 'forever'] as $interval) {
            $this->post(route('plans.upgrade', $glow), ['billing_interval' => $interval, 'recurring_consent' => 1])->assertSessionHasErrors('billing_interval');
        }
        $this->post(route('plans.upgrade', Plan::where('slug', 'free')->firstOrFail()), ['billing_interval' => 'year', 'recurring_consent' => 1])->assertSessionHasErrors('billing_interval');
        $this->assertDatabaseCount('plan_subscriptions', 0);
        $this->assertDatabaseCount('recurring_subscriptions', 0);
        Http::assertNothingSent();
    }

    public function test_each_selected_interval_snapshots_its_amount_and_does_not_unlock_paid_access(): void
    {
        $plan = Plan::where('slug', 'glow')->firstOrFail();
        $plan->update(['annual_price' => 160000]);
        foreach (['month' => 14500, 'year' => 160000] as $interval => $amount) {
            $user = $this->member();
            $subscription = $this->checkout($user, $plan, $interval);
            $this->assertSame($amount, $subscription->amount);
            $this->assertSame($interval, data_get($subscription->metadata, 'billing_interval'));
            $this->assertTrue(data_get($subscription->metadata, 'recurring'));
            $this->assertSame('pending', $subscription->status);
            $this->assertSame('free', $user->fresh()->plan);
            $this->assertFalse($user->fresh()->hasPlanFeature('commerce'));
            Http::assertSent(fn ($request) => $request->url() === 'https://api.paystack.co/transaction/initialize'
                && $request['amount'] === $amount * 100 && filled($request['plan']) && $request['channels'] === ['card']);
        }
    }

    public function test_double_clicks_reuse_matching_recurring_checkout_and_do_not_reinitialize(): void
    {
        $user = $this->member();
        $plan = Plan::where('slug', 'glow')->firstOrFail();
        $subscription = $this->checkout($user, $plan, 'year');
        $this->post(route('plans.upgrade', $plan), ['billing_interval' => 'year', 'recurring_consent' => 1])->assertRedirect('https://checkout.paystack.com/interval-test');
        $this->assertSame(1, $user->planSubscriptions()->count());
        $this->assertSame(1, RecurringSubscription::where('user_id', $user->id)->count());
        $this->assertSame($subscription->id, $user->planSubscriptions()->firstOrFail()->id);
        Http::assertSentCount(3);
        $this->post(route('plans.upgrade', $plan), ['billing_interval' => 'month', 'recurring_consent' => 1])->assertSessionHasErrors('plan');
        $this->assertSame(1, $user->planSubscriptions()->count());
    }

    public function test_old_one_time_forms_keep_their_contract_and_are_not_reused_for_auto_renewal(): void
    {
        $user = $this->member();
        $plan = Plan::where('slug', 'glow')->firstOrFail();
        $this->fakeCheckout($plan->price, 'month');
        $this->actingAs($user)->post(route('plans.upgrade', $plan))->assertRedirect('https://checkout.paystack.com/interval-test');
        $legacy = $user->planSubscriptions()->firstOrFail();
        $this->assertFalse(data_get($legacy->metadata, 'recurring'));
        $this->assertDatabaseCount('recurring_subscriptions', 0);
        $this->post(route('plans.upgrade', $plan), ['billing_interval' => 'month', 'recurring_consent' => 1])->assertRedirect('https://checkout.paystack.com/interval-test');
        $this->assertSame(2, $user->planSubscriptions()->count());
        $this->assertDatabaseCount('recurring_subscriptions', 1);
        $this->assertSame('pending', $legacy->fresh()->status);
    }

    public function test_verified_month_and_year_terms_keep_checkout_prices_after_admin_edits(): void
    {
        foreach (['month', 'year'] as $interval) {
            $this->travelTo(\Carbon\Carbon::create(2028, 1, 31, 12, 0, 0, 'UTC'));
            $user = $this->member();
            $plan = Plan::where('slug', 'glow')->firstOrFail();
            $subscription = $this->checkout($user, $plan, $interval);
            $amount = $subscription->amount;
            $plan->update(['price' => 19000, 'annual_price' => 220000]);
            $this->paidWebhook($subscription);
            $subscription->refresh();
            $this->assertSame($amount, $subscription->amount);
            $this->assertSame('active', $subscription->status);
            $this->assertTrue($user->fresh()->hasPlanFeature('commerce'));
            $expectedEnd = $interval === 'month' ? '2028-02-29 12:00:00' : '2029-01-31 12:00:00';
            $this->assertSame($expectedEnd, $subscription->ends_at->utc()->format('Y-m-d H:i:s'));
        }
    }

    public function test_expired_same_plan_can_be_renewed_and_an_active_one_time_cycle_can_change(): void
    {
        $plan = Plan::where('slug', 'glow')->firstOrFail();
        foreach ([false, true] as $expired) {
            $user = $this->member(['plan' => $plan->slug, 'plan_id' => $plan->id]);
            $old = $user->planSubscriptions()->create(['plan_id' => $plan->id, 'status' => 'active', 'amount' => $plan->price,
                'currency' => 'NGN', 'starts_at' => now()->subMonth(), 'ends_at' => $expired ? now()->subMinute() : now()->addDays(10),
                'metadata' => ['payment_driver' => 'paystack', 'paystack_id' => 111, 'billing_interval' => 'month', 'recurring' => false]]);
            $this->checkout($user, $plan, $expired ? 'month' : 'year');
            $this->assertSame(2, $user->planSubscriptions()->count());
            $this->assertSame('active', $old->fresh()->status);
            $this->assertSame($plan->id, $user->fresh()->plan_id);
        }
    }

    public function test_admin_can_set_independent_prices_and_legacy_payloads_preserve_annual_total(): void
    {
        $admin = $this->member(['role' => 'admin']);
        $plan = Plan::where('slug', 'glow')->firstOrFail();
        $this->actingAs($admin)->post(route('admin.plans.store'), $this->planData($plan, ['name' => 'Launch', 'slug' => 'launch', 'price' => 5000, 'annual_price' => '']))->assertSessionHasNoErrors();
        $launch = Plan::where('slug', 'launch')->firstOrFail();
        $this->assertSame(60000, $launch->annual_price);
        $this->patch(route('admin.plans.update', $launch), $this->planData($launch, ['price' => 7000, 'annual_price' => 75000]))->assertSessionHasNoErrors();
        $this->assertSame(7000, $launch->fresh()->price);
        $this->assertSame(75000, $launch->fresh()->annual_price);
        $this->patch(route('admin.plans.update', $launch), $this->planData($launch->fresh(), ['price' => 8000]))->assertSessionHasNoErrors();
        $this->assertSame(75000, $launch->fresh()->annual_price);
        $this->assertDatabaseHas('audit_logs', ['action' => 'plan.updated', 'auditable_id' => $launch->id, 'user_id' => $admin->id]);
    }

    public function test_admin_annual_prices_are_bounded_and_free_plan_remains_free_link_in_bio(): void
    {
        $admin = $this->member(['role' => 'admin']);
        $plan = Plan::where('slug', 'glow')->firstOrFail();
        foreach ([0, -1, 12000000001, 'invalid'] as $annual) {
            $this->actingAs($admin)->patch(route('admin.plans.update', $plan), $this->planData($plan, ['annual_price' => $annual]))->assertSessionHasErrors('annual_price');
        }
        $this->patch(route('admin.plans.update', $plan), $this->planData($plan, ['price' => 1000000000, 'annual_price' => 12000000000]))->assertSessionHasNoErrors();
        $this->assertSame(12000000000, $plan->fresh()->annual_price);
        $free = Plan::where('slug', 'free')->firstOrFail();
        $this->patch(route('admin.plans.update', $free), $this->planData($free, ['annual_price' => 10000, 'billing_interval' => 'year', 'features' => ['commerce', 'halo_ai']]))->assertSessionHasNoErrors();
        $this->assertSame(0, $free->fresh()->annual_price);
        $this->assertSame('forever', $free->fresh()->billing_interval);
        $this->assertTrue($free->fresh()->hasFeature('link_pages'));
        $this->assertFalse($free->fresh()->hasFeature('commerce'));
    }

    public function test_paid_forever_checkout_stays_one_time_and_rejects_recurring_cycles(): void
    {
        $user = $this->member();
        $plan = Plan::create(['name' => 'One time', 'slug' => 'one-time', 'price' => 100000, 'billing_interval' => 'forever', 'features' => ['link_pages' => true], 'is_active' => true]);
        $this->fakeCheckout($plan->price, 'month');
        $this->actingAs($user)->post(route('plans.upgrade', $plan), ['billing_interval' => 'month', 'recurring_consent' => 1])->assertSessionHasErrors('billing_interval');
        $this->post(route('plans.upgrade', $plan), ['billing_interval' => 'forever'])->assertRedirect('https://checkout.paystack.com/interval-test');
        $subscription = $user->planSubscriptions()->firstOrFail();
        $this->assertSame(100000, $subscription->amount);
        $this->assertSame('forever', data_get($subscription->metadata, 'billing_interval'));
        $this->assertFalse(data_get($subscription->metadata, 'recurring'));
        $this->assertDatabaseCount('recurring_subscriptions', 0);
        Http::assertSentCount(1);
    }

    public function test_open_recurring_checkout_prevents_plan_deactivation(): void
    {
        $plan = Plan::where('slug', 'glow')->firstOrFail();
        $user = $this->member();
        $this->checkout($user, $plan, 'month');
        $admin = $this->member(['role' => 'admin']);
        $this->actingAs($admin)->patch(route('admin.plans.update', $plan), $this->planData($plan, ['is_active' => 0]))->assertSessionHasErrors('plan');
        $this->assertTrue($plan->fresh()->is_active);
    }

    public function test_local_pending_recurring_checkout_is_guarded_before_provider_initialization_finishes(): void
    {
        $plan = Plan::where('slug', 'glow')->firstOrFail();
        $studio = Plan::where('slug', 'studio')->firstOrFail();
        $user = $this->member(['plan' => $studio->slug, 'plan_id' => $studio->id]);
        $user->planSubscriptions()->create(['plan_id' => $plan->id, 'status' => 'pending', 'amount' => $plan->price,
            'currency' => 'NGN', 'payment_reference' => 'initializing-local-window', 'starts_at' => now(),
            'metadata' => ['payment_driver' => 'paystack', 'billing_interval' => 'month', 'recurring' => true, 'onboarding' => false]]);
        $this->actingAs($user)->post(route('plans.upgrade', $plan), ['billing_interval' => 'year', 'recurring_consent' => 1])->assertSessionHasErrors('plan');
        $this->post(route('plans.upgrade', Plan::where('slug', 'free')->firstOrFail()))->assertSessionHasErrors('plan');
        $this->assertSame($studio->id, $user->fresh()->plan_id);
        $this->assertSame(1, $user->planSubscriptions()->count());
        $admin = $this->member(['role' => 'admin']);
        $this->actingAs($admin)->patch(route('admin.plans.update', $plan), $this->planData($plan, ['is_active' => 0]))->assertSessionHasErrors('plan');
        $this->assertTrue($plan->fresh()->is_active);
        Http::assertNothingSent();
    }
}
