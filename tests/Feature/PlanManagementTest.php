<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanManagementTest extends TestCase
{
    use RefreshDatabase;

    private function user(array $attributes=[]):User
    {
        $user=User::factory()->create($attributes);
        Profile::create(['user_id'=>$user->id,'display_name'=>$user->name,'slug'=>'person-'.$user->id]);
        return $user;
    }

    public function test_pricing_page_uses_database_plans():void
    {
        $this->get(route('pricing'))->assertOk()->assertSee('Free')->assertSee('Glow')->assertSee('₦14,500');
    }

    public function test_admin_can_create_and_edit_plan_features_including_free():void
    {
        $admin=$this->user(['role'=>'admin']);
        $this->actingAs($admin)->post(route('admin.plans.store'),[
            'name'=>'Launch','slug'=>'launch','description'=>'A focused starter plan','price'=>5000,
            'billing_interval'=>'month','features'=>['link_pages','analytics'],'is_active'=>1,'is_featured'=>0,'sort_order'=>4,
        ])->assertSessionHasNoErrors();
        $launch=Plan::where('slug','launch')->firstOrFail();
        $this->assertTrue($launch->hasFeature('analytics'));
        $this->assertFalse($launch->hasFeature('commerce'));

        $free=Plan::where('slug','free')->firstOrFail();
        $this->patch(route('admin.plans.update',$free),[
            'name'=>'Free','slug'=>'free','description'=>$free->description,'price'=>0,'billing_interval'=>'forever',
            'features'=>['link_pages'],'is_active'=>1,'is_featured'=>0,'sort_order'=>0,
        ])->assertSessionHasNoErrors();
        $this->assertTrue($free->fresh()->hasFeature('link_pages'));
        $this->assertFalse($free->fresh()->hasFeature('commerce'));
    }

    public function test_user_cannot_activate_paid_plan_without_verified_payment():void
    {
        $free=Plan::where('slug','free')->firstOrFail();
        $glow=Plan::where('slug','glow')->firstOrFail();
        $user=$this->user(['plan'=>'free','plan_id'=>$free->id]);
        config(['services.payments.driver'=>'manual']);
        $this->actingAs($user)->post(route('plans.upgrade',$glow))->assertSessionHasErrors('payment');
        $this->assertSame($free->id,$user->fresh()->plan_id);
        $this->assertDatabaseMissing('plan_subscriptions',['user_id'=>$user->id,'plan_id'=>$glow->id,'status'=>'active']);
    }

    public function test_plan_features_control_protected_dashboard_tools():void
    {
        $restricted=Plan::create(['name'=>'Restricted','slug'=>'restricted','price'=>0,'billing_interval'=>'forever','features'=>['link_pages'=>true],'is_active'=>true]);
        $user=$this->user(['plan'=>'restricted','plan_id'=>$restricted->id]);
        $this->actingAs($user)->get(route('commerce'))->assertForbidden();
        $restricted->update(['features'=>['link_pages'=>true,'commerce'=>true]]);
        $user->unsetRelation('planRecord');
        $this->get(route('commerce'))->assertOk();
    }
}
