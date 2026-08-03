<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up():void { Schema::table('profiles',fn(Blueprint $table)=>$table->string('store_theme',40)->default('atelier-shop')->after('theme')); }
    public function down():void { Schema::table('profiles',fn(Blueprint $table)=>$table->dropColumn('store_theme')); }
};
