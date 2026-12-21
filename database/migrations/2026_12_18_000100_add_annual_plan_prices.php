<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('plans', 'annual_price')) {
            Schema::table('plans', fn (Blueprint $table) => $table->unsignedBigInteger('annual_price')->nullable()->after('price'));
        }
        // Keep existing monthly totals and yearly/one-time plans unchanged.
        DB::table('plans')->where('price', 0)->update(['annual_price' => 0]);
        DB::table('plans')->where('price', '>', 0)->where('billing_interval', 'month')->whereNull('annual_price')
            ->update(['annual_price' => DB::raw('price * 12')]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('plans', 'annual_price')) Schema::table('plans', fn (Blueprint $table) => $table->dropColumn('annual_price'));
    }
};
