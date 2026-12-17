<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $columns = ['plan_selected_at','profile_setup_at','onboarding_completed_at','onboarding_business_mode','onboarding_product_id','onboarding_booking_service_id'];
        $missing = array_values(array_filter($columns, fn ($column) => !Schema::hasColumn('users', $column)));
        if ($missing) Schema::table('users', function (Blueprint $table) use ($missing) {
            foreach ($missing as $column) {
                if (str_ends_with($column, '_at')) $table->timestamp($column)->nullable();
                elseif ($column === 'onboarding_business_mode') $table->string($column, 16)->nullable();
                else $table->unsignedBigInteger($column)->nullable();
            }
        });
        // Existing accounts keep their current entry point; only new signups start the guide.
        DB::table('users')->update([
            'plan_selected_at' => now(), 'profile_setup_at' => now(),
            'onboarding_completed_at' => now(), 'onboarding_business_mode' => 'skip',
        ]);
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn([
            'plan_selected_at', 'profile_setup_at', 'onboarding_completed_at',
            'onboarding_business_mode', 'onboarding_product_id', 'onboarding_booking_service_id',
        ]));
    }
};
