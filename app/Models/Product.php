<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use SoftDeletes;
    protected $fillable = ['user_id','name','slug','description','type','price','currency','stock','image_path','file_path','is_active','status','metadata'];
    protected function casts(): array { return ['price'=>'integer','stock'=>'integer','is_active'=>'boolean','metadata'=>'array']; }
    public function user() { return $this->belongsTo(User::class); }
    public function orderItems() { return $this->hasMany(OrderItem::class); }
    public function collections() { return $this->belongsToMany(ProductCollection::class,'collection_product')->withPivot('sort_order'); }
}
