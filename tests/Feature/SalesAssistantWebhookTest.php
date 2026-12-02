<?php

namespace Tests\Feature;

use App\Jobs\SalesAssistant\ProcessEvent;
use App\Models\SalesAssistant\Connection;
use App\Models\SalesAssistant\Conversation;
use App\Models\SalesAssistant\Message;
use App\Models\SalesAssistant\WebhookEvent;
use App\Models\User;
use App\Services\SalesAssistant\Inbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SalesAssistantWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['sales_assistant.enabled' => true, 'sales_assistant.meta.app_secret' => 'test-secret', 'sales_assistant.meta.verify_token' => 'test-verify']);
        Queue::fake();
    }

    private function connection(): Connection
    {
        return Connection::create(['user_id' => User::factory()->create()->id, 'provider' => 'meta', 'status' => 'connected', 'phone_number_id' => '123', 'waba_id' => '456']);
    }

    private function payload(string $phone = '123'): array
    {
        return ['object' => 'whatsapp_business_account', 'entry' => [['id' => '456', 'changes' => [['field' => 'messages', 'value' => ['metadata' => ['phone_number_id' => $phone], 'messages' => [['id' => 'wamid.test', 'from_user_id' => 'US.test1', 'timestamp' => now()->timestamp, 'type' => 'text', 'text' => ['body' => 'Hello']]]]]]]]];
    }

    private function signed(array $data)
    {
        $body = json_encode($data);

        return $this->call('POST', '/webhooks/whatsapp-sales', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'test-secret')], $body);
    }

    public function test_verification_requires_nonempty_matching_token(): void
    {
        $this->get('/webhooks/whatsapp-sales?hub.mode=subscribe&hub.verify_token=test-verify&hub.challenge=42')->assertOk()->assertSee('42');
        config(['sales_assistant.meta.verify_token' => '']);
        $this->get('/webhooks/whatsapp-sales?hub.mode=subscribe&hub.challenge=42')->assertForbidden();
    }

    public function test_invalid_signatures_cannot_store_messages(): void
    {
        $this->connection();
        $this->postJson('/webhooks/whatsapp-sales', $this->payload())->assertForbidden();
        $this->assertSame(0, WebhookEvent::count());
    }

    public function test_signed_webhooks_are_durable_deduplicated_and_do_not_process_synchronously(): void
    {
        $this->connection();
        $this->signed($this->payload())->assertOk();
        $this->signed($this->payload())->assertOk();
        $this->assertSame(1, WebhookEvent::count());
        $this->assertSame(0, Message::count());
        Queue::assertPushed(ProcessEvent::class);
        $this->assertSame('Hello', data_get(WebhookEvent::first()->payload, 'messages.0.text.body'));
    }

    public function test_unknown_phone_and_waba_are_not_routed_to_merchants(): void
    {
        $this->connection();
        $this->signed($this->payload('other'))->assertOk();
        $payload = $this->payload();
        $payload['entry'][0]['id'] = 'wrong';
        $this->signed($payload)->assertOk();
        $this->assertSame(0, WebhookEvent::count());
    }

    public function test_message_level_replays_and_business_scoped_identity(): void
    {
        $c = $this->connection();
        $message = data_get($this->payload(), 'entry.0.changes.0.value.messages.0');
        app(Inbox::class)->message($c, $message);
        app(Inbox::class)->message($c, $message);
        $this->assertSame(1, Message::count());
        $this->assertSame('US.test1', Conversation::first()->customer_key);
    }
}
