<?php
use Illuminate\Database\Migrations\Migration;use Illuminate\Database\Schema\Blueprint;use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{
  Schema::create('product_collections',function(Blueprint $t){$t->id();$t->foreignId('user_id')->constrained()->cascadeOnDelete();$t->string('name');$t->string('slug');$t->text('description')->nullable();$t->string('image_path')->nullable();$t->boolean('is_active')->default(true);$t->unsignedInteger('sort_order')->default(0);$t->timestamps();$t->unique(['user_id','slug']);});
  Schema::create('collection_product',function(Blueprint $t){$t->foreignId('product_collection_id')->constrained()->cascadeOnDelete();$t->foreignId('product_id')->constrained()->cascadeOnDelete();$t->unsignedInteger('sort_order')->default(0);$t->primary(['product_collection_id','product_id']);});
  Schema::create('halo_assistant_actions',function(Blueprint $t){$t->id();$t->foreignId('user_id')->constrained()->cascadeOnDelete();$t->string('type');$t->string('step');$t->string('status')->default('active')->index();$t->json('payload')->nullable();$t->timestamp('completed_at')->nullable();$t->timestamps();$t->index(['user_id','type','status']);});
 }
 public function down():void{Schema::dropIfExists('halo_assistant_actions');Schema::dropIfExists('collection_product');Schema::dropIfExists('product_collections');}
};
