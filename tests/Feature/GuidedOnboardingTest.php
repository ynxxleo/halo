<?php
namespace Tests\Feature;

use App\Models\{BookingService,Link,Plan,Product,Profile,User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Http,Mail,Storage};
use Tests\TestCase;

class GuidedOnboardingTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void { parent::setUp(); Mail::fake(); Http::preventStrayRequests(); Storage::fake('public'); Storage::fake('local'); }
    private function member(string $plan='free', array $state=[]): User
    {
        $record=Plan::where('slug',$plan)->firstOrFail();
        $user=User::factory()->create(array_merge(['plan_id'=>$record->id,'plan'=>$plan,'plan_selected_at'=>null,'profile_setup_at'=>null,'onboarding_completed_at'=>null,'onboarding_business_mode'=>null],$state));
        Profile::create(['user_id'=>$user->id,'display_name'=>$user->name,'slug'=>'guided-'.$user->id]);
        if($record->price>0&&($state['plan_selected_at']??null)){
            // These fixtures represent legacy onboarding accounts that paid before building a draft.
            $user->planSubscriptions()->create(['plan_id'=>$record->id,'status'=>'active','amount'=>$record->price,'currency'=>'NGN',
                'payment_reference'=>'legacy-guided-'.$user->id,'starts_at'=>now()->subDay(),'ends_at'=>now()->addMonthNoOverflow(),
                'metadata'=>['payment_driver'=>'paystack','paystack_id'=>70000+$user->id,'billing_interval'=>'month','recurring'=>false]]);
        }
        return $user;
    }
    private function profileData(User $user,array $extra=[]):array {return array_replace(['display_name'=>'Ada Studio','bio'=>'Thoughtful designs and new possibilities.','slug'=>$user->profile->slug,'theme'=>'editorial-aura','phone'=>'+2348012345678','links'=>[['title'=>'Portfolio','url'=>'https://example.com/work']]],$extra);}
    public function test_new_account_cannot_skip_plan_and_profile_stages():void
    {
        $user=$this->member();
        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('onboarding.plans'));
        $this->get(route('onboarding'))->assertRedirect(route('onboarding.plans'));
        $this->post(route('onboarding.setup'),$this->profileData($user))->assertRedirect(route('onboarding.plans'));
        $this->post(route('profile.publish'))->assertRedirect(route('onboarding.plans'));
        $this->post(route('plans.upgrade',$user->planRecord),['onboarding'=>1])->assertRedirect(route('onboarding'));
        $user->refresh();
        $this->get(route('onboarding.business'))->assertRedirect(route('onboarding'));
        $this->get(route('dashboard'))->assertRedirect(route('onboarding'));
        $this->assertFalse($user->profile->fresh()->is_published);
    }
    public function test_free_member_can_save_the_page_skip_business_and_publish():void
    {
        $user=$this->member('free',['plan_selected_at'=>now()]);
        $this->actingAs($user)->post(route('onboarding.setup'),$this->profileData($user,['avatar'=>UploadedFile::fake()->image('ada.png')]))->assertRedirect(route('onboarding.business'))->assertSessionHasNoErrors();
        $this->assertNotNull($user->fresh()->profile_setup_at);
        Storage::disk('public')->assertExists($user->profile->fresh()->avatar_path);
        $this->post(route('onboarding.business.save'),['mode'=>'store'])->assertForbidden();
        $this->post(route('onboarding.business.save'),['mode'=>'bookings'])->assertForbidden();
        $this->post(route('onboarding.business.save'),['mode'=>'skip'])->assertRedirect(route('review'));
        $this->get(route('review'))->assertOk()->assertSee('Ada Studio')->assertSee('Publish my MyGee');
        $this->post(route('profile.publish'))->assertRedirect(route('published'));
        $this->assertNotNull($user->fresh()->onboarding_completed_at);
        $this->get(route('dashboard'))->assertOk();
        $this->get(route('profile.show',$user->profile->slug))->assertOk()->assertSee('Portfolio');
        $this->assertDatabaseCount('products',0);$this->assertDatabaseCount('booking_services',0);Http::assertNothingSent();
    }
    public function test_completed_profile_resumes_at_business_and_does_not_publish_early():void
    {
        $user=$this->member('glow',['plan_selected_at'=>now()]);
        $this->actingAs($user)->post(route('onboarding.setup'),$this->profileData($user))->assertRedirect(route('onboarding.business'));
        $this->get(route('dashboard'))->assertRedirect(route('onboarding.business'));
        $this->post(route('profile.publish'))->assertRedirect(route('onboarding.business'));
        $this->post(route('onboarding.business.save'),['mode'=>'store'])->assertRedirect(route('onboarding.store'));
        $this->get(route('dashboard'))->assertRedirect(route('onboarding.store'));
        $this->assertFalse($user->profile->fresh()->is_published);
    }
    public function test_first_store_and_product_save_idempotently_with_private_download():void
    {
        $user=$this->member('glow',['plan_selected_at'=>now(),'profile_setup_at'=>now()]);
        $data=['shop_title'=>'Made by Ada','shop_subtitle'=>'A considered collection.','store_theme'=>'warm-goods','name'=>'Brand guide','description'=>'An original guide.','type'=>'digital','price'=>15000,'stock'=>10,'image'=>UploadedFile::fake()->image('cover.jpg'),'file'=>UploadedFile::fake()->create('guide.pdf',15)];
        $this->actingAs($user)->post(route('onboarding.store.save'),$data)->assertRedirect(route('review'))->assertSessionHasNoErrors();
        $product=$user->products()->firstOrFail();
        Storage::disk('public')->assertExists($product->image_path);Storage::disk('local')->assertExists($product->file_path);
        $this->assertSame('Made by Ada',$user->profile->fresh()->store_banner_title);
        $this->post(route('onboarding.store.save'),array_merge($data,['price'=>18000]))->assertRedirect(route('review'))->assertSessionHasNoErrors();
        $this->assertSame(1,$user->products()->count());$this->assertSame(18000,$product->fresh()->price);
        $this->get(route('review'))->assertOk()->assertSee('Brand guide');
        $this->post(route('profile.publish'))->assertRedirect(route('published'));
        $this->get(route('shop',$user->profile))->assertOk()->assertSee('Brand guide');
    }
    public function test_bookings_path_creates_a_service_without_a_product_and_exposes_it_after_publish():void
    {
        $user=$this->member('glow',['plan_selected_at'=>now(),'profile_setup_at'=>now()]);
        $data=['name'=>'Design session','description'=>'Let’s build your next idea.','duration_minutes'=>30,'timezone'=>'Africa/Lagos','weekdays'=>[1,2,3,4,5],'start_time'=>'09:00','end_time'=>'17:00','lead_time_minutes'=>60,'price'=>null];
        $this->actingAs($user)->post(route('onboarding.booking.save'),$data)->assertRedirect(route('review'))->assertSessionHasNoErrors();
        $service=$user->bookingServices()->firstOrFail();
        $this->post(route('onboarding.booking.save'),array_merge($data,['name'=>'Updated design session']))->assertRedirect(route('review'));
        $this->assertSame(1,$user->bookingServices()->count());$this->assertDatabaseCount('products',0);
        $this->get(route('booking.public.show',[$user->profile,$service->slug]))->assertNotFound();
        $this->post(route('profile.publish'))->assertRedirect(route('published'));
        $this->get(route('profile.show',$user->profile->slug))->assertOk()->assertSee('Updated design session')->assertSee(route('booking.public.show',[$user->profile,$service->slug]));
        $this->get(route('booking.public.show',[$user->profile,$service->slug]))->assertOk()->assertSee('Price on request');
    }
    public function test_profile_edits_preserve_unsent_links_and_reject_cross_account_ids():void
    {
        $user=$this->member('glow',['plan_selected_at'=>now()]);$other=$this->member('glow');
        $kept=$user->profile->links()->create(['title'=>'Keep me','url'=>'https://example.com/keep','position'=>0]);
        $edited=$user->profile->links()->create(['title'=>'Edit me','url'=>'https://example.com/old','position'=>1]);
        $foreign=$other->profile->links()->create(['title'=>'Other owner','url'=>'https://example.com/private','position'=>0]);
        $this->actingAs($user)->post(route('onboarding.setup'),$this->profileData($user,['links'=>[['id'=>$edited->id,'title'=>'Updated','url'=>'https://example.com/new']]]))->assertSessionHasNoErrors();
        $this->assertNotNull($kept->fresh());$this->assertSame('Updated',$edited->fresh()->title);
        $this->post(route('onboarding.setup'),$this->profileData($user,['links'=>[['id'=>$foreign->id,'title'=>'Stolen','url'=>'https://example.com/stolen']]]))->assertSessionHasErrors('links.0.id');
        $this->assertSame('Other owner',$foreign->fresh()->title);
    }
    public function test_bad_form_inputs_do_not_advance_setup_or_create_business_data():void
    {
        $user=$this->member('glow',['plan_selected_at'=>now()]);
        $this->actingAs($user)->post(route('onboarding.setup'),$this->profileData($user,['links'=>[['title'=>'Bad','url'=>'javascript:alert(1)']]]))->assertSessionHasErrors('links.0.url');
        $this->assertNull($user->fresh()->profile_setup_at);$this->assertDatabaseCount('links',0);
        $user->forceFill(['profile_setup_at'=>now()])->save();
        $this->post(route('onboarding.store.save'),['name'=>'Missing fields'])->assertSessionHasErrors(['price','shop_title','type']);
        $this->assertDatabaseCount('products',0);$this->assertNull($user->fresh()->onboarding_product_id);
    }
    public function test_free_expired_and_unassigned_accounts_cannot_use_paid_tools_or_sell():void
    {
        $user=$this->member('free',['onboarding_completed_at'=>now()]);$user->profile->update(['is_published'=>true]);
        $product=$user->products()->create(['name'=>'Old product','slug'=>'old-product','price'=>1000,'type'=>'digital','is_active'=>true,'status'=>'active']);
        $this->actingAs($user)->get(route('commerce'))->assertForbidden();
        $this->get(route('shop',$user->profile))->assertNotFound();
        $this->get(route('profile.show',$user->profile->slug))->assertOk()->assertDontSee('Old product');
        $this->post(route('orders.store'),['product_id'=>$product->id,'quantity'=>1,'name'=>'Guest','email'=>'guest@example.test'])->assertNotFound();
        $user->forceFill(['plan_id'=>null])->save();$user->unsetRelation('planRecord');
        $this->assertTrue($user->hasPlanFeature('link_pages'));$this->assertFalse($user->hasPlanFeature('commerce'));
        $paid=Plan::where('slug','glow')->firstOrFail();$user->forceFill(['plan_id'=>$paid->id])->save();$user->unsetRelation('planRecord');
        $user->planSubscriptions()->create(['plan_id'=>$paid->id,'amount'=>$paid->price,'status'=>'active','starts_at'=>now()->subMonths(2),'ends_at'=>now()->subDay()]);
        $this->assertFalse($user->hasPlanFeature('commerce'));
    }
    public function test_priority_support_is_assigned_from_the_plan_not_guest_input():void
    {
        $user=$this->member('studio',['onboarding_completed_at'=>now()]);
        $this->actingAs($user)->post(route('contact.store'),['name'=>'Ada','email'=>$user->email,'category'=>'technical','subject'=>'A little help','description'=>'Please help me update my published business page.','priority'=>'urgent'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('support_tickets',['user_id'=>$user->id,'priority'=>'high']);
    }
}
