<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('profiles', function(Blueprint $t){$t->id();$t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();$t->string('display_name');$t->string('slug')->unique();$t->text('bio')->nullable();$t->string('avatar_path')->nullable();$t->string('theme')->default('soft-editorial');$t->json('colors')->nullable();$t->json('socials')->nullable();$t->boolean('is_published')->default(false);$t->timestamp('published_at')->nullable();$t->unsignedBigInteger('view_count')->default(0);$t->timestamps();$t->softDeletes();});
        Schema::create('links', function(Blueprint $t){$t->id();$t->foreignId('profile_id')->constrained()->cascadeOnDelete();$t->string('title');$t->text('url');$t->string('type')->default('link');$t->string('icon')->nullable();$t->unsignedInteger('position')->default(0);$t->boolean('is_active')->default(true);$t->unsignedBigInteger('click_count')->default(0);$t->json('metadata')->nullable();$t->timestamps();});
        Schema::create('onboarding_messages', function(Blueprint $t){$t->id();$t->foreignId('user_id')->constrained()->cascadeOnDelete();$t->string('role');$t->text('content');$t->unsignedTinyInteger('step')->default(0);$t->json('metadata')->nullable();$t->timestamps();});
        Schema::create('subscribers', function(Blueprint $t){$t->id();$t->foreignId('user_id')->constrained()->cascadeOnDelete();$t->string('email');$t->string('name')->nullable();$t->string('source')->nullable();$t->string('status')->default('subscribed');$t->timestamp('subscribed_at')->nullable();$t->timestamps();$t->unique(['user_id','email']);});
    }
    public function down(): void { foreach(['subscribers','onboarding_messages','links','profiles'] as $table) Schema::dropIfExists($table); }
};
