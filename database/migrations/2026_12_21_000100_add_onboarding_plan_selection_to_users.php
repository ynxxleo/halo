<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'onboarding_plan_id')) {
            Schema::table('users', fn (Blueprint $table) => $table->foreignId('onboarding_plan_id')->nullable()->constrained('plans')->nullOnDelete());
        }
        if (!Schema::hasColumn('users', 'onboarding_billing_interval')) {
            Schema::table('users', fn (Blueprint $table) => $table->string('onboarding_billing_interval', 8)->nullable());
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('onboarding_plan_id');
            $table->dropColumn('onboarding_billing_interval');
        });
    }
};
