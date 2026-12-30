<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_settings', function (Blueprint $table) {
            $table->string('language_preference', 8)->default('en');
        });

        // Preserve the language businesses explicitly chose through the legacy tone option.
        // The separate language setting controls language after this migration.
        DB::table('sales_settings')->where('tone', 'pidgin')->update(['language_preference' => 'pcm']);
    }

    public function down(): void
    {
        Schema::table('sales_settings', function (Blueprint $table) {
            $table->dropColumn('language_preference');
        });
    }
};
