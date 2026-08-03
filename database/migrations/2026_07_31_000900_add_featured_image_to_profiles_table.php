<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{Schema::table('profiles',fn(Blueprint $t)=>$t->string('featured_image_path')->nullable()->after('avatar_path'));}
 public function down():void{Schema::table('profiles',fn(Blueprint $t)=>$t->dropColumn('featured_image_path'));}
};
