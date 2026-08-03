<?php

namespace Database\Seeders;

use App\Models\ContactlessCard;
use App\Models\Link;
use App\Models\Product;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $admin=User::updateOrCreate(['email'=>'admin@halo.test'],['name'=>'Halo Admin','password'=>Hash::make('password'),'role'=>'super_admin','plan'=>'studio']);
        $maya=User::updateOrCreate(['email'=>'maya@halo.test'],['name'=>'Maya Okafor','password'=>Hash::make('password'),'plan'=>'glow']);
        $profile=Profile::updateOrCreate(['user_id'=>$maya->id],['display_name'=>'Maya Okafor','slug'=>'maya','bio'=>'Product designer, creative technologist & curious human.','theme'=>'soft-editorial','is_published'=>true,'published_at'=>now()]);
        if(!$profile->links()->exists()){
            Link::create(['profile_id'=>$profile->id,'title'=>'View my selected work','url'=>'https://example.com/work','position'=>0]);
            Link::create(['profile_id'=>$profile->id,'title'=>'Book a creative session','url'=>'https://example.com/book','position'=>1]);
        }
        Product::updateOrCreate(['user_id'=>$maya->id,'slug'=>'thinking-in-systems'],['name'=>'Thinking in systems','description'=>'A practical field guide for thoughtful designers.','type'=>'digital','price'=>38500,'currency'=>'NGN','is_active'=>true]);
        ContactlessCard::firstOrCreate(['user_id'=>$maya->id],['profile_id'=>$profile->id,'printed_name'=>'Maya Okafor','finish'=>'mint','status'=>'active','fulfillment_status'=>'delivered','activated_at'=>now()]);
    }
}
