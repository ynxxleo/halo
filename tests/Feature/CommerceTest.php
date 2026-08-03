<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommerceTest extends TestCase
{
    use RefreshDatabase;
    public function test_creator_can_create_product(): void {
        $user=User::factory()->create();
        $this->actingAs($user)->post('/products',['name'=>'Guide','type'=>'digital','price'=>25000])->assertRedirect();
        $this->assertDatabaseHas('products',['user_id'=>$user->id,'price'=>25000,'currency'=>'NGN']);
    }

    public function test_public_store_product_checkout_and_order_flow_uses_real_product(): void
    {
        $seller=User::factory()->create();
        $profile=Profile::create(['user_id'=>$seller->id,'display_name'=>'Kemi Shop','slug'=>'kemi-shop','is_published'=>true]);
        $product=Product::create(['user_id'=>$seller->id,'name'=>'Brand Guide','slug'=>'brand-guide','description'=>'A useful guide.','type'=>'digital','price'=>12500,'stock'=>5,'status'=>'active','is_active'=>true]);

        $this->get(route('shop',$profile))->assertOk()->assertSee('Brand Guide')->assertSee('₦12,500');
        $this->get(route('shop.product',[$profile,$product]))->assertOk()->assertSee('A useful guide.');
        $this->get(route('shop.checkout',[$profile,$product]).'?quantity=2')->assertOk()->assertSee('₦25,000');

        $response=$this->post(route('orders.store'),[
            'product_id'=>$product->id,'quantity'=>2,'email'=>'buyer@example.com','name'=>'Buyer Name','address'=>'',
        ]);
        $order=\App\Models\Order::firstOrFail();
        $response->assertRedirect(route('order.success',$order));
        $this->assertDatabaseHas('orders',['seller_id'=>$seller->id,'total'=>25000,'email'=>'buyer@example.com']);
        $this->assertDatabaseHas('order_items',['product_id'=>$product->id,'quantity'=>2,'total'=>25000]);
        $this->assertSame(3,$product->fresh()->stock);
    }

    public function test_product_cannot_be_opened_under_another_creator_profile(): void
    {
        $seller=User::factory()->create();
        $other=User::factory()->create();
        $profile=Profile::create(['user_id'=>$other->id,'display_name'=>'Other','slug'=>'other','is_published'=>true]);
        $product=Product::create(['user_id'=>$seller->id,'name'=>'Private','slug'=>'private','type'=>'digital','price'=>100,'status'=>'active','is_active'=>true]);
        $this->get('/h/'.$profile->slug.'/shop/'.$product->slug)->assertNotFound();
    }
}
