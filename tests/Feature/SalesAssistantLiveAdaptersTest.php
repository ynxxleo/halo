<?php

namespace Tests\Feature;

use App\Jobs\SalesAssistant\ProcessEvent;
use App\Models\Order;
use App\Models\Plan;
use App\Models\Product;
use App\Models\SalesAssistant\Cart;
use App\Models\SalesAssistant\Connection;
use App\Models\SalesAssistant\Conversation;
use App\Models\SalesAssistant\Message;
use App\Models\SalesAssistant\Settings;
use App\Models\SalesAssistant\WebhookEvent;
use App\Models\User;
use App\Services\SalesAssistant\Commerce;
use App\Services\SalesAssistant\Inbox;
use App\Services\SalesAssistant\Payments;
use App\Services\SalesAssistant\Providers\OpenAiProvider;
use App\Services\SalesAssistant\Providers\ProviderFailure;
use App\Services\SalesAssistant\Tools;
use App\Services\SalesAssistant\Transport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SalesAssistantLiveAdaptersTest extends TestCase
{
    use RefreshDatabase;

    private function setupMerchant(): array
    {
        config(['sales_assistant.enabled' => true, 'sales_assistant.whatsapp_provider' => 'meta', 'sales_assistant.payment_provider' => 'paystack',
            'services.payments.driver' => 'paystack', 'services.paystack.secret_key' => 'sk_test_fixture', 'sales_assistant.openai.key' => 'test-key', 'sales_assistant.openai.model' => 'test-model']);
        Queue::fake();
        Mail::fake();
        Http::preventStrayRequests();
        $plan = Plan::create(['name' => 'Test sales', 'slug' => 'sales-test', 'features' => ['whatsapp_ai' => true], 'limits' => ['whatsapp_orders' => 10]]);
        $user = User::factory()->create(['plan_id' => $plan->id]);
        Settings::create(['user_id' => $user->id, 'enabled' => true, 'auto_orders' => true, 'auto_payments' => true]);
        $conn = Connection::create(['user_id' => $user->id, 'provider' => 'meta', 'status' => 'connected', 'phone_number_id' => '123', 'waba_id' => '456', 'access_token' => 'fixture-token']);
        $c = Conversation::create(['user_id' => $user->id, 'connection_id' => $conn->id, 'customer_key' => '2348000000000', 'last_customer_at' => now()]);
        $p = Product::create(['user_id' => $user->id, 'name' => 'Test guide', 'slug' => 'test-guide', 'price' => 2500, 'stock' => 1, 'type' => 'digital']);

        return [$c, $p];
    }

    private function order(): array
    {
        [$c,$p] = $this->setupMerchant();
        $commerce = app(Commerce::class);
        $commerce->setItem($c, $p->id, 1);
        $commerce->updateDetails($c, ['name' => 'Fixture Buyer', 'email' => 'buyer@example.test', 'method' => 'digital']);
        $source = app(Inbox::class)->message($c->connection, ['id' => 'quote-source', 'from' => $c->customer_key, 'type' => 'text', 'text' => ['body' => 'checkout'], 'timestamp' => now()->timestamp]);
        $commerce->prepare($c, $source);
        $quote = Cart::first()->quote;
        $out = app(Transport::class)->enqueue($c, 'Exact backend summary', 'reply:'.$source->id);
        $out->update(['status' => 'accepted', 'provider_id' => 'wamid.summary']);
        $confirm = app(Inbox::class)->message($c->connection, ['id' => 'confirmation-source', 'from' => $c->customer_key, 'type' => 'text', 'text' => ['body' => 'CONFIRM '.$quote['code']], 'timestamp' => now()->timestamp]);
        $result = $commerce->confirm($c, $confirm, $quote['code']);

        return [$c, $p, Order::findOrFail($result['order_id']), $confirm, $quote];
    }

    public function test_real_order_adapter_reuses_existing_orders_and_reserves_stock_once(): void
    {
        [$c,$p,$o,$confirm,$quote] = $this->order();
        app(Commerce::class)->confirm($c, $confirm, $quote['code']);
        $this->assertSame(1, Order::count());
        $this->assertSame(0, $p->fresh()->stock);
        $this->assertSame('whatsapp_ai', data_get($o->metadata, 'source'));
        $this->assertSame($c->user_id, $o->seller_id);
        $this->assertSame(2500, (int) $o->total);
    }

    public function test_paystack_link_and_verified_callback_reuse_reference_and_are_idempotent(): void
    {
        [$c,$p,$o] = $this->order();
        Http::fake([
            'api.paystack.co/transaction/initialize' => Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/fixture', 'reference' => $o->payment_reference]]),
            'api.paystack.co/transaction/verify/*' => Http::response(['status' => true, 'data' => ['status' => 'success', 'reference' => $o->payment_reference, 'amount' => 250000, 'currency' => 'NGN', 'id' => 10001]]),
        ]);
        $first = app(Payments::class)->generate($c, $o->id);
        $again = app(Payments::class)->generate($c, $o->id);
        $this->assertSame($first['reference'], $again['reference']);
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r['amount'] === 250000 && $r['reference'] === $o->payment_reference);
        app(Payments::class)->verify($c, $o->id);
        app(Payments::class)->verify($c, $o->id);
        $this->assertSame('paid', $o->fresh()->payment_status);
        $this->assertSame(0, $p->fresh()->stock);
        $this->assertSame(1, Message::where('idempotency_key', 'payment:'.$o->id)->count());
    }

    public function test_wrong_amount_or_reference_cannot_mark_order_paid(): void
    {
        [$c,$p,$o] = $this->order();
        Http::fake(['api.paystack.co/transaction/verify/*' => Http::response(['status' => true, 'data' => ['status' => 'success', 'reference' => $o->payment_reference, 'amount' => 1, 'currency' => 'NGN']])]);
        try {
            app(Payments::class)->verify($c, $o->id);
            $this->fail('Wrong amount accepted.');
        } catch (ProviderFailure $e) {
            $this->assertSame('payment_association_mismatch', $e->reason);
        }
        $this->assertSame('pending', $o->fresh()->payment_status);
    }

    public function test_payment_reconciliation_survives_disconnection_and_expired_plan(): void
    {
        [$c,$p,$o] = $this->order();
        $c->connection->update(['status' => 'disconnected']);
        $c->merchant->update(['plan_id' => null]);
        Http::fake(['api.paystack.co/transaction/verify/*' => Http::response(['status' => true, 'data' => ['status' => 'success', 'reference' => $o->payment_reference, 'amount' => 250000, 'currency' => 'NGN', 'id' => 10002]])]);
        app(Payments::class)->verify($c->fresh(), $o->id);
        $this->assertSame('paid', $o->fresh()->payment_status);
    }

    public function test_expired_reservation_releases_once_and_late_payment_requires_attention(): void
    {
        [$c,$p,$o] = $this->order();
        $o->forceFill(['created_at' => now()->subHours(25)])->save();
        $this->artisan('sales:maintain')->assertExitCode(0);
        $this->artisan('sales:maintain')->assertExitCode(0);
        $this->assertSame(1, $p->fresh()->stock);
        Http::fake(['api.paystack.co/transaction/verify/*' => Http::response(['status' => true, 'data' => ['status' => 'success', 'reference' => $o->payment_reference, 'amount' => 250000, 'currency' => 'NGN', 'id' => 10003]])]);
        app(Payments::class)->verify($c, $o->id);
        $this->assertSame('paid', $o->fresh()->payment_status);
        $this->assertSame('needs_attention', $o->fresh()->status);
        $this->assertSame(1, $p->fresh()->stock);
    }

    public function test_openai_responses_adapter_uses_strict_tools_and_disables_storage(): void
    {
        $this->setupMerchant();
        Http::fake(['api.openai.com/v1/responses' => Http::response(['model' => 'test-model', 'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => 'Hello']]]], 'usage' => ['input_tokens' => 10, 'output_tokens' => 2]])]);
        app(OpenAiProvider::class)->respond([['role' => 'user', 'content' => 'Hello']], app(Tools::class)->schemas(), 'Be accurate.');
        Http::assertSent(fn ($r) => $r->url() === 'https://api.openai.com/v1/responses' && $r['store'] === false && $r['parallel_tool_calls'] === false && $r['tools'][0]['strict'] === true);
    }

    public function test_meta_outbound_request_and_early_read_callback_are_not_downgraded(): void
    {
        [$c] = $this->setupMerchant();
        $m = app(Transport::class)->enqueue($c, 'Hello', 'early-read');
        Http::fake(function ($request) use ($c, $m) {
            app(Transport::class)->status($c->connection, ['id' => 'wamid.real', 'status' => 'read', 'biz_opaque_callback_data' => 'halo-sales:'.$m->id]);

            return Http::response(['messages' => [['id' => 'wamid.real']]]);
        });
        app(Transport::class)->send($m);
        $this->assertSame('read', $m->fresh()->status);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/123/messages') && $r['messaging_product'] === 'whatsapp');
    }

    public function test_new_cart_preserves_the_previous_order_payment_binding(): void
    {
        [$c,$p,$first] = $this->order();
        $p->refresh()->update(['stock' => 1]);
        $commerce = app(Commerce::class);
        $commerce->setItem($c, $p->id, 1);
        $commerce->updateDetails($c, ['name' => 'Fixture Buyer', 'email' => 'buyer@example.test', 'method' => 'digital']);
        $source = app(Inbox::class)->message($c->connection, ['id' => 'second-quote', 'from' => $c->customer_key, 'type' => 'text', 'text' => ['body' => 'CHECKOUT'], 'timestamp' => now()->timestamp]);
        $commerce->prepare($c, $source);
        $quote = $commerce->cart($c)->quote;
        $out = app(Transport::class)->enqueue($c, 'Second backend summary', 'reply:'.$source->id);
        $out->update(['status' => 'accepted']);
        $confirm = app(Inbox::class)->message($c->connection, ['id' => 'second-confirm', 'from' => $c->customer_key, 'type' => 'text', 'text' => ['body' => 'CONFIRM '.$quote['code']], 'timestamp' => now()->timestamp]);
        $second = $commerce->confirm($c, $confirm, $quote['code']);
        $this->assertNotSame($first->id, $second['order_id']);
        $this->assertSame(2, Cart::count());
        Http::fake(['api.paystack.co/transaction/verify/*' => Http::response(['status' => true, 'data' => ['status' => 'success', 'reference' => $first->payment_reference, 'amount' => 250000, 'currency' => 'NGN', 'id' => 10009]])]);
        app(Payments::class)->verify($c, $first->id);
        $this->assertSame('paid', $first->fresh()->payment_status);
        $this->assertSame('pending', Order::findOrFail($second['order_id'])->payment_status);
        $this->assertSame(0, $p->fresh()->stock);
    }

    public function test_official_rich_messages_have_a_durable_text_fallback(): void
    {
        [$c] = $this->setupMerchant();
        $m = app(Transport::class)->enqueue($c, 'Catalogue photo https://halo.example/storage/photo.png', 'photo', metadata: ['product_image' => 'https://halo.example/storage/photo.png']);
        Http::fakeSequence()->push(['error' => ['code' => 131053]], 400)->push(['messages' => [['id' => 'wamid.text-fallback']]]);
        app(Transport::class)->send($m);
        $this->assertSame('queued', $m->fresh()->status);
        $this->assertTrue(data_get($m->fresh()->metadata, 'text_fallback'));
        app(Transport::class)->send($m->fresh());
        $this->assertSame('accepted', $m->fresh()->status);
        Http::assertSent(fn ($r) => $r['type'] === 'image');
        Http::assertSent(fn ($r) => $r['type'] === 'text');
    }

    public function test_early_unpaid_return_does_not_suppress_a_later_success_webhook(): void
    {
        [$c,$p,$order] = $this->order();
        $paid = false;
        Http::fake(function () use ($order, &$paid) {
            return Http::response(['status' => true, 'data' => ['status' => $paid ? 'success' : 'pending', 'reference' => $order->payment_reference, 'amount' => 250000, 'currency' => 'NGN', 'id' => 10010]]);
        });
        $this->get(route('sales.payment.callback', ['reference' => $order->payment_reference]))->assertOk();
        $first = WebhookEvent::firstOrFail();
        (new ProcessEvent($first->id))->handle(app(Inbox::class));
        $this->assertSame('pending', $order->fresh()->payment_status);
        $payload = json_encode(['event' => 'charge.success', 'data' => ['reference' => $order->payment_reference, 'id' => 10010]]);
        $this->call('POST', '/webhooks/paystack', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $payload, 'sk_test_fixture')], $payload)->assertOk();
        $this->assertSame(2, WebhookEvent::count());
        $paid = true;
        $second = WebhookEvent::latest('id')->firstOrFail();
        (new ProcessEvent($second->id))->handle(app(Inbox::class));
        $this->assertSame('paid', $order->fresh()->payment_status);
    }
}
