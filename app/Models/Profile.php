<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Profile extends Model
{
    use SoftDeletes;
    protected $fillable = ['user_id','display_name','slug','bio','phone','avatar_path','featured_image_path','theme','store_theme','store_banner_title','store_banner_subtitle','store_banner_cta','store_banner_url','store_banner_image','colors','socials','is_published','published_at','view_count','bio_click_count'];
    protected function casts(): array { return ['colors'=>'array','socials'=>'array','is_published'=>'boolean','published_at'=>'datetime']; }
    public function user() { return $this->belongsTo(User::class); }
    public function links() { return $this->hasMany(Link::class)->orderBy('position'); }
    public function services() { return $this->hasMany(BookingService::class, 'user_id', 'user_id'); }
    public function products() { return $this->hasMany(Product::class, 'user_id', 'user_id'); }
}
