<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('products', function(Blueprint $t){$t->id();$t->foreignId('user_id')->constrained()->cascadeOnDelete();$t->string('name');$t->string('slug');$t->text('description')->nullable();$t->string('type')->default('digital');$t->unsignedBigInteger('price');$t->char('currency',3)->default('NGN');$t->unsignedInteger('stock')->nullable();$t->string('image_path')->nullable();$t->string('file_path')->nullable();$t->boolean('is_active')->default(true);$t->string('status')->default('active')->index();$t->json('metadata')->nullable();$t->timestamps();$t->softDeletes();$t->unique(['user_id','slug']);});
        Schema::create('orders', function(Blueprint $t){$t->id();$t->string('number')->unique();$t->foreignId('customer_id')->nullable()->constrained('users')->nullOnDelete();$t->foreignId('seller_id')->nullable()->constrained('users')->nullOnDelete();$t->string('email');$t->string('status')->default('pending')->index();$t->string('payment_status')->default('pending');$t->string('fulfillment_status')->default('unfulfilled');$t->char('currency',3)->default('NGN');$t->unsignedBigInteger('subtotal');$t->unsignedBigInteger('tax')->default(0);$t->unsignedBigInteger('shipping')->default(0);$t->unsignedBigInteger('total');$t->json('shipping_address')->nullable();$t->string('payment_reference')->nullable();$t->json('metadata')->nullable();$t->timestamps();});
        Schema::create('order_items', function(Blueprint $t){$t->id();$t->foreignId('order_id')->constrained()->cascadeOnDelete();$t->foreignId('product_id')->nullable()->constrained()->nullOnDelete();$t->string('name');$t->unsignedInteger('quantity');$t->unsignedBigInteger('unit_price');$t->unsignedBigInteger('total');$t->json('metadata')->nullable();$t->timestamps();});
        Schema::create('contactless_cards', function(Blueprint $t){$t->id();$t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();$t->foreignId('profile_id')->nullable()->constrained()->nullOnDelete();$t->string('order_number')->unique();$t->uuid('card_uid')->unique();$t->string('printed_name');$t->string('finish')->default('mint');$t->string('status')->default('reserved')->index();$t->string('fulfillment_status')->default('ordered');$t->string('destination_type')->default('profile');$t->text('destination_url')->nullable();$t->json('shipping_address')->nullable();$t->unsignedBigInteger('tap_count')->default(0);$t->timestamp('activated_at')->nullable();$t->timestamp('last_tapped_at')->nullable();$t->timestamps();});
    }
    public function down(): void { foreach(['contactless_cards','order_items','orders','products'] as $table) Schema::dropIfExists($table); }
};
