<?php
use Illuminate\Database\Migrations\Migration;use Illuminate\Database\Schema\Blueprint;use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{
  Schema::create('payout_accounts',function(Blueprint $t){$t->id();$t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();$t->string('bank_code',20);$t->string('bank_name');$t->text('account_number');$t->string('account_name');$t->string('recipient_code')->nullable();$t->timestamp('verified_at')->nullable();$t->json('metadata')->nullable();$t->timestamps();});
  Schema::create('withdrawals',function(Blueprint $t){$t->id();$t->foreignId('user_id')->constrained()->cascadeOnDelete();$t->foreignId('payout_account_id')->constrained()->restrictOnDelete();$t->string('reference')->unique();$t->string('transfer_code')->nullable();$t->unsignedBigInteger('amount');$t->char('currency',3)->default('NGN');$t->string('status',30)->default('pending')->index();$t->text('failure_reason')->nullable();$t->json('metadata')->nullable();$t->timestamp('paid_at')->nullable();$t->timestamps();});
 }
 public function down():void{Schema::dropIfExists('withdrawals');Schema::dropIfExists('payout_accounts');}
};
