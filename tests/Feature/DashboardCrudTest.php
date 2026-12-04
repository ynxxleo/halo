<?php

namespace Tests\Feature;

use App\Models\ContactlessCard;
use App\Models\Link;
use App\Models\Product;
use App\Models\ProductCollection;
use App\Models\Profile;
use App\Models\Subscriber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DashboardCrudTest extends TestCase
{
    use RefreshDatabase;

    private function creator(): User
    {
        $user = User::factory()->create();
        Profile::create(['user_id' => $user->id, 'display_name' => $user->name, 'slug' => 'creator-'.$user->id]);
        return $user;
    }

    public function test_all_dashboard_sections_render_with_live_data(): void
    {
        $user = $this->creator();
        foreach (['dashboard', 'links', 'analytics', 'appearance', 'audience', 'commerce', 'card.manage', 'settings'] as $route) {
            $response=$this->actingAs($user)->get(route($route))->assertOk();
            if($route==='commerce')$response->assertSee('+ Add product');
        }
    }

    public function test_dashboard_always_shows_the_users_real_halo_link():void
    {
        $user=$this->creator();
        $haloUrl=route('profile.show',$user->profile->slug);
        $this->actingAs($user)->get(route('dashboard'))->assertOk()
            ->assertSee('Your MyGee link')
            ->assertSee($haloUrl)
            ->assertSee('Not published')
            ->assertSee('Review and publish');

        $user->profile->update(['is_published'=>true,'published_at'=>now()]);
        $this->actingAs($user)->get(route('dashboard'))->assertOk()
            ->assertSee($haloUrl)
            ->assertSee('View MyGee');
    }

    public function test_creator_can_manage_owned_links_products_subscribers_and_card(): void
    {
        $user = $this->creator();

        $this->actingAs($user)->post(route('links.store'), ['title' => 'Portfolio', 'url' => 'https://example.com'])->assertSessionHasNoErrors();
        $link = Link::firstOrFail();
        $this->actingAs($user)->patch(route('links.update', $link), ['title' => 'Work', 'url' => 'https://example.com/work', 'is_active' => 1, 'position' => 2])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('links', ['id' => $link->id, 'title' => 'Work', 'position' => 2]);

        $product = Product::create(['user_id' => $user->id, 'name' => 'Guide', 'slug' => 'guide', 'type' => 'digital', 'price' => 5000]);
        $this->actingAs($user)->patch(route('products.update', $product), ['name' => 'Better Guide', 'type' => 'digital', 'price' => 7500, 'stock' => null, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('products', ['id' => $product->id, 'name' => 'Better Guide', 'price' => 7500]);

        $subscriber = Subscriber::create(['user_id' => $user->id, 'email' => 'reader@example.com', 'status' => 'subscribed']);
        $this->actingAs($user)->patch(route('subscribers.update', $subscriber), ['status' => 'customer'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('subscribers', ['id' => $subscriber->id, 'status' => 'customer']);

        $card = ContactlessCard::create(['user_id' => $user->id, 'profile_id' => $user->profile->id, 'printed_name' => $user->name, 'status' => 'active']);
        $this->actingAs($user)->patch(route('cards.update', $card), ['destination_type' => 'url', 'destination_url' => 'https://example.com/card', 'status' => 'paused'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('contactless_cards', ['id' => $card->id, 'status' => 'paused']);
    }

    public function test_creator_cannot_modify_another_creators_records(): void
    {
        $owner = $this->creator();
        $attacker = $this->creator();
        $product = Product::create(['user_id' => $owner->id, 'name' => 'Private', 'slug' => 'private', 'type' => 'digital', 'price' => 100]);

        $this->actingAs($attacker)->patch(route('products.update', $product), ['name' => 'Changed', 'type' => 'digital', 'price' => 100, 'is_active' => 1])->assertForbidden();
    }

    public function test_phone_and_social_accounts_are_saved_and_phone_link_is_synchronized(): void
    {
        $user = $this->creator();
        $this->actingAs($user)->patch(route('links.contact.update'), [
            'phone' => '+234 801 234 5678',
            'socials' => [
                'instagram' => 'https://instagram.com/halo',
                'linkedin' => 'https://linkedin.com/in/halo',
            ],
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('profiles', ['user_id' => $user->id, 'phone' => '+2348012345678']);
        $this->assertDatabaseHas('links', ['profile_id' => $user->profile->id, 'type' => 'phone', 'url' => 'tel:+2348012345678']);
        $this->assertSame('https://instagram.com/halo', $user->profile->fresh()->socials['instagram']);

        $this->actingAs($user)->patch(route('links.contact.update'), ['phone' => '', 'socials' => []])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('links', ['profile_id' => $user->profile->id, 'type' => 'phone']);
    }

    public function test_bio_tap_query_tracks_link_click_and_valid_card_tap_separately():void
    {
        $user=$this->creator();
        $user->profile->update(['is_published'=>true,'published_at'=>now()]);
        $card=ContactlessCard::create([
            'user_id'=>$user->id,'profile_id'=>$user->profile->id,
            'printed_name'=>$user->name,'status'=>'active',
        ]);

        $this->get(route('profile.show',$user->profile->slug))->assertOk();
        $this->assertSame(1,$user->profile->fresh()->bio_click_count);
        $this->assertSame(0,$card->fresh()->tap_count);

        $this->get(route('profile.show',$user->profile->slug).'?tap='.$card->card_uid)->assertOk();
        $this->assertSame(2,$user->profile->fresh()->bio_click_count);
        $this->assertSame(1,$card->fresh()->tap_count);
        $this->assertNotNull($card->fresh()->last_tapped_at);

        $this->get(route('profile.show',$user->profile->slug).'?tap=not-a-real-card')->assertOk();
        $this->assertSame(3,$user->profile->fresh()->bio_click_count);
        $this->assertSame(1,$card->fresh()->tap_count);
    }

    public function test_creator_can_upload_profile_and_featured_images():void
    {
        Storage::fake('public');
        $user=$this->creator();

        $this->actingAs($user)->patch(route('profile.update'),[
            'display_name'=>'Image Creator',
            'bio'=>'A profile with uploaded images.',
            'theme'=>'minimal-clean',
            'avatar'=>UploadedFile::fake()->image('avatar.jpg',600,600),
            'featured_image'=>UploadedFile::fake()->image('featured.jpg',1400,800),
        ])->assertSessionHasNoErrors()->assertRedirect();

        $profile=$user->profile->fresh();
        Storage::disk('public')->assertExists($profile->avatar_path);
        Storage::disk('public')->assertExists($profile->featured_image_path);
    }

    public function test_creator_can_select_professional_profile_and_storefront_templates():void
    {
        $user=$this->creator();
        $this->actingAs($user)->patch(route('profile.update'),[
            'display_name'=>$user->name,'bio'=>'Template test','theme'=>'ocean-glass',
        ])->assertSessionHasNoErrors();
        $this->actingAs($user)->patch(route('storefront.banner.update'),[
            'store_theme'=>'future-market','store_banner_title'=>'New releases',
            'store_banner_subtitle'=>'Designed for tomorrow.','store_banner_cta'=>'Shop now',
            'store_banner_url'=>route('shop',$user->profile).'#collection',
        ])->assertSessionHasNoErrors();

        $profile=$user->profile->fresh();
        $this->assertSame('ocean-glass',$profile->theme);
        $this->assertSame('future-market',$profile->store_theme);
        $profile->update(['is_published'=>true,'published_at'=>now()]);
        $this->get(route('profile.show',$profile->slug))->assertOk()->assertSee('theme-ocean-glass',false);
        $this->get(route('shop',$profile))->assertOk()
            ->assertSee('store-theme-future-market',false)
            ->assertSee('/assets/templates/storefront/future-market.jpg',false);
        $this->get(route('templates'))->assertOk()->assertSee('Editorial Aura')->assertSee('Warm Goods');
    }

    public function test_creator_can_manage_collections_and_customers_can_filter_store():void
    {
        $user=$this->creator();$user->profile->update(['is_published'=>true,'published_at'=>now()]);
        $first=Product::create(['user_id'=>$user->id,'name'=>'First Guide','slug'=>'first-guide','type'=>'digital','price'=>5000,'is_active'=>true,'status'=>'active']);
        $second=Product::create(['user_id'=>$user->id,'name'=>'Second Guide','slug'=>'second-guide','type'=>'digital','price'=>7000,'is_active'=>true,'status'=>'active']);
        $this->actingAs($user)->post(route('collections.store'),['name'=>'Starter Guides','description'=>'Begin here','is_active'=>1,'sort_order'=>1,'products'=>[$first->id]])->assertSessionHasNoErrors();
        $collection=ProductCollection::firstOrFail();$this->assertTrue($collection->products->contains($first));
        $this->get(route('shop',[$user->profile,'collection'=>$collection->slug]))->assertOk()->assertSee('Starter Guides')->assertSee('First Guide')->assertDontSee('Second Guide');
        $this->actingAs($user)->patch(route('collections.update',$collection),['name'=>'Starter Guides','description'=>'Updated','is_active'=>1,'sort_order'=>2,'products'=>[$first->id,$second->id]])->assertSessionHasNoErrors();
        $this->assertCount(2,$collection->fresh()->products);
    }
}
