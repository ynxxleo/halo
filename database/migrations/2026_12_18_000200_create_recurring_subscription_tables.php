<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('recurring_plan_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->nullable()->constrained()->nullOnDelete();
            $table->char('identity', 64)->unique();
            $table->char('credential_fingerprint', 64);
            $table->string('billing_interval', 8);
            $table->unsignedBigInteger('amount');
            $table->char('currency', 3)->default('NGN');
            $table->string('status', 16)->default('creating');
            $table->string('provider_plan_code')->nullable();
            $table->unsignedBigInteger('provider_plan_id')->nullable();
            $table->timestamps();
        });
        Schema::create('recurring_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_subscription_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->foreignId('recurring_plan_price_id')->constrained()->restrictOnDelete();
            $table->char('credential_fingerprint', 64);
            $table->string('checkout_reference')->unique();
            $table->string('billing_interval', 8);
            $table->unsignedBigInteger('amount');
            $table->char('currency', 3)->default('NGN');
            $table->string('status', 24)->default('initializing');
            $table->string('provider_plan_code');
            $table->string('customer_code')->nullable();
            $table->string('provider_subscription_code')->nullable();
            $table->timestamp('initial_paid_at')->nullable();
            $table->timestamp('paid_through_at')->nullable();
            $table->timestamp('next_payment_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->unique(['credential_fingerprint', 'provider_subscription_code'], 'recurring_provider_subscription_unique');
            $table->index(['user_id', 'status']);
        });
        Schema::create('recurring_billing_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recurring_subscription_id')->nullable()->constrained()->cascadeOnDelete();
            $table->char('credential_fingerprint', 64);
            $table->string('kind', 24);
            $table->string('invoice_code')->nullable();
            $table->string('transaction_reference')->nullable();
            $table->string('provider_subscription_code')->nullable();
            $table->string('provider_plan_code')->nullable();
            $table->string('customer_code')->nullable();
            $table->unsignedBigInteger('amount')->nullable();
            $table->char('currency', 3)->nullable();
            $table->string('provider_status', 24)->nullable();
            $table->timestamp('period_start')->nullable();
            $table->timestamp('period_end')->nullable();
            $table->timestamps();
            $table->unique(['credential_fingerprint', 'invoice_code'], 'recurring_invoice_unique');
            $table->unique(['credential_fingerprint', 'transaction_reference'], 'recurring_transaction_unique');
            $table->unique(['credential_fingerprint', 'kind', 'provider_subscription_code'], 'recurring_observation_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recurring_billing_receipts');
        Schema::dropIfExists('recurring_subscriptions');
        Schema::dropIfExists('recurring_plan_prices');
    }
};
