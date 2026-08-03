<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Order extends Model
{
    protected $fillable = ['number','customer_id','seller_id','email','status','payment_status','fulfillment_status','currency','subtotal','tax','shipping','total','shipping_address','payment_reference','metadata'];
    protected function casts(): array { return ['shipping_address'=>'array','metadata'=>'array']; }
    protected static function booted(): void { static::creating(fn (Order $order) => $order->number ??= 'HL-'.strtoupper(Str::random(8))); }
    public function customer() { return $this->belongsTo(User::class, 'customer_id'); }
    public function seller() { return $this->belongsTo(User::class, 'seller_id'); }
    public function items() { return $this->hasMany(OrderItem::class); }
}
