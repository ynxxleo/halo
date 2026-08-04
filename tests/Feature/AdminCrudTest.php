<?php

namespace Tests\Feature;

use App\Models\ContactlessCard;
use App\Models\Order;
use App\Models\Product;
use App\Models\Profile;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminCrudTest extends TestCase
{
    use RefreshDatabase;

    private function admin():User
    {
        $admin=User::factory()->create(['role'=>'admin','is_active'=>true]);
        Profile::create(['user_id'=>$admin->id,'display_name'=>$admin->name,'slug'=>'admin-'.$admin->id]);
        return $admin;
    }

    public function test_all_admin_pages_render_live_data():void
    {
        $admin=$this->admin();
        foreach(['admin.dashboard','admin.users','admin.plans','admin.orders','admin.products','admin.cards','admin.support','admin.audit','admin.settings'] as $route)
            $this->actingAs($admin)->get(route($route))->assertOk();
    }

    public function test_admin_can_manage_core_records_and_exports():void
    {
        $admin=$this->admin();
        $creator=User::factory()->create(['role'=>'user']);
        Profile::create(['user_id'=>$creator->id,'display_name'=>$creator->name,'slug'=>'creator-'.$creator->id]);
        $product=Product::create(['user_id'=>$creator->id,'name'=>'Test item','slug'=>'test-item','price'=>12000,'type'=>'digital']);
        $order=Order::create(['seller_id'=>$creator->id,'email'=>'buyer@example.com','subtotal'=>12000,'total'=>12000]);
        $card=ContactlessCard::create(['user_id'=>$creator->id,'profile_id'=>$creator->profile->id,'order_number'=>'CT-TEST','card_uid'=>(string)Str::uuid(),'printed_name'=>'Creator']);

        $this->actingAs($admin)->patch(route('admin.users.update',$creator),['role'=>'user','plan'=>'studio','is_active'=>1])->assertSessionHasNoErrors();
        $this->patch(route('admin.products.update',$product),['status'=>'hidden','is_active'=>0])->assertSessionHasNoErrors();
        $this->patch(route('admin.orders.update',$order),['status'=>'completed','payment_status'=>'paid','fulfillment_status'=>'delivered'])->assertSessionHasNoErrors();
        $this->patch(route('admin.cards.update',$card),['status'=>'active','fulfillment_status'=>'delivered'])->assertSessionHasNoErrors();
        $this->post(route('admin.support.store'),['subject'=>'Help','description'=>'Customer needs help','priority'=>'high','user_id'=>$creator->id])->assertSessionHasNoErrors();
        $ticket=SupportTicket::firstOrFail();
        $this->patch(route('admin.support.update',$ticket),['status'=>'resolved','priority'=>'normal','assigned_to'=>$admin->id])->assertSessionHasNoErrors();

        $this->assertSame('studio',$creator->fresh()->plan);
        $this->assertSame('hidden',$product->fresh()->status);
        $this->assertSame('paid',$order->fresh()->payment_status);
        $this->assertSame('active',$card->fresh()->status);
        $this->assertSame('resolved',$ticket->fresh()->status);
        $this->get(route('admin.export','orders'))->assertOk()->assertHeader('content-type','text/csv; charset=UTF-8');
        $this->assertDatabaseCount('audit_logs',6);
    }

    public function test_existing_account_can_be_promoted_safely_and_settings_show_real_payment_driver():void
    {
        $user=User::factory()->create(['role'=>'user','is_active'=>false]);
        $this->artisan('halo:admin',['email'=>$user->email])->assertSuccessful();
        $this->assertSame('super_admin',$user->fresh()->role);$this->assertTrue($user->fresh()->is_active);
        config(['services.payments.driver'=>'paystack','services.paystack.secret_key'=>'sk_test_configured']);
        $this->actingAs($user->fresh())->get(route('admin.settings'))->assertOk()->assertSee('Paystack checkout')->assertSee('Configured');
    }
}
