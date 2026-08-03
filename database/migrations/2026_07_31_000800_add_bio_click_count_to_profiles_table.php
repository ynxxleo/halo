<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up():void {
        Schema::table('profiles',fn(Blueprint $table)=>$table->unsignedBigInteger('bio_click_count')->default(0)->after('view_count'));
    }
    public function down():void {
        Schema::table('profiles',fn(Blueprint $table)=>$table->dropColumn('bio_click_count'));
    }
};
