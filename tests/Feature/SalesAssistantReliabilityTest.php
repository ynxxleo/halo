<?php

namespace Tests\Feature;

use App\Jobs\SalesAssistant\ProcessConversation;
use App\Models\SalesAssistant\Conversation;
use App\Models\SalesAssistant\Message;
use App\Models\SalesAssistant\Settings;
use App\Models\User;
use App\Services\SalesAssistant\Connections;
use App\Services\SalesAssistant\Inbox;
use App\Services\SalesAssistant\Transport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SalesAssistantReliabilityTest extends TestCase
{
    use RefreshDatabase;

    private function connection()
    {
        config(['sales_assistant.enabled' => true, 'sales_assistant.simulator' => true]);
        Queue::fake();
        $u = User::factory()->create();
        Settings::create(['user_id' => $u->id, 'enabled' => true]);

        return app(Connections::class)->mock($u);
    }

    public function test_stop_at_durable_reception_prevents_an_older_queued_reply(): void
    {
        $conn = $this->connection();
        $inbox = app(Inbox::class);
        $incoming = $inbox->message($conn, ['id' => 'first', 'from' => '2348000000000', 'type' => 'text', 'text' => ['body' => 'Hello']]);
        $c = $incoming->conversation;
        $out = app(Transport::class)->enqueue($c, 'Older reply', 'older-reply');
        $inbox->store($conn, ['messages' => [['id' => 'stop-event', 'from' => '2348000000000', 'type' => 'text', 'text' => ['body' => 'STOP']]]]);
        app(Transport::class)->send($out);
        $this->assertNotContains($out->fresh()->status, ['sent', 'accepted', 'delivered', 'read']);
        $this->assertTrue($c->fresh()->opted_out);
    }

    public function test_phone_and_bsuid_share_consent_and_conversation(): void
    {
        $conn = $this->connection();
        $inbox = app(Inbox::class);
        $first = $inbox->message($conn, ['id' => 'one', 'from' => '2348000000000', 'type' => 'text', 'text' => ['body' => 'STOP']]);
        $second = $inbox->message($conn, ['id' => 'two', 'from' => '2348000000000', 'from_user_id' => 'US.identity1', 'type' => 'text', 'text' => ['body' => 'Hello']]);
        $this->assertSame($first->conversation_id, $second->conversation_id);
        $this->assertSame(1, Conversation::count());
        $this->assertTrue($second->conversation->opted_out);
    }

    public function test_conversation_lock_prevents_concurrent_processing(): void
    {
        $conn = $this->connection();
        $m = app(Inbox::class)->message($conn, ['id' => 'one', 'from' => '2348000000000', 'type' => 'text', 'text' => ['body' => 'Hello']]);
        $lock = Cache::lock('sales:conversation:'.$m->conversation_id, 180);
        $this->assertTrue($lock->get());
        (new ProcessConversation($m->conversation_id))->handle(app(Transport::class));
        $this->assertNull($m->fresh()->processed_at);
        $this->assertSame(1, Message::count());
        $lock->release();
        (new ProcessConversation($m->conversation_id))->handle(app(Transport::class));
        $this->assertNotNull($m->fresh()->processed_at);
    }

    public function test_interrupted_sends_become_unknown_and_are_never_blindly_retried(): void
    {
        $conn = $this->connection();
        $m = app(Inbox::class)->message($conn, ['id' => 'one', 'from' => '2348000000000', 'type' => 'text', 'text' => ['body' => 'Hello']]);
        $out = app(Transport::class)->enqueue($m->conversation, 'Hello', 'interrupted');
        $out->update(['status' => 'sending', 'updated_at' => now()->subMinutes(4)]);
        $this->artisan('sales:recover')->assertExitCode(0);
        $this->assertSame('unknown', $out->fresh()->status);
        $this->assertSame('human', $m->conversation->fresh()->mode);
    }

    public function test_retry_exhaustion_does_not_create_infinite_recovery_loop(): void
    {
        $conn = $this->connection();
        $m = app(Inbox::class)->message($conn, ['id' => 'one', 'from' => '2348000000000', 'type' => 'text', 'text' => ['body' => 'Hello']]);
        $out = app(Transport::class)->enqueue($m->conversation, 'Hello', 'fail');
        (new ProcessConversation($m->conversation_id))->failed(new \RuntimeException('private exception text'));
        $this->assertSame('failed', $out->fresh()->status);
        $this->assertNotNull($m->fresh()->processed_at);
        $this->assertDatabaseMissing('sales_messages', ['error_code' => 'private exception text']);
    }

    public function test_cron_worker_returns_when_overlap_lock_is_held(): void
    {
        $this->connection();
        $lock = Cache::lock('sales:cron-worker', 240);
        $lock->get();
        $this->artisan('sales:work')->expectsOutput('Another short worker is active.')->assertExitCode(0);
        $lock->release();
    }
}
