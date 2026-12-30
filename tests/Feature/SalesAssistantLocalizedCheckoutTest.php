<?php

namespace Tests\Feature;

use App\Jobs\SalesAssistant\ProcessConversation;
use App\Models\Order;
use App\Models\Plan;
use App\Models\Product;
use App\Models\SalesAssistant\Connection;
use App\Models\SalesAssistant\Conversation;
use App\Models\SalesAssistant\Message;
use App\Models\SalesAssistant\Settings;
use App\Models\User;
use App\Services\SalesAssistant\Commerce;
use App\Services\SalesAssistant\Inbox;
use App\Services\SalesAssistant\Payments;
use App\Services\SalesAssistant\Transport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SalesAssistantLocalizedCheckoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['sales_assistant.enabled' => true, 'sales_assistant.simulator' => true, 'sales_assistant.whatsapp_provider' => 'meta',
            'sales_assistant.payment_provider' => 'paystack', 'services.payments.driver' => 'paystack', 'services.paystack.secret_key' => 'sk_test_fixture']);
        Queue::fake();
        Mail::fake();
        Http::preventStrayRequests();
    }

    private function fixture(string $language): array
    {
        $plan = Plan::firstOrCreate(['slug' => 'localized-checkout'], ['name' => 'Localized checkout', 'features' => ['whatsapp_ai' => true], 'limits' => ['whatsapp_orders' => 100]]);
        $owner = User::factory()->create(['plan_id' => $plan->id]);
        Settings::create(['user_id' => $owner->id, 'enabled' => true, 'auto_orders' => true, 'auto_payments' => true, 'language_preference' => $language]);
        $connection = Connection::create(['user_id' => $owner->id, 'provider' => 'meta', 'status' => 'connected', 'phone_number_id' => 'localized-'.$owner->id, 'waba_id' => 'fixture-waba-'.$owner->id, 'access_token' => 'fixture-token']);
        $conversation = Conversation::create(['user_id' => $owner->id, 'connection_id' => $connection->id, 'customer_key' => '2349000'.$owner->id, 'last_customer_at' => now()]);
        $product = Product::create(['user_id' => $owner->id, 'name' => 'Wetin Dey Inside — Creator Edition', 'slug' => 'creator-edition', 'price' => 31000, 'stock' => 3, 'type' => 'digital', 'is_active' => true]);

        return [$conversation, $product];
    }

    private function inbound(Conversation $conversation, string $text): Message
    {
        return app(Inbox::class)->message($conversation->connection, ['id' => 'localized-'.str()->uuid(), 'from' => $conversation->customer_key, 'type' => 'text', 'text' => ['body' => $text], 'timestamp' => now()->timestamp]);
    }

    private function ordered(Conversation $conversation, Product $product): array
    {
        $this->inbound($conversation, 'Abeg I wan buy this guide');
        $commerce = app(Commerce::class);
        $commerce->setItem($conversation, $product->id, 2);
        $commerce->updateDetails($conversation, ['name' => 'Joy Example', 'email' => 'joy@example.test', 'method' => 'digital']);
        $source = $this->inbound($conversation, 'CHECKOUT');
        $reply = $commerce->prepare($conversation, $source)['backend_reply'];
        $quote = $commerce->cart($conversation)->quote;
        app(Transport::class)->enqueue($conversation, $reply, 'reply:'.$source->id)->update(['status' => 'accepted']);
        $confirmation = $this->inbound($conversation, 'CONFIRM '.$quote['code']);
        $result = $commerce->confirm($conversation, $confirmation, $quote['code']);
        $commerce->confirm($conversation, $confirmation, $quote['code']);

        return [$reply, Order::findOrFail($result['order_id']), $confirmation, $quote];
    }

    public static function languages(): array
    {
        return [['en'], ['pcm'], ['auto']];
    }

    #[DataProvider('languages')]
    public function test_each_language_preserves_order_confirmation_stock_payment_links_and_verified_amounts(string $language): void
    {
        [$conversation, $product] = $this->fixture($language);
        [$reply, $order, $confirmation, $quote] = $this->ordered($conversation, $product);
        $this->assertStringStartsWith($language === 'en' ? 'Please review your order:' : 'Abeg check your order:', $reply);
        foreach ([$product->name.' × 2 — NGN 62,000', 'Total: NGN 62,000', 'Joy Example', 'joy@example.test', 'CONFIRM '.$quote['code']] as $fact) {
            $this->assertStringContainsString($fact, $reply);
        }
        $this->assertSame(62000, (int) $order->total);
        $this->assertSame('pending', $order->payment_status);
        $this->assertSame($product->name, $order->items()->firstOrFail()->name);
        $this->assertSame(1, $product->fresh()->stock);
        Http::fake([
            'api.paystack.co/transaction/initialize' => Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/unchanged-'.$order->id, 'reference' => $order->payment_reference]]),
            'api.paystack.co/transaction/verify/*' => Http::response(['status' => true, 'data' => ['status' => 'success', 'reference' => $order->payment_reference, 'amount' => 6200000, 'currency' => 'NGN', 'id' => 100000 + $order->id]]),
        ]);
        $payment = app(Payments::class)->generate($conversation, $order->id);
        $this->assertSame('https://checkout.paystack.com/unchanged-'.$order->id, $payment['url']);
        $this->assertSame($order->payment_reference, $payment['reference']);
        app(Payments::class)->generate($conversation, $order->id);
        app(Payments::class)->verify($conversation, $order->id);
        app(Payments::class)->verify($conversation, $order->id);
        Http::assertSentCount(3); // One initialization, two existing verification requests; no language API.
        $receipt = Message::where('idempotency_key', 'payment:'.$order->id)->firstOrFail()->body;
        $this->assertStringStartsWith($language === 'en' ? 'Payment verified for ' : 'We don verify payment for ', $receipt);
        $this->assertStringContainsString($order->number, $receipt);
        $this->assertStringContainsString('NGN 62,000', $receipt);
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame(1, $product->fresh()->stock);
        $this->assertSame(1, Message::where('idempotency_key', 'payment:'.$order->id)->count());
        $this->assertSame(1, Order::where('seller_id', $conversation->user_id)->count());
    }

    public function test_auto_payment_notification_uses_latest_customer_language_without_changing_payment_binding(): void
    {
        [$conversation, $product] = $this->fixture('auto');
        [$reply, $order] = $this->ordered($conversation, $product);
        $this->assertStringStartsWith('Abeg check your order:', $reply);
        $this->inbound($conversation, 'Please continue in English');
        Http::fake(['api.paystack.co/transaction/verify/*' => Http::response(['status' => true, 'data' => ['status' => 'success', 'reference' => $order->payment_reference, 'amount' => 6200000, 'currency' => 'NGN', 'id' => 200000 + $order->id]])]);
        app(Payments::class)->verify($conversation, $order->id);
        $receipt = Message::where('idempotency_key', 'payment:'.$order->id)->firstOrFail()->body;
        $this->assertStringStartsWith('Payment verified for ', $receipt);
        $this->assertStringContainsString($order->number, $receipt);
        $this->assertSame('paid', $order->fresh()->payment_status);
        Http::assertSentCount(1);
    }

    public function test_pidgin_support_handoff_does_not_call_the_model_or_modify_manual_replies(): void
    {
        [$conversation] = $this->fixture('pcm');
        $conversation->connection->update(['provider' => 'mock']);
        $source = $this->inbound($conversation, 'Abeg, I want to speak to a human');
        (new ProcessConversation($conversation->id))->handle(app(Transport::class));
        $reply = Message::where('idempotency_key', 'handoff:'.$source->id)->firstOrFail();
        $this->assertStringContainsString('We don ask the seller to help', $reply->body);
        $this->assertSame('human', $conversation->fresh()->mode);
        $manual = 'Exact merchant text: Blue Guide, NGN 31,000.';
        $queued = app(Transport::class)->enqueue($conversation, $manual, 'manual-language-fixture', 'human');
        $this->assertSame($manual, $queued->body);
        Http::assertNothingSent();
    }
}
