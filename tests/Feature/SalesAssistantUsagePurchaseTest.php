<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Plan;
use App\Models\SalesAssistant\PlatformSettings;
use App\Models\SalesAssistant\UsagePurchase;
use App\Models\User;
use App\Services\SalesAssistant\Access;
use App\Services\SalesAssistant\Providers\ProviderFailure;
use App\Services\SalesAssistant\UsageMeter;
use App\Services\SalesAssistant\UsagePurchases;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SalesAssistantUsagePurchaseTest extends TestCase
{
    use RefreshDatabase;

    private function merchant(): User
    {
        config(['sales_assistant.enabled' => true, 'sales_assistant.payment_provider' => 'paystack', 'services.payments.driver' => 'paystack', 'services.paystack.secret_key' => 'sk_test_fixture', 'sales_assistant.limits.responses' => 0]);
        Queue::fake();
        Http::preventStrayRequests();
        PlatformSettings::find(1)->update(['values' => ['usage_packages' => ['fixture' => ['name' => 'Fixture credits', 'amount' => 1200, 'active' => true, 'credits' => ['responses' => 2, 'tokens' => 10000, 'voice' => 0, 'images' => 0, 'orders' => 0]]]]]);
        $p = Plan::create(['name' => 'Fixture', 'slug' => 'fixture', 'features' => ['whatsapp_ai' => true]]);

        return User::factory()->create(['plan_id' => $p->id]);
    }

    private function purchase(User $u): UsagePurchase
    {
        Http::fake(['api.paystack.co/transaction/initialize' => fn ($r) => Http::response(['status' => true, 'data' => ['reference' => $r['reference'], 'authorization_url' => 'https://checkout.paystack.com/fixture']])]);

        return app(UsagePurchases::class)->initialize($u, 'fixture', (string) str()->uuid());
    }

    private function paidResponse(UsagePurchase $p, int $amount = 120000): void
    {
        Http::fake(['api.paystack.co/transaction/verify/*' => Http::response(['status' => true, 'data' => ['reference' => $p->reference, 'amount' => $amount, 'currency' => 'NGN', 'status' => 'success', 'id' => 991001]])]);
    }

    public function test_verified_purchase_grants_snapshot_once_and_existing_usage_consumes_it(): void
    {
        $u = $this->merchant();
        $p = $this->purchase($u);
        $service = app(UsagePurchases::class);
        $this->assertSame('https://checkout.paystack.com/fixture', $p->payment_url);
        $this->assertSame(0, app(Access::class)->limit($u, 'responses'));
        $this->paidResponse($p);
        $service->verify($p);
        $service->verify($p->fresh());
        $this->assertSame(2, app(Access::class)->limit($u, 'responses'));
        $this->assertSame(1, UsagePurchase::where('status', 'paid')->count());
        app(UsageMeter::class)->reserve($u, 'purchase-usage-1');
        app(UsageMeter::class)->reserve($u, 'purchase-usage-2');
        $this->expectException(ValidationException::class);
        app(UsageMeter::class)->reserve($u, 'purchase-usage-3');
    }

    public function test_payment_amount_mismatch_and_provider_mode_switch_cannot_grant_credits(): void
    {
        $u = $this->merchant();
        $p = $this->purchase($u);
        $this->paidResponse($p, 1);
        try {
            app(UsagePurchases::class)->verify($p);
            $this->fail('Wrong amount credited.');
        } catch (ProviderFailure $e) {
            $this->assertSame('payment_association_mismatch', $e->reason);
        }
        $this->assertSame(0, app(Access::class)->limit($u, 'responses'));
        config(['services.paystack.secret_key' => 'sk_live_fixture']);
        $this->expectException(ProviderFailure::class);
        app(UsagePurchases::class)->verify($p);
    }

    public function test_purchase_request_and_verification_are_bound_to_the_authenticated_merchant(): void
    {
        $u = $this->merchant();
        $p = $this->purchase($u);
        $other = User::factory()->create(['plan_id' => $u->plan_id]);
        $this->actingAs($other)->post('/whatsapp-ai/usage/'.$p->id.'/verify')->assertNotFound();
        $this->post('/whatsapp-ai/usage', ['package' => 'fixture', 'request_key' => $p->request_key, 'amount' => 1, 'credits' => ['responses' => 99999]])->assertForbidden();
        $this->assertSame(1200, $p->fresh()->amount);
        $this->assertSame(1, UsagePurchase::count());
    }

    public function test_verified_credits_expire_at_the_next_calendar_month_and_do_not_cross_payment_modes(): void
    {
        $u = $this->merchant();
        $p = $this->purchase($u);
        $this->paidResponse($p);
        app(UsagePurchases::class)->verify($p);
        $this->assertSame(2, app(Access::class)->limit($u, 'responses'));
        config(['services.paystack.secret_key' => 'sk_live_fixture']);
        $this->assertSame(0, app(Access::class)->limit($u, 'responses'));
        config(['services.paystack.secret_key' => 'sk_test_fixture']);
        $this->travelTo(now()->startOfMonth()->addMonth());
        $this->assertSame(0, app(Access::class)->limit($u, 'responses'));
    }

    public function test_signed_webhook_records_pending_verification_and_reconciliation_survives_feature_pause(): void
    {
        $u = $this->merchant();
        $p = $this->purchase($u);
        config(['sales_assistant.enabled' => false]);
        $payload = json_encode(['event' => 'charge.success', 'data' => ['reference' => $p->reference, 'status' => 'success', 'amount' => 1]]);
        $this->call('POST', '/webhooks/paystack', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $payload, 'sk_test_fixture')], $payload)->assertOk();
        $this->assertSame('pending', $p->fresh()->verification_status);
        $this->assertNotSame('paid', $p->fresh()->status);
        $this->paidResponse($p);
        app(UsagePurchases::class)->verify($p->fresh());
        $this->assertSame('paid', $p->fresh()->status);
    }

    public function test_repeated_initialization_reuses_existing_reference_and_admin_prices_are_authoritative(): void
    {
        $u = $this->merchant();
        $p = $this->purchase($u);
        $again = app(UsagePurchases::class)->initialize($u, 'fixture', $p->request_key);
        $this->assertSame($p->reference, $again->reference);
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r['amount'] === 120000);
        PlatformSettings::find(1)->update(['values' => ['usage_packages' => []]]);
        $this->paidResponse($p);
        app(UsagePurchases::class)->verify($p);
        $this->assertSame(2, app(Access::class)->limit($u, 'responses'));
        $this->assertSame(0, Order::count());
    }

    public function test_unknown_initialization_is_recovered_by_read_only_verification(): void
    {
        $u = $this->merchant();
        Http::fake(fn () => Http::failedConnection());
        $p = app(UsagePurchases::class)->initialize($u, 'fixture', (string) str()->uuid());
        $this->assertSame('unknown', $p->status);
        $this->travel(4)->minutes();
        $this->artisan('sales:recover')->assertExitCode(0);
        $this->assertSame('pending', $p->fresh()->verification_status);
        $this->assertNotNull($p->fresh()->verification_requested_at);
        Http::assertSentCount(1);
    }

    public function test_webhook_before_initialization_response_preserves_paid_state(): void
    {
        $u = $this->merchant();
        Http::fake(function ($request) {
            if (str_contains($request->url(), '/initialize')) {
                $p = UsagePurchase::where('reference', $request['reference'])->firstOrFail();
                app(UsagePurchases::class)->verify($p);
                app(UsagePurchases::class)->requestVerification($p); // Deliberately stale in-memory status.

                return Http::response(['status' => true, 'data' => ['reference' => $p->reference, 'authorization_url' => 'https://checkout.paystack.com/fixture']]);
            }
            $reference = basename($request->url());

            return Http::response(['status' => true, 'data' => ['reference' => $reference, 'status' => 'success', 'amount' => 120000, 'currency' => 'NGN', 'id' => 991002]]);
        });
        $p = app(UsagePurchases::class)->initialize($u, 'fixture', (string) str()->uuid());
        $this->assertSame('paid', $p->status);
        $this->assertSame('completed', $p->verification_status);
        $this->assertSame(2, app(Access::class)->limit($u, 'responses'));
    }

    public function test_admin_credit_hold_is_audited_and_blocks_future_consumption(): void
    {
        $u = $this->merchant();
        $p = $this->purchase($u);
        $this->paidResponse($p);
        app(UsagePurchases::class)->verify($p);
        $data = ['held' => 1, 'reason' => 'Disputed purchase under review'];
        $this->actingAs($u)->post('/admin/whatsapp-ai/usage/'.$p->id.'/hold', $data)->assertForbidden();
        $admin = User::factory()->create(['role' => 'super_admin']);
        $this->actingAs($admin)->post('/admin/whatsapp-ai/usage/'.$p->id.'/hold', $data)->assertRedirect();
        $this->assertSame(0, app(Access::class)->limit($u, 'responses'));
        $this->assertSame('paid', $p->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'sales.usage.hold', 'user_id' => $admin->id]);
    }

    public function test_purchase_created_in_previous_month_is_credited_in_verification_month(): void
    {
        $this->travelTo(Carbon::parse('2026-11-30 23:59:00'));
        $u = $this->merchant();
        $p = $this->purchase($u);
        $this->travel(2)->minutes();
        $this->paidResponse($p);
        app(UsagePurchases::class)->verify($p);
        $this->assertSame(2, app(Access::class)->limit($u, 'responses'));
        $this->assertSame('2027-01-01',$p->fresh()->expires_at->toDateString());
    }
}
