<?php
namespace App\Models;use Illuminate\Database\Eloquent\Model;
class ProductCollection extends Model{protected $fillable=['user_id','name','slug','description','image_path','is_active','sort_order'];protected function casts():array{return ['is_active'=>'boolean','sort_order'=>'integer'];}public function user(){return $this->belongsTo(User::class);}public function products(){return $this->belongsToMany(Product::class,'collection_product')->withPivot('sort_order')->orderByPivot('sort_order');}}
