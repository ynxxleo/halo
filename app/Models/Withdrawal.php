<?php
namespace App\Models;use Illuminate\Database\Eloquent\Model;
class Withdrawal extends Model{protected $fillable=['user_id','payout_account_id','reference','transfer_code','amount','currency','status','failure_reason','metadata','paid_at'];protected function casts():array{return ['metadata'=>'array','paid_at'=>'datetime'];}public function user(){return $this->belongsTo(User::class);}public function payoutAccount(){return $this->belongsTo(PayoutAccount::class);}}
