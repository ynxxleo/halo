<?php

namespace Tests\Feature;

use App\Jobs\SalesAssistant\ProcessConversation;
use App\Jobs\SalesAssistant\ProcessEvent;
use App\Jobs\SalesAssistant\SendAdminAlert;
use App\Mail\HaloMail;
use App\Models\Order;
use App\Models\Plan;
use App\Models\Product;
use App\Models\SalesAssistant\Alert;
use App\Models\SalesAssistant\Cart;
use App\Models\SalesAssistant\Connection;
use App\Models\SalesAssistant\Conversation;
use App\Models\SalesAssistant\Followup;
use App\Models\SalesAssistant\Message;
use App\Models\SalesAssistant\PaymentReceipt;
use App\Models\SalesAssistant\PlatformSettings;
use App\Models\SalesAssistant\Settings;
use App\Models\SalesAssistant\Template;
use App\Models\SalesAssistant\ToolExecution;
use App\Models\SalesAssistant\Usage;
use App\Models\User;
use App\Services\SalesAssistant\Access;
use App\Services\SalesAssistant\Alerts;
use App\Services\SalesAssistant\Analytics;
use App\Services\SalesAssistant\Connections;
use App\Services\SalesAssistant\Followups;
use App\Services\SalesAssistant\Inbox;
use App\Services\SalesAssistant\Media;
use App\Services\SalesAssistant\Providers\ProviderFailure;
use App\Services\SalesAssistant\Transport;
use App\Services\SalesAssistant\UsageMeter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SalesAssistantAdvancedTest extends TestCase
{
    use RefreshDatabase;

    private function live(): Connection
    {
        config(['sales_assistant.enabled' => true, 'sales_assistant.simulator' => true, 'sales_assistant.whatsapp_provider' => 'meta',
            'sales_assistant.meta.app_id' => 'app-fixture', 'sales_assistant.meta.app_secret' => 'secret-fixture', 'sales_assistant.meta.config_id' => 'config-fixture']);
        Queue::fake();
        Http::preventStrayRequests();
        $plan = Plan::create(['name' => 'Fixture', 'slug' => 'fixture', 'features' => ['whatsapp_ai' => true, 'whatsapp_analytics' => true]]);
        $u = User::factory()->create(['plan_id' => $plan->id]);
        Settings::create(['user_id' => $u->id, 'enabled' => true]);

        return Connection::create(['user_id' => $u->id, 'provider' => 'meta', 'phone_number_id' => '123', 'waba_id' => '456', 'access_token' => 'fixture-token', 'status' => 'connected']);
    }

    public function test_live_malformed_timestamps_are_retained_without_opening_a_window(): void
    {
        $conn = $this->live();
        foreach ([null, '1e9', -1, '999999999999999999', now()->timestamp * 1000, now()->timestamp + 86400, [], 1.234, '2026-01-01'] as $i => $timestamp) {
            $m = app(Inbox::class)->message($conn, ['id' => 'bad-time-'.$i, 'from' => '23480000000'.sprintf('%02d', $i), 'timestamp' => $timestamp, 'type' => 'text', 'text' => ['body' => 'CHECKOUT']]);
            $this->assertNotNull($m);
            $this->assertNotNull($m->processed_at);
            $this->assertSame('invalid_timestamp', $m->error_code);
            $this->assertNull($m->conversation->last_customer_at);
            $this->assertFalse($m->conversation->windowOpen());
        }
    }

    public function test_history_echoes_and_reversed_arrivals_do_not_extend_the_service_window(): void
    {
        $conn = $this->live();
        $inbox = app(Inbox::class);
        $history = $inbox->message($conn, ['id' => 'historical', 'from' => '2348000000000', 'timestamp' => now()->subDays(2)->timestamp, 'type' => 'text', 'text' => ['body' => 'Hello']], false, true);
        $this->assertNull($history->conversation->last_customer_at);
        $this->assertNotNull($history->processed_at);
        $new = $inbox->message($conn, ['id' => 'current', 'from' => '2348000000000', 'timestamp' => now()->subMinute()->timestamp, 'type' => 'text', 'text' => ['body' => 'Hello']]);
        $expected = $new->conversation->last_customer_at->timestamp;
        $inbox->message($conn, ['id' => 'old', 'from' => '2348000000000', 'timestamp' => now()->subDays(2)->timestamp, 'type' => 'text', 'text' => ['body' => 'Old message']]);
        $echo = $inbox->message($conn, ['id' => 'business-echo', 'to' => '2348000000000', 'timestamp' => now()->timestamp, 'type' => 'text', 'text' => ['body' => 'I will help']], true);
        $this->assertSame($expected, $echo->conversation->last_customer_at->timestamp);
        $this->assertSame('human', $echo->conversation->mode);
    }

    public function test_embedded_signup_validates_phone_membership_and_owner_before_saving(): void
    {
        $conn = $this->live();
        $user = $conn->merchant;
        Http::fake(['*/oauth/access_token*' => Http::response(['access_token' => 'exchanged-fixture']),
            '*/debug_token*' => Http::response(['data' => ['app_id' => 'app-fixture', 'is_valid' => true, 'scopes' => ['whatsapp_business_management', 'whatsapp_business_messaging']]]),
            '*/999/phone_numbers*' => Http::response(['data' => [['id' => '777', 'display_phone_number' => 'Fixture']]])]);
        try {
            app(Connections::class)->exchange($user, ['code' => 'code-fixture', 'phone_number_id' => '888', 'waba_id' => '999']);
            $this->fail('Foreign phone accepted.');
        } catch (ProviderFailure $e) {
            $this->assertSame('phone_not_authorized_for_account', $e->reason);
        }
        $this->assertSame(1, Connection::count());
        Http::fake(['*/oauth/access_token*' => Http::response(['access_token' => 'exchanged-fixture']),
            '*/debug_token*' => Http::response(['data' => ['app_id' => 'app-fixture', 'is_valid' => true, 'scopes' => ['whatsapp_business_management', 'whatsapp_business_messaging']]]),
            '*/456/phone_numbers*' => Http::response(['data' => [['id' => '777', 'display_phone_number' => 'Fixture']]])]);
        $other = User::factory()->create(['plan_id' => $user->plan_id]);
        try {
            app(Connections::class)->exchange($other, ['code' => 'other-code', 'phone_number_id' => '777', 'waba_id' => '456']);
            $this->fail('Shared WABA owner accepted.');
        } catch (HttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
        }
    }

    public function test_coexistence_skips_number_registration_and_requests_official_sync(): void
    {
        $conn = $this->live();
        $conn->update(['status' => 'pending']);
        config(['sales_assistant.meta.coexistence' => true]);
        Http::fake(['*/123?*' => Http::response(['is_on_biz_app' => true, 'platform_type' => 'CLOUD_API']),
            '*/456/subscribed_apps' => Http::response(['success' => true]), '*/123/smb_app_data' => Http::response(['request_id' => 'sync-fixture'])]);
        app(Connections::class)->finish($conn, null);
        $this->assertTrue($conn->fresh()->coexistence);
        $this->assertSame('connected', $conn->fresh()->status);
        Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/register'));
        Http::assertSent(fn ($r) => ($r->data()['sync_type'] ?? null) === 'history');
        Http::assertSent(fn ($r) => ($r->data()['sync_type'] ?? null) === 'smb_app_state_sync');
    }

    public function test_media_rejects_an_untrusted_download_host_before_fetching_it(): void
    {
        $conn = $this->live();
        $m = app(Inbox::class)->message($conn, ['id' => 'image', 'from' => '2348000000000', 'timestamp' => now()->timestamp, 'type' => 'image', 'image' => ['id' => '789']]);
        Http::fake(['*/789?*' => Http::response(['url' => 'https://internal.example/private', 'file_size' => 100, 'sha256' => 'fixture'])]);
        try {
            app(Media::class)->download($m->conversation, $m);
            $this->fail('Untrusted host fetched.');
        } catch (ProviderFailure $e) {
            $this->assertSame('media_host_rejected', $e->reason);
        }
        Http::assertSentCount(1);
    }

    public function test_media_download_validates_bytes_mime_and_provider_hash(): void
    {
        $conn = $this->live();
        $m = app(Inbox::class)->message($conn, ['id' => 'image', 'from' => '2348000000000', 'timestamp' => now()->timestamp, 'type' => 'image', 'image' => ['id' => '789']]);
        $bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Wl6n1sAAAAASUVORK5CYII=');
        $corrupt = false;
        Http::fake(function ($request) use ($bytes, &$corrupt) {
            return str_contains($request->url(), 'graph.facebook.com') ? Http::response(['url' => 'https://lookaside.fbsbx.com/fixture', 'file_size' => strlen($bytes), 'sha256' => $corrupt ? str_repeat('0', 64) : hash('sha256', $bytes)]) : Http::response($bytes, 200, ['Content-Type' => 'image/png']);
        });
        [$actual,$mime] = app(Media::class)->download($m->conversation, $m);
        $this->assertSame($bytes, $actual);
        $this->assertSame('image/png', $mime);
        $corrupt = true;
        $this->expectException(ProviderFailure::class);
        app(Media::class)->download($m->conversation, $m);
    }

    public function test_followups_recheck_consent_approval_and_daily_frequency(): void
    {
        $conn = $this->live();
        $c = Conversation::create(['user_id' => $conn->user_id, 'connection_id' => $conn->id, 'customer_key' => '2348000000000', 'followup_consent' => true]);
        $t = Template::create(['user_id' => $conn->user_id, 'connection_id' => $conn->id, 'name' => 'fixture', 'language' => 'en', 'category' => 'UTILITY', 'status' => 'APPROVED', 'components' => [['type' => 'BODY', 'text' => 'Please contact your merchant.']]]);
        foreach (['one', 'two'] as $key) {
            Followup::create(['user_id' => $c->user_id, 'conversation_id' => $c->id, 'template_id' => $t->id, 'kind' => 'feedback', 'due_at' => now()->subHour(), 'dedup_key' => $key]);
        }
        $this->assertSame(1, app(Followups::class)->sendDue());
        $this->assertSame(1, Message::count());
        $out = Message::first();
        $c->update(['opted_out' => true, 'followup_consent' => false]);
        app(Transport::class)->send($out);
        $this->assertSame('failed', $out->fresh()->status);
        Http::assertNothingSent();
        $c->update(['opted_out' => false, 'followup_consent' => true]);
        $t->update(['status' => 'REJECTED']);
        $this->travel(2)->days();
        $this->assertSame(0, app(Followups::class)->sendDue());
    }

    public function test_signed_download_requires_paid_verified_order_and_matching_item(): void
    {
        $conn = $this->live();
        Storage::fake('local');
        Storage::disk('local')->put('fixture/guide.txt', 'Fixture guide');
        $p = Product::create(['user_id' => $conn->user_id, 'name' => 'Guide', 'slug' => 'guide', 'type' => 'digital', 'price' => 100, 'file_path' => 'fixture/guide.txt']);
        $o = Order::create(['seller_id' => $conn->user_id, 'email' => 'fixture@example.test', 'subtotal' => 100, 'total' => 100, 'payment_status' => 'pending', 'metadata' => ['source' => 'whatsapp_ai']]);
        $item = $o->items()->create(['product_id' => $p->id, 'name' => 'Guide', 'quantity' => 1, 'unit_price' => 100, 'total' => 100]);
        $link = URL::temporarySignedRoute('sales.order.download', now()->addMinutes(30), ['order' => $o->id, 'item' => $item->id]);
        $this->get($link)->assertStatus(402);
        $o->update(['payment_status' => 'paid']);
        PaymentReceipt::create(['user_id' => $conn->user_id, 'order_id' => $o->id, 'reference' => 'receipt-fixture', 'provider_transaction_id' => '9001', 'amount' => 100, 'currency' => 'NGN']);
        $this->get($link)->assertDownload('guide.txt');
        $this->get($link.'&tampered=1')->assertForbidden();
        $other = Order::create(['seller_id' => $conn->user_id, 'email' => 'other@example.test', 'subtotal' => 100, 'total' => 100]);
        $foreign = $other->items()->create(['product_id' => $p->id, 'name' => 'Other', 'quantity' => 1, 'unit_price' => 100, 'total' => 100]);
        $this->get(URL::temporarySignedRoute('sales.order.download', now()->addMinutes(30), ['order' => $o->id, 'item' => $foreign->id]))->assertStatus(402);
        $this->travel(31)->minutes();
        $this->get($link)->assertForbidden();
    }

    public function test_platform_cost_cap_reserves_budget_and_tool_rounds_share_response_quota(): void
    {
        $conn = $this->live();
        $u = $conn->merchant;
        config(['sales_assistant.limits.responses' => 1, 'sales_assistant.limits.tokens' => 10000, 'sales_assistant.openai.input_usd_per_million' => 1, 'sales_assistant.openai.output_usd_per_million' => 2]);
        PlatformSettings::find(1)->update(['values' => ['monthly_spend_usd' => 0.003]]);
        $meter = app(UsageMeter::class);
        $meter->reserve($u, 'ai:1:0', 'ai', 1000);
        $meter->reserve($u, 'ai:1:1', 'ai', 400);
        try {
            $meter->reserve($u, 'ai:1:2', 'ai', 200);
            $this->fail('Spending cap exceeded.');
        } catch (ValidationException) {
            $this->assertSame(2, Usage::count());
        }
        $this->expectException(ValidationException::class);
        $meter->reserve($u, 'ai:2:0');
    }

    public function test_customer_erasure_scrubs_raw_phone_events_after_bsuid_linking(): void
    {
        $conn = $this->live();
        $inbox = app(Inbox::class);
        $payload = ['messages' => [['id' => 'phone-event', 'from' => '2348000000000', 'timestamp' => now()->timestamp, 'type' => 'text', 'text' => ['body' => 'private fixture']]]];
        $event = $inbox->store($conn, $payload);
        $inbox->ingest($conn, $payload);
        $m = $inbox->message($conn, ['id' => 'linked', 'from' => '2348000000000', 'from_user_id' => 'US.fixture', 'timestamp' => now()->timestamp, 'type' => 'text', 'text' => ['body' => 'Hello']]);
        $this->actingAs($conn->merchant)->delete('/whatsapp-ai/conversations/'.$m->conversation_id)->assertRedirect();
        $this->assertSame([], $event->fresh()->payload['messages']);
    }

    public function test_operations_alerts_are_role_scoped_and_sent_once_without_transcripts(): void
    {
        $conn = $this->live();
        config(['sales_assistant.admin_alerts' => true]);
        Mail::fake();
        $admin = User::factory()->create(['role' => 'super_admin']);
        $conn->update(['status' => 'error']);
        app(Alerts::class)->schedule();
        app(Alerts::class)->schedule();
        $this->assertSame(1, Alert::count());
        $alert = Alert::first();
        $this->assertSame($admin->id, $alert->user_id);
        $job = new SendAdminAlert($alert->id);
        $job->handle();
        $job->handle();
        Mail::assertSent(HaloMail::class, 1);
        $this->assertSame(['Failed connections', 'Unknown outbound sends', 'Failed webhook events', 'Failed background jobs', 'Usage payments needing review'], array_keys($alert->summary));
    }

    public function test_requested_restock_alert_waits_for_stock_and_rechecks_it_before_sending(): void
    {
        $conn = $this->live();
        $c = Conversation::create(['user_id' => $conn->user_id, 'connection_id' => $conn->id, 'customer_key' => '2348000000000', 'followup_consent' => true]);
        $product = Product::create(['user_id' => $c->user_id, 'name' => 'Fixture', 'slug' => 'fixture', 'price' => 100, 'stock' => 0, 'type' => 'physical']);
        $template = Template::create(['user_id' => $c->user_id, 'connection_id' => $conn->id, 'name' => 'restock_fixture', 'language' => 'en', 'status' => 'APPROVED', 'category' => 'MARKETING', 'components' => [['type' => 'BODY', 'text' => 'Your requested stock update is available. Contact the merchant for details.']]]);
        Settings::where('user_id', $c->user_id)->first()->update(['followup_rules' => ['restock' => ['enabled' => true, 'template_id' => $template->id, 'delay_hours' => 1]]]);
        $source = app(Inbox::class)->message($conn, ['id' => 'restock-request', 'from' => $c->customer_key, 'timestamp' => now()->timestamp, 'type' => 'text', 'text' => ['body' => 'Please notify me when this returns']]);
        $service = app(Followups::class);
        $this->assertSame('subscribed', $service->restock($c, $product, $source)['status']);
        $service->scheduleRestocks();
        $this->assertSame(0, Followup::count());
        $product->update(['stock' => 2]);
        $service->scheduleRestocks();
        $service->scheduleRestocks();
        $this->assertSame(1, Followup::count());
        $product->update(['stock' => 0]);
        $this->travel(2)->hours();
        $this->assertSame(0, $service->sendDue());
        $this->assertSame('cancelled', Followup::first()->status);
    }

    public function test_expired_subscription_cannot_keep_live_messaging_entitlement(): void
    {
        $conn = $this->live();
        $u = $conn->merchant;
        $u->planSubscriptions()->create(['plan_id' => $u->plan_id, 'status' => 'active', 'amount' => 100, 'currency' => 'NGN', 'payment_reference' => 'expired-fixture', 'starts_at' => now()->subMonths(2), 'ends_at' => now()->subDay()]);
        $this->assertFalse(app(Access::class)->entitled($u, 'whatsapp_ai'));
        $this->expectException(HttpException::class);
        app(Access::class)->connection($conn);
    }

    public function test_queue_backlog_does_not_legitimize_a_future_webhook_timestamp(): void
    {
        $conn = $this->live();
        $event = app(Inbox::class)->store($conn, ['messages' => [['id' => 'future-backlog', 'from' => '2348000000000', 'timestamp' => now()->addDay()->timestamp, 'type' => 'text', 'text' => ['body' => 'Hello']]]]);
        $this->travel(2)->days();
        (new ProcessEvent($event->id))->handle(app(Inbox::class));
        $message = Message::where('provider_id', 'future-backlog')->firstOrFail();
        $this->assertSame('invalid_timestamp', $message->error_code);
        $this->assertNull($message->conversation->last_customer_at);
    }

    public function test_later_delayed_opt_in_uses_provider_order_and_keeps_human_hold(): void
    {
        $conn = $this->live();
        $inbox = app(Inbox::class);
        $stop = $inbox->message($conn, ['id' => 'stop-delayed', 'from' => '2348000000000', 'timestamp' => now()->subMinutes(2)->timestamp, 'type' => 'text', 'text' => ['body' => 'STOP']]);
        $start = $inbox->message($conn, ['id' => 'start-delayed', 'from' => '2348000000000', 'timestamp' => now()->subMinute()->timestamp, 'type' => 'text', 'text' => ['body' => 'OPT IN']]);
        (new ProcessConversation($stop->conversation_id))->handle(app(Transport::class));
        (new ProcessConversation($start->conversation_id))->handle(app(Transport::class));
        $c = $start->conversation->fresh();
        $this->assertTrue($c->followup_consent);
        $this->assertFalse($c->opted_out);
        $this->assertSame('human', $c->mode);
    }

    public function test_analytics_uses_owned_live_orders_and_recorded_product_demand(): void
    {
        $conn = $this->live();
        $u = $conn->merchant;
        $first = Conversation::create(['user_id' => $u->id, 'connection_id' => $conn->id, 'customer_key' => '2348000000000']);
        Conversation::create(['user_id' => $u->id, 'connection_id' => $conn->id, 'customer_key' => '2348000000001']);
        $p = Product::create(['user_id' => $u->id, 'name' => 'Guide', 'slug' => 'guide', 'price' => 250, 'type' => 'digital']);
        $order = Order::create(['seller_id' => $u->id, 'email' => 'fixture@example.test', 'subtotal' => 500, 'total' => 500, 'payment_status' => 'paid', 'metadata' => ['source' => 'whatsapp_ai']]);
        $order->items()->create(['product_id' => $p->id, 'name' => 'Guide', 'quantity' => 2, 'unit_price' => 250, 'total' => 500]);
        Cart::create(['user_id' => $u->id, 'conversation_id' => $first->id, 'order_id' => $order->id, 'status' => 'ordered']);
        ToolExecution::create(['user_id' => $u->id, 'conversation_id' => $first->id, 'name' => 'get_product_details', 'operation_key' => 'demand-fixture', 'arguments_hash' => str_repeat('0', 64), 'product_id' => $p->id, 'result' => ['id' => $p->id]]);
        foreach ([10, 30] as $seconds) {
            $m = app(Transport::class)->enqueue($first, 'Fixture response', 'metric-'.$seconds);
            $m->update(['status' => 'accepted', 'response_seconds' => $seconds]);
        }
        $analytics = app(Analytics::class)->merchant($u);
        $this->assertSame(2, (int) $analytics['best']->first()->units);
        $this->assertSame(1, (int) $analytics['requested']->first()->enquiries);
        $this->assertSame(20.0, (float) $analytics['response_seconds']);
        $this->actingAs($u)->get('/whatsapp-ai?section=analytics')->assertOk()->assertViewHas('metrics', fn ($m) => $m['conversion'] === 50.0 && $m['revenue'] === 500);
    }
}
