<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up():void {
        Schema::create('plans',function(Blueprint $table){
            $table->id();$table->string('name');$table->string('slug')->unique();$table->text('description')->nullable();
            $table->unsignedBigInteger('price')->default(0);$table->string('billing_interval',20)->default('month');
            $table->json('features')->nullable();$table->json('limits')->nullable();$table->boolean('is_active')->default(true);
            $table->boolean('is_featured')->default(false);$table->unsignedInteger('sort_order')->default(0);$table->timestamps();
        });
        Schema::table('users',fn(Blueprint $table)=>$table->foreignId('plan_id')->nullable()->after('plan')->constrained('plans')->nullOnDelete());
        Schema::create('plan_subscriptions',function(Blueprint $table){
            $table->id();$table->foreignId('user_id')->constrained()->cascadeOnDelete();$table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->string('status',30)->default('active')->index();$table->unsignedBigInteger('amount')->default(0);$table->char('currency',3)->default('NGN');
            $table->string('payment_reference')->nullable();$table->timestamp('starts_at');$table->timestamp('ends_at')->nullable();$table->timestamp('cancelled_at')->nullable();$table->json('metadata')->nullable();$table->timestamps();
        });
        $now=now();
        $catalog=['link_pages','analytics','halo_ai','commerce','withdrawals','contactless','audience_export','premium_templates','weekly_reports','priority_support'];
        $rows=[
            ['Free','free','Build, publish and sell with the essential Halo toolkit.',0,false,['link_pages','analytics','halo_ai','commerce','withdrawals','contactless','premium_templates']],
            ['Glow','glow','Advanced growth tools for active creators and businesses.',14500,true,array_diff($catalog,['priority_support'])],
            ['Studio','studio','Complete platform access for teams and established brands.',38500,false,$catalog],
        ];
        foreach($rows as $index=>[$name,$slug,$description,$price,$featured,$features])DB::table('plans')->insert(['name'=>$name,'slug'=>$slug,'description'=>$description,'price'=>$price,'billing_interval'=>$price?'month':'forever','features'=>json_encode(array_fill_keys(array_values($features),true)),'limits'=>json_encode([]),'is_active'=>true,'is_featured'=>$featured,'sort_order'=>$index,'created_at'=>$now,'updated_at'=>$now]);
        foreach(DB::table('plans')->get(['id','slug']) as $plan)DB::table('users')->where('plan',$plan->slug)->update(['plan_id'=>$plan->id]);
    }
    public function down():void { Schema::dropIfExists('plan_subscriptions');Schema::table('users',fn(Blueprint $table)=>$table->dropConstrainedForeignId('plan_id'));Schema::dropIfExists('plans'); }
};
