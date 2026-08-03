<?php
namespace App\Models;use Illuminate\Database\Eloquent\Model;
class PayoutAccount extends Model{protected $fillable=['user_id','bank_code','bank_name','account_number','account_name','recipient_code','verified_at','metadata'];protected function casts():array{return ['account_number'=>'encrypted','verified_at'=>'datetime','metadata'=>'array'];}public function user(){return $this->belongsTo(User::class);}public function withdrawals(){return $this->hasMany(Withdrawal::class);}}
