<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('support_tickets', function(Blueprint $t){$t->id();$t->string('number')->unique();$t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();$t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();$t->string('subject');$t->text('description');$t->string('category')->nullable();$t->string('priority')->default('normal');$t->string('status')->default('open')->index();$t->timestamps();});
        Schema::create('audit_logs', function(Blueprint $t){$t->id();$t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();$t->string('action')->index();$t->nullableMorphs('auditable');$t->string('ip_address',45)->nullable();$t->text('user_agent')->nullable();$t->json('old_values')->nullable();$t->json('new_values')->nullable();$t->timestamps();});
    }
    public function down(): void {Schema::dropIfExists('audit_logs');Schema::dropIfExists('support_tickets');}
};
