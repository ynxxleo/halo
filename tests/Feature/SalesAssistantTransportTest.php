<?php

namespace Tests\Feature;

use App\Models\SalesAssistant\Conversation;
use App\Models\SalesAssistant\Settings;
use App\Models\User;
use App\Services\SalesAssistant\Connections;
use App\Services\SalesAssistant\ConversationControl;
use App\Services\SalesAssistant\Transport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesAssistantTransportTest extends TestCase
{
    use RefreshDatabase;

    private function conversation(): Conversation
    {
        config(['sales_assistant.enabled' => true, 'sales_assistant.simulator' => true]);
        $user = User::factory()->create();
        $conn = app(Connections::class)->mock($user);
        Settings::create(['user_id' => $user->id, 'enabled' => true]);

        return Conversation::create(['user_id' => $user->id, 'connection_id' => $conn->id, 'customer_key' => 'US.test1', 'last_customer_at' => now()]);
    }

    public function test_expired_window_blocks_freeform_delivery(): void
    {
        $c = $this->conversation();
        $c->update(['last_customer_at' => now()->subHours(25)]);
        $message = app(Transport::class)->enqueue($c, 'Hello', 'test-expired');
        app(Transport::class)->send($message);
        $this->assertSame('window_expired', $message->fresh()->error_code);
    }

    public function test_takeover_cancels_pending_ai_and_generation_rejects_stale_work(): void
    {
        $c = $this->conversation();
        $message = app(Transport::class)->enqueue($c, 'Hello', 'test-takeover');
        app(ConversationControl::class)->pause($c, 'manual', $c->user_id);
        app(Transport::class)->send($message);
        $this->assertSame('cancelled', $message->fresh()->status);
        $this->assertSame(1, $c->fresh()->generation);
    }

    public function test_delivery_status_is_monotonic_and_tenant_scoped(): void
    {
        $c = $this->conversation();
        $transport = app(Transport::class);
        $m = $transport->enqueue($c, 'Hello', 'test-status');
        $transport->send($m);
        $m->refresh();
        $transport->status($c->connection, ['id' => $m->provider_id, 'status' => 'read']);
        $transport->status($c->connection, ['id' => $m->provider_id, 'status' => 'delivered']);
        $transport->status($c->connection, ['id' => $m->provider_id, 'status' => 'failed']);
        $this->assertSame('read', $m->fresh()->status);
        $other = $this->conversation();
        $transport->status($other->connection, ['id' => $m->provider_id, 'status' => 'failed', 'biz_opaque_callback_data' => 'halo-sales:'.$m->id]);
        $this->assertSame('read', $m->fresh()->status);
    }
}
