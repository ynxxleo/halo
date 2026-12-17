<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\SalesAssistant\Conversation;
use App\Models\SalesAssistant\Knowledge;
use App\Models\SalesAssistant\Message;
use App\Models\SalesAssistant\Settings;
use App\Models\SalesAssistant\WebhookEvent;
use App\Models\User;
use App\Services\SalesAssistant\Connections;
use App\Services\SalesAssistant\Inbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SalesAssistantDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['sales_assistant.enabled' => true, 'sales_assistant.simulator' => true]);
        Queue::fake();
    }

    public function test_authentication_and_all_dashboard_sections_render(): void
    {
        $this->get('/whatsapp-ai')->assertRedirect('/login');
        $user = User::factory()->create(['plan'=>'studio','plan_id'=>\App\Models\Plan::where('slug','studio')->value('id')]);
        $this->actingAs($user);
        foreach (['overview', 'connection', 'conversations', 'settings', 'knowledge', 'analytics', 'simulator'] as $section) {
            $this->get('/whatsapp-ai?section='.$section)->assertOk()->assertSee('WhatsApp AI');
        }
    }

    public function test_inbox_and_export_cannot_access_other_merchant(): void
    {
        $owner = User::factory()->create(['plan'=>'studio','plan_id'=>\App\Models\Plan::where('slug','studio')->value('id')]);
        $other = User::factory()->create(['plan'=>'studio','plan_id'=>\App\Models\Plan::where('slug','studio')->value('id')]);
        $conn = app(Connections::class)->mock($owner);
        $c = Conversation::create(['user_id' => $owner->id, 'connection_id' => $conn->id, 'customer_key' => '2348000000000']);
        $this->actingAs($other)->get('/whatsapp-ai?section=conversations&conversation='.$c->id)->assertNotFound();
        $this->get('/whatsapp-ai/conversations/'.$c->id.'/export')->assertNotFound();
        $this->post('/whatsapp-ai/conversations/'.$c->id.'/takeover', ['mode' => 'human'])->assertNotFound();
        $this->delete('/whatsapp-ai/conversations/'.$c->id)->assertNotFound();
    }

    public function test_simulator_is_unavailable_in_production_and_feature_can_be_disabled(): void
    {
        $user = User::factory()->create(['plan'=>'studio','plan_id'=>\App\Models\Plan::where('slug','studio')->value('id')]);
        $this->actingAs($user);
        $this->app->instance('env', 'production');
        $this->withSession(['_token' => 'production-test'])->post('/whatsapp-ai/simulate', ['_token' => 'production-test', 'content' => 'Hello', 'customer_key' => '2348000000000', 'scenario' => 'message'])->assertNotFound();
        config(['sales_assistant.enabled' => false]);
        $this->get('/whatsapp-ai')->assertForbidden();
    }

    public function test_simulation_only_creates_durable_mock_event(): void
    {
        $user = User::factory()->create(['plan'=>'studio','plan_id'=>\App\Models\Plan::where('slug','studio')->value('id')]);
        $this->actingAs($user)->post('/whatsapp-ai/simulate', ['content' => 'Show products', 'customer_key' => '2348000000000', 'scenario' => 'duplicate'])->assertRedirect();
        $this->assertSame(1, WebhookEvent::count());
        $this->assertSame('mock', WebhookEvent::first()->connection->provider);
        $this->assertSame(0, Order::count());
    }

    public function test_manual_reply_pauses_ai_and_is_idempotent(): void
    {
        $user = User::factory()->create(['plan'=>'studio','plan_id'=>\App\Models\Plan::where('slug','studio')->value('id')]);
        $conn = app(Connections::class)->mock($user);
        Settings::create(['user_id' => $user->id, 'enabled' => true]);
        $c = Conversation::create(['user_id' => $user->id, 'connection_id' => $conn->id, 'customer_key' => '2348000000000', 'last_customer_at' => now()]);
        $data = ['content' => 'I can help with that.', 'reply_key' => (string) str()->uuid()];
        $this->actingAs($user);
        $this->post('/whatsapp-ai/conversations/'.$c->id.'/reply', $data)->assertRedirect();
        $this->post('/whatsapp-ai/conversations/'.$c->id.'/reply', $data)->assertRedirect();
        $this->assertSame('human', $c->fresh()->mode);
        $this->assertSame(1, Message::count());
        $this->get('/whatsapp-ai?section=conversations&conversation='.$c->id)->assertOk()->assertSee('I can help with that.');
    }

    public function test_private_knowledge_upload_and_tenant_authorization(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create(['plan'=>'studio','plan_id'=>\App\Models\Plan::where('slug','studio')->value('id')]);
        $this->actingAs($owner);
        $this->post('/whatsapp-ai/knowledge', ['kind' => 'document', 'title' => 'Refunds', 'file' => UploadedFile::fake()->createWithContent('policy.txt', 'Refund requests go to the merchant.')])->assertRedirect();
        $entry = Knowledge::firstOrFail();
        Storage::disk('local')->assertExists($entry->document_path);
        $this->actingAs(User::factory()->create(['plan'=>'studio','plan_id'=>\App\Models\Plan::where('slug','studio')->value('id')]))->delete('/whatsapp-ai/knowledge/'.$entry->id)->assertNotFound();
        $this->assertSame(1, Knowledge::count());
    }

    public function test_admin_controls_exclude_credentials_and_are_role_gated(): void
    {
        $user = User::factory()->create(['plan'=>'studio','plan_id'=>\App\Models\Plan::where('slug','studio')->value('id')]);
        $this->actingAs($user)->get('/admin/whatsapp-ai')->assertForbidden();
        $admin = User::factory()->create(['role' => 'super_admin']);
        $this->actingAs($admin)->get('/admin/whatsapp-ai')->assertOk()->assertDontSee('access_token');
        $this->post('/admin/whatsapp-ai', ['paused' => 1, 'model' => 'example-approved-model', 'monthly_spend_usd' => 25])->assertRedirect();
        $this->assertDatabaseHas('audit_logs', ['action' => 'sales.platform.updated', 'user_id' => $admin->id]);
    }

    public function test_deletion_erases_content_and_keeps_tombstone_for_financial_reconciliation(): void
    {
        $user = User::factory()->create(['plan'=>'studio','plan_id'=>\App\Models\Plan::where('slug','studio')->value('id')]);
        $conn = app(Connections::class)->mock($user);
        $m = app(Inbox::class)->message($conn, ['id' => 'test-erasure', 'from' => '2348000000000', 'type' => 'text', 'text' => ['body' => 'private customer phrase']]);
        $this->actingAs($user)->delete('/whatsapp-ai/conversations/'.$m->conversation_id)->assertRedirect();
        $this->assertSame(0, Message::count());
        $this->assertStringStartsWith('deleted:', Conversation::first()->customer_key);
        $this->assertTrue(Conversation::first()->opted_out);
    }
}
