<?php

namespace Tests\Feature;

use App\Models\{Plan, PlanSubscription, Profile, RecurringSubscription, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Http, Mail, Storage};
use Tests\TestCase;

class OnboardingDeferredPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('public');
        Storage::fake('local');
        Http::preventStrayRequests();
        config(['services.payments.driver' => 'paystack', 'services.paystack.secret_key' => 'sk_test_deferred', 'services.paystack.base_url' => 'https://api.paystack.co']);
    }

    private function member(array $attributes = []): User
    {
        $free = Plan::where('slug', 'free')->firstOrFail();
        $user = User::factory()->create($attributes + ['plan' => $free->slug, 'plan_id' => $free->id,
            'plan_selected_at' => null, 'profile_setup_at' => null, 'onboarding_completed_at' => null,
            'onboarding_business_mode' => null]);
        Profile::create(['user_id' => $user->id, 'display_name' => $user->name, 'slug' => 'deferred-'.$user->id]);
        return $user;
    }

    private function choose(User $user, string $slug = 'glow', string $interval = 'month'): Plan
    {
        $plan = Plan::where('slug', $slug)->firstOrFail();
        $this->actingAs($user)->post(route('plans.upgrade', $plan), ['onboarding' => 1, 'billing_interval' => $interval])
            ->assertSessionHasNoErrors()->assertRedirect(route('onboarding'));
        $user->refresh();
        return $plan;
    }

    private function profile(User $user, array $extra = []): void
    {
        $this->actingAs($user)->post(route('onboarding.setup'), array_replace([
            'display_name' => 'Ada Deferred Studio', 'bio' => 'Thoughtful ideas, shared in one place.',
            'slug' => $user->profile->slug, 'theme' => 'editorial-aura',
            'socials' => ['instagram' => '@ada.studio', 'x' => '@ada_studio'],
            'links' => [['title' => 'My portfolio', 'url' => 'https://example.com/portfolio']],
        ], $extra))->assertSessionHasNoErrors()->assertRedirect(route('onboarding.business'));
        $user->refresh();
    }

    private function store(User $user): void
    {
        $this->post(route('onboarding.business.save'), ['mode' => 'store'])->assertRedirect(route('onboarding.store'));
        $this->post(route('onboarding.store.save'), ['shop_title' => 'Made by Ada', 'shop_subtitle' => 'A considered collection.',
            'store_theme' => 'warm-goods', 'name' => 'A considered guide', 'description' => 'An original digital guide.',
            'type' => 'digital', 'price' => 6500, 'stock' => null, 'file' => UploadedFile::fake()->create('guide.pdf', 8)])
            ->assertSessionHasNoErrors()->assertRedirect(route('review'));
        $user->refresh();
    }

    private function ready(User $user, string $interval = 'month'): Plan
    {
        $plan = $this->choose($user, 'glow', $interval);
        $this->profile($user);
        $this->post(route('onboarding.business.save'), ['mode' => 'skip'])->assertRedirect(route('review'));
        $user->refresh();
        return $plan;
    }

    private function quote(User $user, array $extra = []): array
    {
        $user->refresh();
        $plan = $user->onboardingSelectedPlan();
        $interval = $user->onboardingBillingInterval();
        return array_replace(['selected_plan_id' => $plan->id, 'billing_interval' => $interval,
            'checkout_amount' => $plan->priceForInterval($interval), 'recurring_consent' => 1], $extra);
    }

    private function fakeCheckout(Plan $plan, string $interval = 'month', bool $failInitialization = false): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        $remote = ['id' => 981, 'plan_code' => 'PLN_deferred', 'amount' => $plan->priceForInterval($interval) * 100,
            'currency' => 'NGN', 'interval' => $interval === 'year' ? 'annually' : 'monthly', 'domain' => 'test'];
        Http::fake(['api.paystack.co/plan' => Http::response(['status' => true, 'data' => $remote]),
            'api.paystack.co/plan/*' => Http::response(['status' => true, 'data' => $remote]),
            'api.paystack.co/transaction/initialize' => $failInitialization ? Http::response(['status' => false], 503)
                : Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/deferred']])]);
    }

    private function verifyCallback(User $user, PlanSubscription $subscription): void
    {
        $recurring = RecurringSubscription::where('plan_subscription_id', $subscription->id)->firstOrFail();
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake(['api.paystack.co/transaction/verify/*' => Http::response(['status' => true, 'data' => [
            'id' => 18000 + $subscription->id, 'reference' => $subscription->payment_reference, 'status' => 'success',
            'amount' => $subscription->amount * 100, 'currency' => 'NGN', 'domain' => 'test', 'paid_at' => now()->toIso8601String(),
            'customer' => ['customer_code' => 'CUS_deferred'.$user->id], 'plan' => ['plan_code' => $recurring->provider_plan_code],
            'subscription' => ['subscription_code' => 'SUB_deferred'.$user->id],
        ]] )]);
        $this->actingAs($user)->get(route('paystack.callback', ['reference' => $subscription->payment_reference]))
            ->assertSessionHasNoErrors()->assertRedirect(route('review'));
        $user->refresh();
    }

    public function test_paid_monthly_and_annual_choices_are_saved_without_checkout_or_paid_entitlements(): void
    {
        foreach (['month', 'year'] as $interval) {
            $user = $this->member();
            $plan = $this->choose($user, 'glow', $interval);
            $this->assertSame($plan->id, $user->onboarding_plan_id);
            $this->assertSame($interval, $user->onboarding_billing_interval);
            $this->assertSame($plan->id, $user->onboardingSelectedPlan()->id);
            $this->assertSame('free', $user->plan);
            $this->assertNotSame($plan->id, $user->plan_id);
            $this->assertNotNull($user->plan_selected_at);
            $this->assertTrue($user->onboardingHasFeature('commerce'));
            $this->assertTrue($user->onboardingNeedsPayment());
            $this->assertFalse($user->hasPlanFeature('commerce'));
            $this->get(route('onboarding'))->assertOk()->assertSee('name="socials[instagram]"', false);
            $this->get(route('onboarding.plans'))->assertOk()->assertDontSee('name="recurring_consent"', false);
            $this->get(route('dashboard'))->assertRedirect(route('onboarding'));
        }
        $this->assertDatabaseCount('plan_subscriptions', 0);
        $this->assertDatabaseCount('recurring_subscriptions', 0);
        Http::assertNothingSent();
    }

    public function test_socials_and_store_can_be_prepared_before_payment_but_stay_private_until_verified_and_published(): void
    {
        $user = $this->member();
        $plan = $this->choose($user);
        $this->profile($user, ['theme' => 'noir-portfolio']);
        $this->store($user);
        $product = $user->products()->firstOrFail();
        $this->assertSame('https://instagram.com/ada.studio', $user->profile->fresh()->socials['instagram']);
        $this->assertSame('noir-portfolio', $user->profile->fresh()->theme);
        Storage::disk('local')->assertExists($product->file_path);
        $this->get(route('review'))->assertOk()->assertSee('A considered guide')->assertSee('Pay with Paystack')->assertSee('name="recurring_consent"', false);
        $this->from(route('review'))->post(route('profile.publish'))->assertRedirect(route('review'))->assertSessionHasErrors('payment');
        $this->assertFalse($user->profile->fresh()->is_published);
        $this->assertFalse($user->fresh()->hasPlanFeature('commerce'));
        $this->get(route('profile.show', $user->profile->slug))->assertNotFound();
        $this->get(route('shop', $user->profile))->assertNotFound();
        $this->get(route('shop.product', [$user->profile, $product]))->assertNotFound();
        $this->post(route('orders.store'), ['product_id' => $product->id, 'quantity' => 1, 'name' => 'Guest', 'email' => 'guest@example.test'])->assertNotFound();
        $this->getJson(route('commerce'))->assertStatus(409);
        $this->assertDatabaseCount('plan_subscriptions', 0);
        Http::assertNothingSent();

        $this->fakeCheckout($plan);
        $this->from(route('review'))->post(route('onboarding.checkout'), $this->quote($user))->assertSessionHasNoErrors()->assertRedirect('https://checkout.paystack.com/deferred');
        $subscription = $user->planSubscriptions()->latest('id')->firstOrFail();
        $this->assertSame('pending', $subscription->status);
        $this->assertFalse($user->fresh()->hasPlanFeature('commerce'));
        $this->verifyCallback($user, $subscription);
        $this->assertTrue($user->hasPlanFeature('commerce'));
        $this->assertFalse($user->onboardingNeedsPayment());
        $this->assertFalse($user->profile->fresh()->is_published);
        $this->post(route('profile.publish'))->assertRedirect(route('published'));
        $this->assertNotNull($user->fresh()->onboarding_completed_at);
        $this->get(route('profile.show', $user->profile->slug))->assertOk()->assertSee('https://instagram.com/ada.studio', false);
        $this->get(route('shop', $user->profile))->assertOk()->assertSee('A considered guide');
    }

    public function test_booking_can_be_prepared_without_a_product_but_public_booking_requires_payment_and_publish(): void
    {
        $user = $this->member();
        $plan = $this->choose($user);
        $this->profile($user);
        $this->post(route('onboarding.business.save'), ['mode' => 'bookings'])->assertRedirect(route('onboarding.booking'));
        $this->post(route('onboarding.booking.save'), ['name' => 'Design with Ada', 'description' => 'A useful conversation.',
            'duration_minutes' => 30, 'timezone' => 'Africa/Lagos', 'weekdays' => [1, 2, 3, 4, 5],
            'start_time' => '09:00', 'end_time' => '17:00', 'lead_time_minutes' => 60, 'price' => null])
            ->assertSessionHasNoErrors()->assertRedirect(route('review'));
        $service = $user->bookingServices()->firstOrFail();
        $this->assertDatabaseCount('products', 0);
        $this->get(route('review'))->assertOk()->assertSee('Design with Ada')->assertSee('Pay with Paystack');
        $this->get(route('booking.public.show', [$user->profile, $service->slug]))->assertNotFound();
        $this->assertFalse($user->fresh()->hasPlanFeature('bookings'));
        Http::assertNothingSent();

        $this->fakeCheckout($plan);
        $this->post(route('onboarding.checkout'), $this->quote($user))->assertRedirect('https://checkout.paystack.com/deferred');
        $this->verifyCallback($user, $user->planSubscriptions()->latest('id')->firstOrFail());
        $this->post(route('profile.publish'))->assertRedirect(route('published'));
        $this->get(route('booking.public.show', [$user->profile, $service->slug]))->assertOk()->assertSee('Design with Ada');
    }

    public function test_final_checkout_requires_finished_draft_and_fresh_consent_for_the_stored_quote(): void
    {
        $user = $this->member();
        $plan = $this->choose($user, 'glow', 'year');
        $this->post(route('onboarding.checkout'), $this->quote($user))->assertRedirect(route('onboarding'));
        $this->profile($user);
        $this->post(route('onboarding.business.save'), ['mode' => 'store'])->assertRedirect(route('onboarding.store'));
        $this->post(route('onboarding.checkout'), $this->quote($user))->assertRedirect(route('onboarding.store'));
        $this->store($user);
        $this->post(route('onboarding.checkout'), $this->quote($user, ['recurring_consent' => null]))->assertSessionHasErrors('recurring_consent');
        foreach ([['selected_plan_id' => Plan::where('slug', 'studio')->value('id')], ['billing_interval' => 'month'], ['checkout_amount' => 1]] as $changedQuote) {
            $this->post(route('onboarding.checkout'), $this->quote($user, $changedQuote))->assertSessionHasErrors();
        }
        $stale = $this->quote($user);
        $plan->update(['annual_price' => $plan->annual_price + 1000]);
        $this->travel(61)->seconds();
        $this->post(route('onboarding.checkout'), $stale)->assertSessionHasErrors();
        $this->assertDatabaseCount('plan_subscriptions', 0);
        $this->assertDatabaseCount('recurring_subscriptions', 0);
        $this->assertFalse($user->profile->fresh()->is_published);
        Http::assertNothingSent();
    }

    public function test_pending_checkout_is_reused_and_a_returning_user_resumes_the_saved_review(): void
    {
        $user = $this->member();
        $plan = $this->ready($user, 'year');
        $this->fakeCheckout($plan, 'year');
        $quote = $this->quote($user);
        $this->post(route('onboarding.checkout'), $quote)->assertRedirect('https://checkout.paystack.com/deferred');
        $this->post(route('onboarding.checkout'), $quote)->assertRedirect('https://checkout.paystack.com/deferred');
        Http::assertSentCount(3);
        $this->assertSame(1, $user->planSubscriptions()->count());
        $this->assertSame(1, RecurringSubscription::where('user_id', $user->id)->count());
        $this->from(route('review'))->post(route('plans.upgrade', Plan::where('slug', 'free')->firstOrFail()), ['onboarding' => 1, 'billing_interval' => 'forever'])
            ->assertSessionHasErrors('plan');
        $this->assertSame($plan->id, $user->fresh()->onboarding_plan_id);
        $this->flushSession();
        $this->actingAs($user->fresh())->get(route('dashboard'))->assertRedirect(route('review'));
        $this->get(route('review'))->assertOk()->assertSee('Ada Deferred Studio');
        $this->assertSame('free', $user->fresh()->plan);
        $this->assertFalse($user->profile->fresh()->is_published);
    }

    public function test_failed_final_checkout_keeps_the_saved_socials_and_product_for_a_safe_return(): void
    {
        $user = $this->member();
        $plan = $this->choose($user);
        $this->profile($user);
        $this->store($user);
        $product = $user->products()->firstOrFail();
        $this->fakeCheckout($plan, 'month', true);
        $this->from(route('review'))->post(route('onboarding.checkout'), $this->quote($user))->assertRedirect(route('review'))->assertSessionHasErrors('payment');
        $this->assertSame('failed', $user->planSubscriptions()->latest('id')->firstOrFail()->status);
        $this->assertSame('free', $user->fresh()->plan);
        $this->assertNull($user->fresh()->onboarding_completed_at);
        $this->assertSame($product->id, $user->fresh()->onboarding_product_id);
        $this->assertSame('https://instagram.com/ada.studio', $user->profile->fresh()->socials['instagram']);
        Storage::disk('local')->assertExists($product->file_path);
        $this->assertFalse($user->profile->fresh()->is_published);
        $this->flushSession();
        $this->actingAs($user->fresh())->get(route('dashboard'))->assertRedirect(route('review'));
        $this->get(route('review'))->assertOk()->assertSee('A considered guide');
    }

    public function test_free_choice_cannot_prepare_paid_tools_and_publishes_without_any_payment(): void
    {
        $user = $this->member();
        $this->choose($user, 'free', 'forever');
        $this->profile($user);
        $this->post(route('onboarding.business.save'), ['mode' => 'store'])->assertForbidden();
        $this->post(route('onboarding.business.save'), ['mode' => 'bookings'])->assertForbidden();
        $this->post(route('onboarding.business.save'), ['mode' => 'skip'])->assertRedirect(route('review'));
        $this->get(route('review'))->assertOk()->assertSee('Publish my MyGee')->assertDontSee('Pay with Paystack');
        $this->assertFalse($user->fresh()->onboardingNeedsPayment());
        $this->post(route('profile.publish'))->assertRedirect(route('published'));
        $this->assertNotNull($user->fresh()->onboarding_completed_at);
        $this->get(route('profile.show', $user->profile->slug))->assertOk();
        $this->assertDatabaseMissing('plan_subscriptions', ['user_id' => $user->id, 'amount' => 14500]);
        $this->assertDatabaseCount('recurring_subscriptions', 0);
        Http::assertNothingSent();
    }

    public function test_switching_to_free_clears_premium_theme_and_does_not_expose_prepared_paid_drafts(): void
    {
        $user = $this->member();
        $this->choose($user);
        $this->profile($user, ['theme' => 'noir-portfolio']);
        $this->store($user);
        $product = $user->products()->firstOrFail();
        $this->choose($user, 'free', 'forever');
        $this->assertSame('editorial-aura', $user->profile->fresh()->theme);
        $this->assertSame('skip', $user->fresh()->onboarding_business_mode);
        $this->assertSame($product->id, $user->fresh()->onboarding_product_id);
        Storage::disk('local')->assertExists($product->file_path);
        $this->post(route('profile.publish'))->assertRedirect(route('published'));
        $this->get(route('profile.show', $user->profile->slug))->assertOk()->assertSee('theme-editorial-aura', false)->assertDontSee('A considered guide');
        $this->get(route('shop', $user->profile))->assertNotFound();
        $this->assertFalse($user->fresh()->hasPlanFeature('commerce'));
        $this->assertDatabaseCount('recurring_subscriptions', 0);
        Http::assertNothingSent();
    }

    public function test_existing_verified_paid_onboarding_can_publish_without_being_charged_again(): void
    {
        $plan = Plan::where('slug', 'glow')->firstOrFail();
        $user = $this->member(['plan' => $plan->slug, 'plan_id' => $plan->id, 'plan_selected_at' => now(),
            'profile_setup_at' => now(), 'onboarding_business_mode' => 'skip']);
        $user->planSubscriptions()->create(['plan_id' => $plan->id, 'status' => 'active', 'amount' => $plan->price,
            'currency' => 'NGN', 'payment_reference' => 'already-paid-'.$user->id, 'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(29), 'metadata' => ['payment_driver' => 'paystack', 'paystack_id' => 4400,
                'billing_interval' => 'month', 'onboarding' => true, 'recurring' => false]]);
        $this->choose($user);
        $this->get(route('review'))->assertOk()->assertSee('Publish my MyGee')->assertDontSee('Pay with Paystack');
        $this->assertFalse($user->fresh()->onboardingNeedsPayment());
        $this->post(route('profile.publish'))->assertRedirect(route('published'));
        $this->assertSame(1, $user->planSubscriptions()->count());
        $this->assertDatabaseCount('recurring_subscriptions', 0);
        Http::assertNothingSent();
    }
    public function test_incomplete_accounts_using_the_pricing_form_still_prepare_their_page_before_payment(): void
    {
        $user = $this->member();
        $plan = Plan::where('slug','glow')->firstOrFail();
        $this->actingAs($user)->post(route('plans.upgrade',$plan), ['billing_interval'=>'year'])
            ->assertRedirect(route('onboarding'))->assertSessionHasNoErrors();
        $this->assertSame($plan->id,$user->fresh()->onboarding_plan_id);
        $this->assertSame('free',$user->fresh()->plan);
        $this->assertDatabaseCount('plan_subscriptions',0);
        Http::assertNothingSent();
    }

    public function test_failed_payment_confirmation_returns_to_the_saved_review_instead_of_restarting_setup(): void
    {
        $user = $this->member();
        $plan = $this->ready($user);
        $this->fakeCheckout($plan);
        $this->post(route('onboarding.checkout'),$this->quote($user))->assertRedirect('https://checkout.paystack.com/deferred');
        $subscription = $user->planSubscriptions()->latest('id')->firstOrFail();
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake(['api.paystack.co/transaction/verify/*'=>Http::response(['status'=>false],503)]);
        $this->get(route('paystack.callback',['reference'=>$subscription->payment_reference]))->assertRedirect(route('review'))->assertSessionHasErrors('payment');
        $this->assertSame('pending',$subscription->fresh()->status);
        $this->assertSame('https://instagram.com/ada.studio',$user->profile->fresh()->socials['instagram']);
        $this->assertFalse($user->profile->fresh()->is_published);
        $this->assertFalse($user->fresh()->hasPlanFeature('commerce'));
        Http::assertSentCount(1);
    }

    public function test_pending_checkout_keeps_the_agreed_price_after_an_admin_edits_the_plan(): void
    {
        $user = $this->member();
        $plan = $this->ready($user,'year');
        $this->fakeCheckout($plan,'year');
        $quote = $this->quote($user);
        $this->post(route('onboarding.checkout'),$quote)->assertRedirect('https://checkout.paystack.com/deferred');
        $this->travel(16)->minutes();
        $plan->update(['annual_price'=>$quote['checkout_amount']+5000]);
        $this->get(route('review'))->assertOk()->assertSee('value="'.$quote['checkout_amount'].'"',false);
        $this->post(route('onboarding.checkout'),$quote)->assertRedirect('https://checkout.paystack.com/deferred');
        $this->assertSame(1,$user->planSubscriptions()->count());
        Http::assertSentCount(3);
    }

}
