<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_connections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('provider', 16);
            $t->string('phone_number_id', 100)->unique();
            $t->string('waba_id', 100);
            $t->string('display_phone', 64)->nullable();
            $t->text('access_token')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->string('status', 24)->default('pending');
            $t->boolean('coexistence')->default(false);
            $t->timestamp('last_checked_at')->nullable();
            $t->string('error_code')->nullable();
            $t->timestamps();
            $t->json('metadata')->nullable();
            $t->index(['user_id', 'provider', 'status']);
        });
        Schema::create('sales_settings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->boolean('enabled')->default(false);
            $t->boolean('suspended')->default(false);
            $t->string('name', 80)->default('Halo');
            $t->string('tone', 24)->default('friendly');
            $t->string('response_length', 16)->default('short');
            $t->boolean('emojis')->default(false);
            $t->boolean('voice_enabled')->default(false);
            $t->boolean('images_enabled')->default(false);
            $t->boolean('auto_orders')->default(false);
            $t->boolean('auto_payments')->default(false);
            $t->text('instructions')->nullable();
            $t->text('greeting')->nullable();
            $t->text('away_message')->nullable();
            $t->text('escalation')->nullable();
            $t->unsignedInteger('resume_minutes')->default(0);
            $t->json('business_hours')->nullable();
            $t->json('delivery_rates')->nullable();
            $t->text('business_address')->nullable();
            $t->boolean('pickup_enabled')->default(false);
            $t->json('followup_rules')->nullable();
            $t->timestamps();
        });
        Schema::create('sales_knowledge', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 24);
            $t->string('title', 160);
            $t->longText('content')->nullable();
            $t->string('document_path')->nullable();
            $t->string('mime', 100)->nullable();
            $t->timestamps();
            $t->index(['user_id', 'kind']);
        });
        Schema::create('sales_conversations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('connection_id')->constrained('sales_connections')->cascadeOnDelete();
            $t->string('customer_key', 128);
            $t->string('customer_name', 120)->nullable();
            $t->string('mode', 12)->default('ai');
            $t->unsignedBigInteger('generation')->default(0);
            $t->unsignedBigInteger('worker_fence')->default(0);
            $t->timestamp('last_customer_at')->nullable();
            $t->timestamp('human_until')->nullable();
            $t->string('human_reason')->nullable();
            $t->boolean('unread')->default(true);
            $t->boolean('opted_out')->default(false);
            $t->boolean('followup_consent')->default(false);
            $t->timestamp('consent_at')->nullable();
            $t->timestamp('consent_event_at')->nullable();
            $t->timestamps();
            $t->unique(['connection_id', 'customer_key']);
            $t->index(['user_id', 'mode', 'updated_at']);
        });
        Schema::create('sales_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('conversation_id')->constrained('sales_conversations')->cascadeOnDelete();
            $t->string('provider_id', 200)->nullable();
            $t->string('idempotency_key', 120)->unique();
            $t->string('direction', 12);
            $t->string('actor', 12);
            $t->string('type', 24)->default('text');
            $t->longText('body')->nullable();
            $t->longText('metadata')->nullable();
            $t->string('status', 24)->default('received');
            $t->unsignedBigInteger('generation')->default(0);
            $t->unsignedInteger('response_seconds')->nullable();
            $t->timestamp('processed_at')->nullable();
            $t->string('error_code')->nullable();
            $t->timestamps();
            $t->unique(['conversation_id', 'direction', 'provider_id'], 'sales_msg_provider_unique');
            $t->index(['conversation_id', 'id']);
            $t->index(['status', 'processed_at']);
        });
        Schema::create('sales_customer_aliases', function (Blueprint $t) {
            $t->id();
            $t->foreignId('connection_id')->constrained('sales_connections')->cascadeOnDelete();
            $t->foreignId('conversation_id')->constrained('sales_conversations')->cascadeOnDelete();
            $t->string('alias_hash', 64);
            $t->unique(['connection_id', 'alias_hash'], 'sales_customer_alias_unique');
        });
        Schema::create('sales_webhook_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('connection_id')->constrained('sales_connections')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('fingerprint', 64)->unique();
            $t->longText('payload');
            $t->string('status', 24)->default('pending');
            $t->unsignedInteger('attempts')->default(0);
            $t->string('error_code')->nullable();
            $t->timestamp('processed_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'created_at']);
        });
        Schema::create('sales_carts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('conversation_id')->index()->constrained('sales_conversations')->cascadeOnDelete();
            $t->json('items')->nullable();
            $t->longText('details')->nullable();
            $t->longText('quote')->nullable();
            $t->unsignedInteger('revision')->default(0);
            $t->string('status', 24)->default('open');
            $t->foreignId('order_id')->nullable()->unique()->constrained()->nullOnDelete();
            $t->json('simulated_order')->nullable();
            $t->timestamps();
        });
        Schema::create('sales_usage', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('event_key', 120)->unique();
            $t->string('kind', 24)->default('ai');
            $t->string('response_key', 100)->nullable()->index();
            $t->string('status', 24)->default('reserved');
            $t->unsignedInteger('input_tokens')->default(0);
            $t->unsignedInteger('output_tokens')->default(0);
            $t->unsignedInteger('reserved_tokens')->default(0);
            $t->unsignedInteger('requests')->default(1);
            $t->decimal('cost_usd', 14, 8)->nullable();
            $t->decimal('reserved_cost_usd', 14, 8)->nullable();
            $t->string('model', 100)->nullable();
            $t->json('metadata')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'kind', 'created_at']);
        });
        Schema::create('sales_tool_executions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('conversation_id')->constrained('sales_conversations')->cascadeOnDelete();
            $t->string('operation_key', 120)->unique();
            $t->string('name', 80);
            $t->string('arguments_hash', 64);
            $t->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $t->longText('result')->nullable();
            $t->timestamps();
        });
        Schema::create('sales_templates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('connection_id')->constrained('sales_connections')->cascadeOnDelete();
            $t->string('provider_id', 100)->nullable();
            $t->string('name', 100);
            $t->string('language', 20);
            $t->string('category', 30);
            $t->string('status', 24);
            $t->json('components')->nullable();
            $t->timestamps();
            $t->unique(['connection_id', 'name', 'language'], 'sales_template_unique');
        });
        Schema::create('sales_followups', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('conversation_id')->constrained('sales_conversations')->cascadeOnDelete();
            $t->foreignId('template_id')->nullable()->constrained('sales_templates')->nullOnDelete();
            $t->string('kind', 30);
            $t->timestamp('due_at');
            $t->string('status', 24)->default('pending');
            $t->string('subject', 120)->nullable();
            $t->string('dedup_key', 120)->unique();
            $t->timestamps();
            $t->index(['status', 'due_at']);
        });
        Schema::create('sales_restock_subscriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('conversation_id')->constrained('sales_conversations')->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->string('status', 24)->default('waiting');
            $t->timestamps();
            $t->unique(['conversation_id', 'product_id'], 'sales_restock_customer_product');
            $t->index('status');
        });
        Schema::create('sales_platform_settings', function (Blueprint $t) {
            $t->id();
            $t->json('values')->nullable();
            $t->timestamps();
        });
        DB::table('sales_platform_settings')->insert(['id' => 1, 'values' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        Schema::create('sales_usage_purchases', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('request_key', 100)->unique();
            $t->string('reference', 100)->unique();
            $t->string('name', 100);
            $t->unsignedBigInteger('amount');
            $t->char('currency', 3)->default('NGN');
            $t->json('credits');
            $t->string('provider_mode', 8);
            $t->string('status', 24)->default('initializing');
            $t->text('payment_url')->nullable();
            $t->string('provider_transaction_id', 100)->nullable()->unique();
            $t->string('verification_status', 24)->default('idle');
            $t->string('error_code')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->timestamp('verification_requested_at')->nullable();
            $t->timestamp('held_at')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'status', 'expires_at']);
            $t->index('verification_status');
        });
        Schema::create('sales_payment_receipts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('order_id')->unique()->constrained()->restrictOnDelete();
            $t->string('reference', 100)->unique();
            $t->string('provider_transaction_id', 100)->unique();
            $t->unsignedBigInteger('amount');
            $t->char('currency', 3);
            $t->timestamps();
        });
        Schema::create('sales_notifications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 30);
            $t->string('recipient', 16);
            $t->string('status', 24)->default('pending');
            $t->string('error_code')->nullable();
            $t->timestamps();
            $t->unique(['order_id', 'kind', 'recipient'], 'sales_notification_unique');
            $t->index(['status', 'created_at']);
        });
        Schema::create('sales_alerts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('dedup_key', 100)->unique();
            $t->json('summary');
            $t->string('status', 24)->default('pending');
            $t->timestamps();
            $t->index('status');
        });
    }

    public function down(): void
    {
        foreach (['sales_alerts', 'sales_notifications', 'sales_payment_receipts', 'sales_usage_purchases', 'sales_platform_settings', 'sales_restock_subscriptions', 'sales_followups', 'sales_templates', 'sales_tool_executions', 'sales_usage', 'sales_carts', 'sales_webhook_events', 'sales_customer_aliases', 'sales_messages', 'sales_conversations', 'sales_knowledge', 'sales_settings', 'sales_connections'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
