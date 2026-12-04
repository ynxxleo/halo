<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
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

    public function test_physical_order_has_receipt_and_real_seller_link_without_file_download():void
    {
        $seller=User::factory()->create();
        $profile=Profile::create(['user_id'=>$seller->id,'display_name'=>'Leo Kings','slug'=>'leo-kings','is_published'=>true]);
        $product=Product::create(['user_id'=>$seller->id,'name'=>'Halo Card','slug'=>'halo-card','type'=>'physical','price'=>18500,'stock'=>4,'status'=>'active','is_active'=>true]);
        $this->post(route('orders.store'),['product_id'=>$product->id,'quantity'=>1,'email'=>'buyer@example.com','name'=>'Buyer','address'=>'Lagos']);
        $order=\App\Models\Order::firstOrFail();

        $this->get(route('order.success',$order))->assertOk()
            ->assertSee('#'.$order->number)
            ->assertSee('Halo Card')
            ->assertSee('Download receipt')
            ->assertSee('Back to Leo Kings’'.'s MyGee',false)
            ->assertDontSee('Download Halo Card');
        $this->get(route('order.receipt',$order))->assertOk()->assertDownload('receipt-'.$order->number.'.html');
    }

    public function test_only_purchased_digital_files_can_be_downloaded():void
    {
        Storage::fake();
        Storage::put('products/files/guide.pdf','guide contents');
        $seller=User::factory()->create();
        Profile::create(['user_id'=>$seller->id,'display_name'=>'Kemi Shop','slug'=>'kemi-downloads','is_published'=>true]);
        $product=Product::create(['user_id'=>$seller->id,'name'=>'Brand Guide','slug'=>'brand-guide-file','type'=>'digital','price'=>12500,'file_path'=>'products/files/guide.pdf','status'=>'active','is_active'=>true]);
        $this->post(route('orders.store'),['product_id'=>$product->id,'quantity'=>1,'email'=>'buyer@example.com','name'=>'Buyer']);
        $order=\App\Models\Order::firstOrFail();
        $item=$order->items()->firstOrFail();

        $this->get(route('order.success',$order))->assertOk()->assertSee('Download Brand Guide');
        $this->get(route('order.download',[$order,$item]))->assertOk()->assertDownload('guide.pdf');
    }
}
