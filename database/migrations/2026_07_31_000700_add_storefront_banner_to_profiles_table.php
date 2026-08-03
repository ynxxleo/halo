<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up():void {
        Schema::table('profiles',function(Blueprint $table){
            $table->string('store_banner_title')->nullable()->after('theme');
            $table->text('store_banner_subtitle')->nullable()->after('store_banner_title');
            $table->string('store_banner_cta',80)->nullable()->after('store_banner_subtitle');
            $table->string('store_banner_url',2048)->nullable()->after('store_banner_cta');
            $table->string('store_banner_image')->nullable()->after('store_banner_url');
        });
    }
    public function down():void {
        Schema::table('profiles',fn(Blueprint $table)=>$table->dropColumn(['store_banner_title','store_banner_subtitle','store_banner_cta','store_banner_url','store_banner_image']));
    }
};
