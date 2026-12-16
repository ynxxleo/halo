<?php

namespace Tests\Feature;

use App\Mail\HaloMail;
use App\Models\ContactlessCard;
use App\Models\Order;
use App\Models\Product;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PublicProfileWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private function creator(array $profileAttributes = [], array $userAttributes = []): User
    {
        $user = User::factory()->create($userAttributes);
        Profile::create($profileAttributes + [
            'user_id' => $user->id,
            'display_name' => 'Public Creator '.$user->id,
            'slug' => 'public-workspace-'.$user->id,
            'is_published' => true,
            'view_count' => 10,
            'bio_click_count' => 4,
        ]);

        return $user;
    }

    private function product(User $user, string $name, array $attributes = []): Product
    {
        return $user->products()->create($attributes + [
            'name' => $name,
            'slug' => str($name)->slug()->toString(),
            'type' => 'digital',
            'price' => 5000,
            'is_active' => true,
            'status' => 'active',
        ]);
    }

    public function test_public_visit_updates_only_the_requested_creators_counters(): void
    {
        $creator = $this->creator();
        $otherCreator = $this->creator(['view_count' => 93, 'bio_click_count' => 21]);

        $this->get(route('profile.show', $creator->profile->slug))
            ->assertOk()
            ->assertViewHas('profile', fn (Profile $profile) => $profile->id === $creator->profile->id
                && $profile->view_count === 11
                && $profile->bio_click_count === 5);

        $this->assertDatabaseHas('profiles', ['id' => $creator->profile->id, 'view_count' => 11, 'bio_click_count' => 5]);
        $this->assertDatabaseHas('profiles', ['id' => $otherCreator->profile->id, 'view_count' => 93, 'bio_click_count' => 21]);
    }

    public function test_public_page_exposes_only_ordered_active_links_and_available_products(): void
    {
        $creator = $this->creator(['theme' => 'ocean-glass']);
        $otherCreator = $this->creator();
        $laterLink = $creator->profile->links()->create(['title' => 'Second public destination', 'url' => 'https://example.com/second', 'position' => 20]);
        $firstLink = $creator->profile->links()->create(['title' => 'First public destination', 'url' => 'https://example.com/first', 'position' => 1]);
        $hiddenLink = $creator->profile->links()->create(['title' => 'Inactive private destination', 'url' => 'https://example.com/hidden', 'position' => 0, 'is_active' => false]);
        $otherCreator->profile->links()->create(['title' => 'Different creators destination', 'url' => 'https://example.com/other']);
        $availableProduct = $this->product($creator, 'Available public guide');
        $this->product($creator, 'Inactive hidden guide', ['is_active' => false]);
        $this->product($creator, 'Draft hidden guide', ['status' => 'draft']);
        $this->product($creator, 'Archived hidden guide', ['status' => 'archived']);
        $this->product($otherCreator, 'Different creators guide');

        $this->get(route('profile.show', $creator->profile->slug))
            ->assertOk()
            ->assertViewHas('profile', fn (Profile $profile) => $profile->links->pluck('id')->all() === [$firstLink->id, $laterLink->id]
                && $profile->user->products->pluck('id')->all() === [$availableProduct->id])
            ->assertSeeInOrder(['First public destination', 'Second public destination'])
            ->assertSee(route('links.follow', $firstLink), false)
            ->assertSee(route('links.follow', $laterLink), false)
            ->assertSee(route('shop.product', [$creator->profile, $availableProduct]), false)
            ->assertSee('theme-ocean-glass', false)
            ->assertDontSee($hiddenLink->title)
            ->assertDontSee('Different creators destination')
            ->assertDontSee('Inactive hidden guide')
            ->assertDontSee('Draft hidden guide')
            ->assertDontSee('Archived hidden guide')
            ->assertDontSee('Different creators guide');
    }

    public function test_unpublished_profiles_are_not_public_and_do_not_accept_subscriptions(): void
    {
        Mail::fake();
        $creator = $this->creator(['is_published' => false]);

        $this->get(route('profile.show', $creator->profile->slug))->assertNotFound();
        $this->post(route('profile.subscribe', $creator->profile), ['email' => 'reader@example.com'])->assertNotFound();

        $this->assertDatabaseHas('profiles', ['id' => $creator->profile->id, 'view_count' => 10, 'bio_click_count' => 4]);
        $this->assertDatabaseCount('subscribers', 0);
        Mail::assertNothingSent();
    }

    public function test_creator_text_is_escaped_and_private_account_data_is_not_rendered(): void
    {
        $creator = $this->creator([
            'display_name' => '<b>Public display name</b>',
            'bio' => '<script>public-bio-injection</script>',
        ], ['email' => 'private-owner@example.com']);
        $creator->profile->links()->create(['title' => '<img src=x onerror="link-injection">', 'url' => 'https://example.com/public']);
        $this->product($creator, '<b>Product display text</b>', ['slug' => 'escaped-product', 'description' => '<script>product-injection</script>']);
        Order::create(['number' => 'PRIVATE-ORDER-MARKER', 'seller_id' => $creator->id, 'email' => 'private-buyer@example.com', 'subtotal' => 7000, 'total' => 7000]);
        $creator->haloAssistantMessages()->create(['role' => 'assistant', 'content' => 'Private assistant conversation marker.']);

        $this->get(route('profile.show', $creator->profile->slug))
            ->assertOk()
            ->assertSee('&lt;b&gt;Public display name&lt;/b&gt;', false)
            ->assertSee('&lt;script&gt;public-bio-injection&lt;/script&gt;', false)
            ->assertSee('&lt;img src=x onerror=&quot;link-injection&quot;&gt;', false)
            ->assertSee('&lt;b&gt;Product display text&lt;/b&gt;', false)
            ->assertDontSee('<b>Public display name</b>', false)
            ->assertDontSee('<script>public-bio-injection</script>', false)
            ->assertDontSee('<img src=x onerror="link-injection">', false)
            ->assertDontSee('<script>product-injection</script>', false)
            ->assertDontSee('private-owner@example.com')
            ->assertDontSee('private-buyer@example.com')
            ->assertDontSee('PRIVATE-ORDER-MARKER')
            ->assertDontSee('Private assistant conversation marker.')
            ->assertDontSee('name="halo-ai-endpoint"', false)
            ->assertDontSee('data-account-ai-form', false);
    }

    public function test_public_links_keep_tracking_and_reject_inactive_or_unpublished_destinations(): void
    {
        $creator = $this->creator();
        $draftCreator = $this->creator(['is_published' => false]);
        $link = $creator->profile->links()->create(['title' => 'Tracked destination', 'url' => 'https://example.com/destination', 'click_count' => 7]);
        $hiddenLink = $creator->profile->links()->create(['title' => 'Hidden destination', 'url' => 'https://example.com/hidden', 'is_active' => false]);
        $draftLink = $draftCreator->profile->links()->create(['title' => 'Draft destination', 'url' => 'https://example.com/draft']);

        $this->get(route('links.follow', $link))->assertRedirect('https://example.com/destination');
        $this->get(route('links.follow', $hiddenLink))->assertNotFound();
        $this->get(route('links.follow', $draftLink))->assertNotFound();

        $this->assertDatabaseHas('links', ['id' => $link->id, 'click_count' => 8]);
        $this->assertDatabaseHas('links', ['id' => $hiddenLink->id, 'click_count' => 0]);
        $this->assertDatabaseHas('links', ['id' => $draftLink->id, 'click_count' => 0]);
    }

    public function test_profile_taps_update_only_active_cards_belonging_to_that_profile(): void
    {
        $creator = $this->creator();
        $otherCreator = $this->creator();
        $activeCard = ContactlessCard::create(['user_id' => $creator->id, 'profile_id' => $creator->profile->id, 'order_number' => 'PUBLIC-TAP-ACTIVE', 'printed_name' => 'Public Creator', 'status' => 'active', 'tap_count' => 2]);
        $reservedCard = ContactlessCard::create(['user_id' => $creator->id, 'profile_id' => $creator->profile->id, 'order_number' => 'PUBLIC-TAP-RESERVED', 'printed_name' => 'Public Creator', 'status' => 'reserved', 'tap_count' => 5]);
        $otherCard = ContactlessCard::create(['user_id' => $otherCreator->id, 'profile_id' => $otherCreator->profile->id, 'order_number' => 'PUBLIC-TAP-OTHER', 'printed_name' => 'Other Creator', 'status' => 'active', 'tap_count' => 9]);

        foreach ([$activeCard, $reservedCard, $otherCard] as $card) {
            $this->get(route('profile.show', ['slug' => $creator->profile->slug, 'tap' => $card->card_uid]))->assertOk();
        }

        $this->assertDatabaseHas('contactless_cards', ['id' => $activeCard->id, 'tap_count' => 3]);
        $this->assertNotNull($activeCard->fresh()->last_tapped_at);
        $this->assertDatabaseHas('contactless_cards', ['id' => $reservedCard->id, 'tap_count' => 5, 'last_tapped_at' => null]);
        $this->assertDatabaseHas('contactless_cards', ['id' => $otherCard->id, 'tap_count' => 9, 'last_tapped_at' => null]);
    }

    public function test_subscription_form_restores_invalid_input_and_shows_success_feedback(): void
    {
        Mail::fake();
        $creator = $this->creator();
        $profileUrl = route('profile.show', $creator->profile->slug);

        $this->from($profileUrl)->post(route('profile.subscribe', $creator->profile), ['email' => 'invalid-reader-email'])
            ->assertRedirect($profileUrl)
            ->assertSessionHasErrors('email')
            ->assertSessionHasInput('email', 'invalid-reader-email');
        $this->get($profileUrl)->assertOk()->assertSee('invalid-reader-email');
        $this->assertDatabaseCount('subscribers', 0);
        Mail::assertNothingSent();

        $this->from($profileUrl)->post(route('profile.subscribe', $creator->profile), ['email' => 'public-reader@example.com'])
            ->assertRedirect($profileUrl)
            ->assertSessionHas('status', 'You are subscribed.');
        $this->get($profileUrl)->assertOk()->assertSee('You are subscribed.');
        $this->assertDatabaseHas('subscribers', ['user_id' => $creator->id, 'email' => 'public-reader@example.com', 'status' => 'subscribed', 'source' => 'profile']);
        Mail::assertSent(HaloMail::class, 2);
    }
}
