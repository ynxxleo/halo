<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\PlanSubscription;
use App\Models\RecurringSubscription;
use App\Models\User;
use App\Services\RecurringPlanBilling;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class RecurringPlanBillingTest extends TestCase
{
    use RefreshDatabase;

    private RecurringPlanBilling $billing;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-01-28 12:00:00 UTC'));
        config(['services.payments.driver' => 'paystack', 'services.paystack.secret_key' => 'sk_test_recurring', 'services.paystack.base_url' => 'https://api.paystack.co']);
        Http::preventStrayRequests();
        $this->billing = app(RecurringPlanBilling::class);
    }

    private function fake(array $responses): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        Http::fake($responses);
    }

    private function pending(string $interval = 'month', ?User $user = null, ?int $amount = null): array
    {
        $plan = Plan::where('slug', 'glow')->firstOrFail();
        $user ??= User::factory()->create(['plan_id' => $plan->id, 'plan' => $plan->slug]);
        $local = PlanSubscription::create(['user_id' => $user->id, 'plan_id' => $plan->id, 'status' => 'pending', 'amount' => $amount ?? $plan->price * ($interval === 'year' ? 12 : 1), 'currency' => 'NGN', 'payment_reference' => 'test-'.str()->random(20), 'starts_at' => now(), 'metadata' => ['recurring' => true, 'billing_interval' => $interval]]);
        return [$user, $plan, $local];
    }

    private function fakeCheckout(int $amount, string $interval = 'month', string $code = 'PLN_monthly'): void
    {
        $plan = ['id' => 28, 'plan_code' => $code, 'amount' => $amount * 100, 'currency' => 'NGN', 'interval' => $interval === 'year' ? 'annually' : 'monthly', 'domain' => 'test'];
        $this->fake(['api.paystack.co/plan' => Http::response(['status' => true, 'data' => $plan]), 'api.paystack.co/plan/*' => Http::response(['status' => true, 'data' => $plan]), 'api.paystack.co/transaction/initialize' => Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/test-recurring']])]);
    }

    private function initialized(string $interval = 'month'): array
    {
        [$user, $plan, $local] = $this->pending($interval);
        $this->fakeCheckout($local->amount, $interval);
        $this->billing->initialize($user, $plan, $local, $interval);
        return [$user, $plan, $local->fresh(), RecurringSubscription::where('plan_subscription_id', $local->id)->firstOrFail()];
    }

    private function charge(PlanSubscription $local, array $extra = []): array
    {
        return array_replace_recursive(['reference' => $local->payment_reference, 'status' => 'success', 'currency' => 'NGN', 'amount' => $local->amount * 100, 'paid_at' => now()->toIso8601String(), 'customer' => ['customer_code' => 'CUS_known'], 'plan' => ['plan_code' => 'PLN_monthly'], 'domain' => 'test'], $extra);
    }

    private function subscribeEvent(array $extra = []): array
    {
        return array_replace_recursive(['subscription_code' => 'SUB_known', 'status' => 'active', 'amount' => 1450000, 'customer' => ['customer_code' => 'CUS_known'], 'plan' => ['plan_code' => 'PLN_monthly']], $extra);
    }

    private function active(string $interval = 'month'): array
    {
        [$user, $plan, $local, $recurring] = $this->initialized($interval);
        $local->update(['status' => 'active', 'starts_at' => now(), 'ends_at' => $interval === 'year' ? now()->addYearNoOverflow() : now()->addMonthNoOverflow()]);
        $this->billing->attachInitialPayment($local, $this->charge($local));
        $this->billing->processEvent('subscription.create', $this->subscribeEvent(['amount' => $local->amount * 100]));
        return [$user, $plan, $local->fresh(), $recurring->fresh()];
    }

    private function invoice(PlanSubscription $local, string $interval = 'month', array $extra = []): array
    {
        $start = CarbonImmutable::parse($local->ends_at);
        $end = $interval === 'year' ? $start->addYearNoOverflow() : $start->addMonthNoOverflow();
        return array_replace_recursive(['invoice_code' => 'INV_renewal', 'status' => 'success', 'paid' => true, 'amount' => $local->amount * 100, 'period_start' => $start->toIso8601String(), 'period_end' => $end->toIso8601String(), 'subscription' => ['subscription_code' => 'SUB_known'], 'customer' => ['customer_code' => 'CUS_known'], 'transaction' => ['reference' => 'renewal-reference', 'status' => 'success', 'currency' => 'NGN', 'amount' => $local->amount * 100]], $extra);
    }

    private function fakeRenewal(PlanSubscription $local, array $extra = []): void
    {
        $this->fake(['api.paystack.co/transaction/verify/*' => Http::response(['status' => true, 'data' => $this->charge($local, array_replace_recursive(['reference' => 'renewal-reference', 'subscription' => ['subscription_code' => 'SUB_known']], $extra))])]);
    }

    public function test_monthly_and_annual_checkout_use_versioned_remote_plans_and_card_subscription_checkout(): void
    {
        foreach (['month', 'year'] as $interval) {
            [$user, $plan, $local] = $this->pending($interval);
            $this->fakeCheckout($local->amount, $interval, 'PLN_'.$interval);
            $result = $this->billing->initialize($user, $plan, $local, $interval);
            $this->assertSame('https://checkout.paystack.com/test-recurring', $result['authorization_url']);
            $recurring = RecurringSubscription::where('plan_subscription_id', $local->id)->firstOrFail();
            $this->assertSame($interval, $recurring->billing_interval);
            $this->assertSame($local->amount, $recurring->amount);
            Http::assertSent(fn ($r) => $r->method() === 'POST' && $r->url() === 'https://api.paystack.co/transaction/initialize' && $r['plan'] === 'PLN_'.$interval && $r['channels'] === ['card'] && $r['amount'] === $local->amount * 100 && json_decode($r['metadata'], true)['recurring_subscription_id'] === $recurring->id);
        }
        $this->assertDatabaseCount('recurring_plan_prices', 2);
    }

    public function test_reuses_remote_price_for_another_customer_and_never_updates_old_prices(): void
    {
        [$user, $plan, $local] = $this->pending();
        $this->fakeCheckout($local->amount);
        $this->billing->initialize($user, $plan, $local, 'month');
        [$other, , $second] = $this->pending();
        $this->billing->initialize($other, $plan, $second, 'month');
        Http::assertSentCount(5);
        Http::assertNotSent(fn ($r) => $r->method() === 'PUT');
        $this->assertDatabaseCount('recurring_plan_prices', 1);
        $plan->update(['price' => $plan->price + 100]);
        [$third, $plan, $changed] = $this->pending();
        $this->fakeCheckout($changed->amount, 'month', 'PLN_changed');
        $this->billing->initialize($third, $plan, $changed, 'month');
        $this->assertDatabaseCount('recurring_plan_prices', 2);
        $this->assertSame($local->amount, RecurringSubscription::where('plan_subscription_id', $local->id)->firstOrFail()->amount);
    }

    public function test_remote_amount_currency_interval_and_test_mode_must_match_before_checkout(): void
    {
        foreach (['amount' => 1, 'currency' => 'USD', 'interval' => 'annually', 'domain' => 'live'] as $field => $value) {
            [$user, $plan, $local] = $this->pending('month', null, 14500 + random_int(1, 100000));
            $remote = ['plan_code' => 'PLN_wrong', 'amount' => $local->amount * 100, 'currency' => 'NGN', 'interval' => 'monthly', 'domain' => 'test', $field => $value];
            $this->fake(['api.paystack.co/plan' => Http::response(['status' => true, 'data' => $remote])]);
            try { $this->billing->initialize($user, $plan, $local, 'month'); $this->fail('Wrong price accepted'); } catch (RuntimeException) {}
            $this->assertDatabaseMissing('recurring_subscriptions', ['plan_subscription_id' => $local->id]);
        }
    }

    public function test_uncertain_remote_plan_creation_is_never_retried(): void
    {
        [$user, $plan, $local] = $this->pending();
        $this->fake(['api.paystack.co/plan' => Http::response(['status' => false], 503)]);
        try { $this->billing->initialize($user, $plan, $local, 'month'); } catch (\Throwable) {}
        try { $this->billing->initialize($user, $plan, $local, 'month'); $this->fail('Uncertain price retried'); } catch (RuntimeException) {}
        Http::assertSentCount(1);
        $this->assertDatabaseHas('recurring_plan_prices', ['status' => 'uncertain']);
    }

    public function test_test_and_live_credentials_cannot_share_provider_prices(): void
    {
        [$user, $plan, $local] = $this->pending();
        $this->fakeCheckout($local->amount);
        $this->billing->initialize($user, $plan, $local, 'month');
        config(['services.paystack.secret_key' => 'sk_live_recurring']);
        [$other, , $second] = $this->pending();
        $remote = ['plan_code' => 'PLN_live', 'amount' => $second->amount * 100, 'currency' => 'NGN', 'interval' => 'monthly', 'domain' => 'live'];
        $this->fake(['api.paystack.co/plan' => Http::response(['status' => true, 'data' => $remote]), 'api.paystack.co/plan/PLN_live' => Http::response(['status' => true, 'data' => $remote]), 'api.paystack.co/transaction/initialize' => Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/live']])]);
        $this->billing->initialize($other, $plan, $second, 'month');
        $this->assertDatabaseCount('recurring_plan_prices', 2);
        $this->assertNotSame(RecurringSubscription::where('plan_subscription_id', $local->id)->value('credential_fingerprint'), RecurringSubscription::where('plan_subscription_id', $second->id)->value('credential_fingerprint'));
    }

    public function test_subscription_event_before_initial_charge_binds_later_without_activating_access(): void
    {
        [, , $local, $recurring] = $this->initialized();
        $this->assertTrue($this->billing->processEvent('subscription.create', $this->subscribeEvent()));
        $this->assertNull($recurring->fresh()->provider_subscription_code);
        $this->assertSame('pending', $local->fresh()->status);
        $local->update(['status' => 'active', 'starts_at' => now(), 'ends_at' => now()->addMonthNoOverflow()]);
        $this->billing->attachInitialPayment($local, $this->charge($local));
        $this->assertSame('SUB_known', $recurring->fresh()->provider_subscription_code);
        $this->assertSame('active', $recurring->fresh()->status);
        $this->billing->attachInitialPayment($local, $this->charge($local));
        $this->assertSame(1, DB::table('recurring_billing_receipts')->where('kind', 'initial')->count());
    }

    public function test_email_alone_or_another_customer_never_binds_subscription(): void
    {
        [, , $local, $recurring] = $this->initialized();
        $this->billing->attachInitialPayment($local, $this->charge($local));
        $event = $this->subscribeEvent(['customer' => ['customer_code' => 'CUS_someone_else', 'email' => $local->user->email]]);
        $this->billing->processEvent('subscription.create', $event);
        $this->assertNull($recurring->fresh()->provider_subscription_code);
    }

    public function test_initial_payment_rejects_wrong_amount_customer_mode_or_plan(): void
    {
        [, , $local] = $this->initialized();
        foreach ([['amount' => 1], ['plan' => ['plan_code' => 'PLN_other']], ['domain' => 'live'], ['reference' => 'other']] as $change) {
            try { $this->billing->attachInitialPayment($local, $this->charge($local, $change)); $this->fail('Invalid charge accepted'); } catch (RuntimeException) {}
        }
        $this->assertDatabaseMissing('recurring_billing_receipts', ['kind' => 'initial']);
    }

    public function test_verified_paid_monthly_invoice_extends_exactly_one_term_and_replays_do_not_extend(): void
    {
        [, $plan, $local, $recurring] = $this->active();
        $invoice = $this->invoice($local);
        $this->travelTo(CarbonImmutable::parse($local->ends_at));
        $plan->update(['price' => 99000]);
        $this->fakeRenewal($local);
        $this->billing->processEvent('invoice.update', $invoice);
        $expected = CarbonImmutable::parse('2026-03-28 12:00:00 UTC');
        $this->assertTrue($local->fresh()->ends_at->equalTo($expected));
        $this->billing->processEvent('invoice.update', $invoice);
        $invoice['invoice_code'] = 'INV_same_charge_different_invoice';
        $this->billing->processEvent('invoice.update', $invoice);
        $this->assertTrue($local->fresh()->ends_at->equalTo($expected));
        $this->assertSame(1, DB::table('recurring_billing_receipts')->where('kind', 'renewal')->count());
        $this->assertSame(14500, $recurring->fresh()->amount);
    }

    public function test_annual_invoice_renews_a_year_with_no_overflow(): void
    {
        [, , $local] = $this->active('year');
        $invoice = $this->invoice($local, 'year');
        $this->travelTo(CarbonImmutable::parse($local->ends_at));
        $this->fakeRenewal($local);
        $this->billing->processEvent('invoice.update', $invoice);
        $this->assertTrue($local->fresh()->ends_at->equalTo(CarbonImmutable::parse('2028-01-28 12:00:00 UTC')));
    }

    public function test_verified_month_end_invoice_preserves_a_31_day_paid_period(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-01-31 12:00:00 UTC'));
        [, , $local] = $this->active();
        $this->travelTo(CarbonImmutable::parse($local->ends_at));
        $end = CarbonImmutable::parse('2026-03-31 12:00:00 UTC');
        $this->fakeRenewal($local);
        $this->billing->processEvent('invoice.update', $this->invoice($local,'month',['period_end'=>$end->toIso8601String()]));
        $this->assertTrue($local->fresh()->ends_at->equalTo($end));
    }

    public function test_verified_leap_year_invoice_preserves_a_366_day_paid_period(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-02-28 12:00:00 UTC'));
        [, , $local] = $this->active('year');
        $this->travelTo(CarbonImmutable::parse($local->ends_at));
        $end = CarbonImmutable::parse('2028-02-29 12:00:00 UTC');
        $this->fakeRenewal($local);
        $this->billing->processEvent('invoice.update', $this->invoice($local,'year',['period_end'=>$end->toIso8601String()]));
        $this->assertTrue($local->fresh()->ends_at->equalTo($end));
    }

    public function test_invoice_does_not_grant_access_without_successful_independent_transaction_verification(): void
    {
        [, , $local] = $this->active();
        $this->travelTo(CarbonImmutable::parse($local->ends_at));
        $original = $local->ends_at;
        foreach ([['status' => 'failed'], ['amount' => 1], ['currency' => 'USD'], ['customer' => ['customer_code' => 'CUS_someone_else']], ['plan' => ['plan_code' => 'PLN_other']]] as $change) {
            $this->fakeRenewal($local, $change);
            try { $this->billing->processEvent('invoice.update', $this->invoice($local)); $this->fail('Invalid renewal accepted'); } catch (RuntimeException) {}
        }
        $this->assertTrue($local->fresh()->ends_at->equalTo($original));
        $this->assertSame(0, DB::table('recurring_billing_receipts')->where('kind', 'renewal')->count());
    }

    public function test_invoice_with_initial_payment_reference_or_excessive_period_does_not_add_a_term(): void
    {
        [, , $local] = $this->active();
        $this->travelTo(CarbonImmutable::parse($local->ends_at));
        $original = $local->ends_at;
        $this->billing->processEvent('invoice.update', $this->invoice($local, 'month', ['transaction' => ['reference' => $local->payment_reference]]));
        $this->fakeRenewal($local);
        try { $this->billing->processEvent('invoice.update', $this->invoice($local, 'month', ['period_end' => now()->addYears(10)->toIso8601String()])); $this->fail('Excessive period accepted'); } catch (RuntimeException) {}
        $this->assertTrue($local->fresh()->ends_at->equalTo($original));
    }

    public function test_failed_invoice_keeps_paid_access_and_later_paid_invoice_can_recover(): void
    {
        [, , $local, $recurring] = $this->active();
        $original = $local->ends_at;
        $this->billing->processEvent('invoice.payment_failed', $this->invoice($local));
        $this->assertSame('past_due', $recurring->fresh()->status);
        $this->assertTrue($local->fresh()->ends_at->equalTo($original));
        $this->travelTo(CarbonImmutable::parse($original));
        $this->fakeRenewal($local);
        $this->billing->processEvent('invoice.update', $this->invoice($local));
        $this->assertSame('active', $recurring->fresh()->status);
        $this->assertTrue($local->fresh()->ends_at->gt($original));
    }

    public function test_cancel_disables_remote_subscription_and_retains_paid_term_without_storing_token(): void
    {
        [$user, , $local, $recurring] = $this->active();
        $original = $local->ends_at;
        $this->fake(['api.paystack.co/subscription/SUB_known' => Http::response(['status' => true, 'data' => $this->subscribeEvent(['email_token' => 'private_provider_token'])]), 'api.paystack.co/subscription/disable' => Http::response(['status' => true])]);
        $this->billing->cancel($user, $recurring);
        Http::assertSent(fn ($r) => $r->url() === 'https://api.paystack.co/subscription/disable' && $r['code'] === 'SUB_known' && $r['token'] === 'private_provider_token');
        $this->assertSame('not_renewing', $recurring->fresh()->status);
        $this->assertTrue($local->fresh()->ends_at->equalTo($original));
        $this->assertSame('active', $local->status);
        $this->assertStringNotContainsString('private_provider_token', json_encode(DB::table('recurring_subscriptions')->first()));
        $this->assertArrayNotHasKey('credential_fingerprint', $recurring->toArray());
        $this->billing->assertCanChange($user);
    }

    public function test_delayed_paid_invoice_after_cancellation_keeps_paid_access_without_reenabling_renewal(): void
    {
        [$user, $plan, $local, $recurring] = $this->active();
        $original = $local->ends_at->copy();
        $invoice = $this->invoice($local);
        $this->travelTo(CarbonImmutable::parse($original));
        $this->fakeRenewal($local);
        $this->billing->processEvent('subscription.not_renew', $this->subscribeEvent());
        $cancelledAt = $recurring->fresh()->cancelled_at->copy();
        $this->travelTo(CarbonImmutable::parse($original)->addDays(2));
        $this->billing->processEvent('invoice.update', $invoice);
        $this->assertSame('not_renewing', $recurring->fresh()->status);
        $this->assertTrue($recurring->fresh()->cancelled_at->equalTo($cancelledAt));
        $this->assertTrue($local->fresh()->ends_at->equalTo($original->copy()->addMonthNoOverflow()));
        $this->assertTrue($recurring->fresh()->paid_through_at->equalTo($local->fresh()->ends_at));
        $this->assertNull($recurring->fresh()->next_payment_at);
        $this->assertDatabaseHas('recurring_billing_receipts', ['kind'=>'renewal','invoice_code'=>'INV_renewal','provider_status'=>'paid']);
        $this->billing->processEvent('invoice.update', $invoice);
        Http::assertSentCount(1);
        $this->assertDatabaseCount('recurring_billing_receipts', 4);
    }

    public function test_paid_invoice_after_plan_change_is_receipted_for_review_without_restoring_old_plan(): void
    {
        [$user, $plan, $local, $recurring] = $this->active();
        $original = $local->ends_at->copy();
        $this->travelTo(CarbonImmutable::parse($original));
        $this->billing->processEvent('subscription.not_renew', $this->subscribeEvent());
        $local->update(['status'=>'cancelled']);
        $free = Plan::where('price', 0)->firstOrFail();
        $user->update(['plan_id'=>$free->id,'plan'=>$free->slug]);
        $this->fakeRenewal($local);
        $this->billing->processEvent('invoice.update', $this->invoice($local));
        $this->assertTrue($local->fresh()->ends_at->equalTo($original));
        $this->assertSame('cancelled', $local->fresh()->status);
        $this->assertSame($free->id, $user->fresh()->plan_id);
        $this->assertSame('not_renewing', $recurring->fresh()->status);
        $this->assertDatabaseHas('recurring_billing_receipts', ['recurring_subscription_id'=>$recurring->id,'kind'=>'renewal_review','invoice_code'=>'INV_renewal','transaction_reference'=>'renewal-reference','provider_status'=>'needs_review','amount'=>$local->amount]);
        $this->actingAs($user)->get(route('billing'))->assertOk()->assertSee('A payment was confirmed after you changed plans.');
        $other = User::factory()->create();
        $this->actingAs($other)->get(route('billing'))->assertOk()->assertDontSee('A payment was confirmed after you changed plans.');
        $this->billing->processEvent('invoice.update', $this->invoice($local));
        Http::assertSentCount(1);
    }

    public function test_failed_or_mismatched_invoice_after_cancellation_cannot_extend_or_create_a_review_receipt(): void
    {
        [, , $local, $recurring] = $this->active();
        $original = $local->ends_at->copy();
        $this->travelTo(CarbonImmutable::parse($original));
        $this->billing->processEvent('subscription.disable', $this->subscribeEvent());
        $this->fakeRenewal($local, ['status'=>'failed']);
        try { $this->billing->processEvent('invoice.update', $this->invoice($local)); $this->fail('Failed payment accepted'); } catch (RuntimeException) {}
        $this->assertTrue($local->fresh()->ends_at->equalTo($original));
        $this->assertSame('disabled', $recurring->fresh()->status);
        $this->assertSame(0, DB::table('recurring_billing_receipts')->whereIn('kind',['renewal','renewal_review'])->count());
    }

    public function test_cancellation_failure_or_another_owners_record_cannot_change_local_billing(): void
    {
        [$user, , , $recurring] = $this->active();
        $this->fake(['api.paystack.co/subscription/SUB_known' => Http::response(['status' => true, 'data' => $this->subscribeEvent(['email_token' => 'secret'])]), 'api.paystack.co/subscription/disable' => Http::response(['status' => false], 503)]);
        try { $this->billing->cancel($user, $recurring); $this->fail('Failed cancellation accepted'); } catch (\Illuminate\Http\Client\RequestException) {}
        $this->assertSame('active', $recurring->fresh()->status);
        $other = User::factory()->create();
        try { $this->billing->cancel($other, $recurring); $this->fail('Foreign cancellation accepted'); } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(404, $e->getStatusCode()); }
    }

    public function test_live_renewals_block_plan_changes_deactivation_and_unresolved_checkouts_block_deletion(): void
    {
        [$user, $plan, , $recurring] = $this->initialized();
        foreach ([fn () => $this->billing->assertCanChange($user), fn () => $this->billing->assertCanDeactivatePlan($plan), fn () => $this->billing->cancelForAccountDeletion($user)] as $action) {
            try { $action(); $this->fail('Unresolved billing accepted'); } catch (ValidationException) { $this->assertTrue(true); }
        }
        $this->assertNull($recurring->fresh()->cancelled_at);
    }

    public function test_known_charge_event_is_acknowledged_without_adding_access_and_unknown_events_are_not_handled(): void
    {
        [, , $local] = $this->active();
        $original = $local->ends_at;
        $this->assertTrue($this->billing->processEvent('charge.success', $this->charge($local, ['reference' => 'renewal-reference'])));
        $this->assertTrue($local->fresh()->ends_at->equalTo($original));
        $this->assertFalse($this->billing->processEvent('charge.success', ['reference' => 'not-ours']));
        $this->assertFalse($this->billing->processEvent('transfer.success', []));
        $this->assertTrue($this->billing->processEvent('invoice.update', ['subscription' => ['subscription_code' => 'SUB_unknown']]));
    }

    public function test_stop_before_create_prevents_stale_create_from_reenabling_renewal(): void
    {
        [, , $local, $recurring] = $this->initialized();
        $this->billing->processEvent('subscription.not_renew', $this->subscribeEvent());
        $this->billing->processEvent('subscription.create', $this->subscribeEvent());
        $this->billing->attachInitialPayment($local, $this->charge($local));
        $this->assertSame('not_renewing', $recurring->fresh()->status);
    }

    public function test_account_deletion_cancels_known_remote_renewals_before_local_records_are_deleted(): void
    {
        [$user, , $local, $recurring] = $this->active();
        $this->fake(['api.paystack.co/subscription/SUB_known' => Http::response(['status' => true, 'data' => $this->subscribeEvent(['email_token' => 'private_token'])]), 'api.paystack.co/subscription/disable' => Http::response(['status' => true])]);
        $this->billing->cancelForAccountDeletion($user);
        $this->assertSame('not_renewing', $recurring->fresh()->status);
        $this->assertSame('active', $local->fresh()->status);
        $user->delete();
        $this->assertDatabaseMissing('recurring_subscriptions', ['id' => $recurring->id]);
        Http::assertSent(fn ($request) => $request->url() === 'https://api.paystack.co/subscription/disable');
    }

    public function test_owned_management_link_and_failed_or_foreign_link_do_not_expose_tokens(): void
    {
        [$user, , , $recurring] = $this->active();
        $link = 'https://paystack.com/manage/subscriptions/SUB_known?subscription_token=provider-only-token';
        $this->fake(['api.paystack.co/subscription/SUB_known/manage/link' => Http::response(['status' => true, 'data' => ['link' => $link]])]);
        $this->assertSame($link, $this->billing->managementLink($user, $recurring));
        $this->assertStringNotContainsString('provider-only-token', json_encode(DB::table('recurring_subscriptions')->first()));
        $other = User::factory()->create();
        try { $this->billing->managementLink($other, $recurring); $this->fail('Foreign management link accepted'); } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(404, $e->getStatusCode()); }
        $this->fake(['api.paystack.co/subscription/SUB_known/manage/link' => Http::response(['status' => true, 'data' => ['link' => 'https://attacker.example/']])]);
        $this->expectException(RuntimeException::class);
        $this->billing->managementLink($user, $recurring);
    }

    public function test_multiple_paid_renewals_and_month_end_never_overflow_or_collide(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-01-31 12:00:00 UTC'));
        [, , $local] = $this->active();
        $this->assertTrue($local->ends_at->equalTo(CarbonImmutable::parse('2026-02-28 12:00:00 UTC')));
        foreach (['one', 'two'] as $suffix) {
            $invoice = $this->invoice($local, 'month', ['invoice_code' => 'INV_'.$suffix, 'transaction' => ['reference' => 'renewal-'.$suffix]]);
            $this->travelTo(CarbonImmutable::parse($local->ends_at));
            $this->fakeRenewal($local, ['reference' => 'renewal-'.$suffix]);
            $this->billing->processEvent('invoice.update', $invoice);
            $local->refresh();
        }
        $this->assertTrue($local->ends_at->equalTo(CarbonImmutable::parse('2026-04-28 12:00:00 UTC')));
        $this->assertSame(2, DB::table('recurring_billing_receipts')->where('kind', 'renewal')->count());
    }

    public function test_legacy_one_time_subscription_is_not_enrolled_or_changed(): void
    {
        [$user, $plan, $local] = $this->pending();
        $local->update(['metadata' => ['payment_driver' => 'paystack'], 'status' => 'active', 'ends_at' => now()->addMonthNoOverflow()]);
        $this->billing->attachInitialPayment($local, $this->charge($local));
        $this->assertDatabaseCount('recurring_subscriptions', 0);
        $this->billing->assertCanChange($user);
        Http::assertNothingSent();
    }

    public function test_inflight_local_checkout_blocks_second_cycle_plan_deactivation_and_account_deletion_before_remote_record_exists(): void
    {
        [$user, $plan, $local] = $this->pending();
        $this->assertDatabaseCount('recurring_subscriptions', 0);
        foreach ([fn () => $this->billing->assertCanChange($user), fn () => $this->billing->assertCanDeactivatePlan($plan), fn () => $this->billing->cancelForAccountDeletion($user)] as $action) {
            try { $action(); $this->fail('Inflight checkout accepted'); } catch (ValidationException) { $this->assertTrue(true); }
        }
        $this->billing->assertCanChange($user, $local->id);
        $local->update(['status' => 'failed']);
        $this->billing->assertCanChange($user);
    }

    public function test_known_initial_charge_is_never_swallowed_by_historical_customer_plan_match(): void
    {
        [$user, $plan, $local, $recurring] = $this->active();
        $recurring->update(['status' => 'not_renewing', 'cancelled_at' => now()]);
        [, , $next] = $this->pending('month', $user);
        $this->assertFalse($this->billing->processEvent('charge.success', $this->charge($next)));
        $this->assertSame('pending', $next->fresh()->status);
    }

    public function test_retry_after_lost_cancellation_acknowledgement_accepts_already_disabled_remote_subscription_without_token(): void
    {
        [$user, , $local, $recurring] = $this->active();
        $original = $local->ends_at;
        $this->fake(['api.paystack.co/subscription/SUB_known' => Http::response(['status' => true, 'data' => $this->subscribeEvent(['email_token' => 'private_token'])]), 'api.paystack.co/subscription/disable' => Http::response(['status' => false], 503)]);
        try { $this->billing->cancel($user, $recurring); $this->fail('Lost acknowledgement accepted'); } catch (\Illuminate\Http\Client\RequestException) {}
        $this->assertSame('active', $recurring->fresh()->status);
        foreach (['non-renewing', 'cancelled', 'complete', 'disabled'] as $remoteStatus) {
            $recurring->refresh()->update(['status' => 'active', 'cancelled_at' => null]);
            $this->fake(['api.paystack.co/subscription/SUB_known' => Http::response(['status' => true, 'data' => $this->subscribeEvent(['status' => $remoteStatus])])]);
            $this->billing->cancel($user, $recurring);
            $this->assertSame('not_renewing', $recurring->fresh()->status);
            $this->assertTrue($local->fresh()->ends_at->equalTo($original));
            Http::assertSentCount(1);
            Http::assertNotSent(fn ($request) => $request->method() === 'POST');
        }
    }

    public function test_numeric_paid_flag_is_accepted_only_with_verified_successful_charge(): void
    {
        [, , $local] = $this->active();
        $original = $local->ends_at;
        $this->travelTo(CarbonImmutable::parse($original));
        $this->fakeRenewal($local, ['status' => 'failed']);
        try { $this->billing->processEvent('invoice.update', $this->invoice($local, 'month', ['paid' => 1])); $this->fail('Unpaid numeric invoice accepted'); } catch (RuntimeException) {}
        $this->assertTrue($local->fresh()->ends_at->equalTo($original));
        $this->fakeRenewal($local);
        $this->billing->processEvent('invoice.update', $this->invoice($local, 'month', ['paid' => 1]));
        $this->assertTrue($local->fresh()->ends_at->gt($original));
    }
}
