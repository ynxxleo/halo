<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class ContactlessCard extends Model
{
    protected $fillable = ['user_id','profile_id','order_number','card_uid','printed_name','finish','status','fulfillment_status','destination_type','destination_url','shipping_address','tap_count','activated_at','last_tapped_at'];
    protected function casts(): array { return ['shipping_address'=>'array','activated_at'=>'datetime','last_tapped_at'=>'datetime']; }
    protected static function booted(): void {
        static::creating(function (ContactlessCard $card) {
            $card->order_number ??= 'CT-'.random_int(10000, 99999);
            $card->card_uid ??= (string) Str::uuid();
        });
    }
    public function user() { return $this->belongsTo(User::class); }
    public function profile() { return $this->belongsTo(Profile::class); }
}
