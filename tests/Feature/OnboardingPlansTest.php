<?php

namespace Tests\Feature;

use App\Mail\HaloMail;
use App\Models\Plan;
use App\Models\PlanSubscription;
use App\Models\Profile;
use App\Models\RecurringSubscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class OnboardingPlansTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Http::preventStrayRequests();
        config(['services.payments.driver' => 'paystack', 'services.paystack.secret_key' => 'sk_test_onboarding', 'services.paystack.base_url' => 'https://api.paystack.co']);
    }

    private function user(array $attributes = []): User
    {
        $free = Plan::where('price', 0)->where('is_active', true)->firstOrFail();
        $user = User::factory()->create(array_merge(['plan' => $free->slug, 'plan_id' => $free->id, 'plan_selected_at' => null, 'profile_setup_at' => null, 'onboarding_completed_at' => null, 'onboarding_business_mode' => null], $attributes));
        Profile::create(['user_id' => $user->id, 'display_name' => $user->name, 'slug' => 'onboarding-'.$user->id]);
        return $user;
    }

    private function planData(Plan $plan, array $overrides = []): array
    {
        return array_merge([
            'name' => $plan->name, 'slug' => $plan->slug, 'description' => $plan->description,
            'price' => $plan->price, 'billing_interval' => $plan->billing_interval,
            'features' => ['link_pages'], 'is_active' => true, 'is_featured' => false, 'sort_order' => $plan->sort_order,
        ], $overrides);
    }

    private function readySelection(User $user, ?Plan $plan = null): Plan
    {
        $plan ??= Plan::where('slug', 'glow')->firstOrFail();
        $this->actingAs($user)->post(route('plans.upgrade', $plan), ['onboarding' => 1, 'billing_interval' => 'month'])
            ->assertSessionHasNoErrors()->assertRedirect(route('onboarding'));
        $user->forceFill(['profile_setup_at' => now(), 'onboarding_business_mode' => 'skip'])->save();
        return $plan;
    }

    private function checkoutData(User $user): array
    {
        $user->refresh();
        $plan = $user->onboardingSelectedPlan();
        $interval = $user->onboardingBillingInterval();
        return ['selected_plan_id' => $plan->id, 'billing_interval' => $interval,
            'checkout_amount' => $plan->priceForInterval($interval), 'recurring_consent' => 1];
    }

    private function fakeCheckout(Plan $plan, bool $fails = false): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        $remote = ['id' => 812, 'plan_code' => 'PLN_onboarding', 'amount' => $plan->price * 100,
            'currency' => 'NGN', 'interval' => 'monthly', 'domain' => 'test'];
        Http::fake(['https://api.paystack.co/plan' => Http::response(['status' => true, 'data' => $remote]),
            'https://api.paystack.co/plan/*' => Http::response(['status' => true, 'data' => $remote]),
            'https://api.paystack.co/transaction/initialize' => $fails ? Http::response(['status' => false, 'message' => 'Unavailable'], 400)
                : Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/onboarding']], 200)]);
    }

    private function checkout(User $user, ?Plan $plan = null): PlanSubscription
    {
        $plan = $this->readySelection($user, $plan);
        $this->fakeCheckout($plan);
        $this->from(route('review'))->post(route('onboarding.checkout'), $this->checkoutData($user))
            ->assertSessionHasNoErrors()->assertRedirect('https://checkout.paystack.com/onboarding');
        return $user->planSubscriptions()->latest('id')->firstOrFail();
    }

    private function verifiedData(PlanSubscription $subscription, array $overrides = []): array
    {
        return array_merge(['id' => 8123, 'status' => 'success', 'currency' => 'NGN', 'domain' => 'test',
            'amount' => $subscription->amount * 100, 'reference' => $subscription->payment_reference, 'paid_at' => now()->toIso8601String(),
            'customer' => ['customer_code' => 'CUS_onboarding'.$subscription->user_id], 'plan' => ['plan_code' => 'PLN_onboarding'],
            'subscription' => ['subscription_code' => 'SUB_onboarding'.$subscription->user_id]], $overrides);
    }

    private function webhook(array $data)
    {
        $body = json_encode(['event' => 'charge.success', 'data' => $data]);
        return $this->call('POST', route('paystack.webhook'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $body, 'sk_test_onboarding')], $body);
    }

    public function test_default_free_plan_is_link_in_bio_only_and_paid_tiers_keep_current_prices(): void
    {
        $free = Plan::where('slug', 'free')->firstOrFail();
        $this->assertSame(0, $free->price);
        foreach (array_keys(Plan::FEATURE_CATALOG) as $key) $this->assertSame($key === 'link_pages', $free->hasFeature($key), $key);
        $glow = Plan::where('slug', 'glow')->firstOrFail();
        $studio = Plan::where('slug', 'studio')->firstOrFail();
        $this->assertSame(14500, $glow->price);
        $this->assertSame(38500, $studio->price);
        $this->assertTrue($glow->hasFeature('bookings'));
        $this->assertTrue($glow->hasFeature('commerce'));
        $this->assertTrue($studio->hasFeature('halo_ai'));
        $this->assertTrue($studio->hasFeature('whatsapp_ai'));
        $this->assertTrue($studio->hasFeature('priority_support'));
        $this->assertTrue($studio->hasFeature('contactless'));
    }

    public function test_admin_can_rename_free_plan_but_cannot_grant_it_paid_features(): void
    {
        $admin = $this->user(['role' => 'admin']);
        $free = Plan::where('slug', 'free')->firstOrFail();
        $this->actingAs($admin)->patch(route('admin.plans.update', $free), $this->planData($free, [
            'name' => 'MyGee Starter', 'slug' => 'starter', 'billing_interval' => 'month',
            'features' => ['commerce', 'bookings', 'halo_ai', 'whatsapp_ai', 'priority_support', 'contactless'],
        ]))->assertSessionHasNoErrors();
        $free->refresh();
        $this->assertSame('starter', $free->slug);
        $this->assertSame('forever', $free->billing_interval);
        $this->assertTrue($free->hasFeature('link_pages'));
        $this->assertFalse($free->hasFeature('commerce'));
        $this->assertFalse($free->hasFeature('whatsapp_ai'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'plan.updated', 'user_id' => $admin->id, 'auditable_id' => $free->id]);
    }

    public function test_admin_cannot_remove_the_last_active_free_plan(): void
    {
        $admin = $this->user(['role' => 'admin']);
        $free = Plan::where('slug', 'free')->firstOrFail();
        $this->actingAs($admin)->patch(route('admin.plans.update', $free), $this->planData($free, ['is_active' => false]))->assertSessionHasErrors('plan');
        $this->patch(route('admin.plans.update', $free), $this->planData($free, ['price' => 1000]))->assertSessionHasErrors('plan');
        $this->delete(route('admin.plans.destroy', $free))->assertSessionHasErrors('plan');
        $this->assertTrue($free->fresh()->is_active);
        $this->assertSame(0, $free->fresh()->price);
    }

    public function test_admin_can_edit_paid_features_and_retain_another_free_plan(): void
    {
        $admin = $this->user(['role' => 'admin']);
        $free = Plan::where('slug', 'free')->firstOrFail();
        $this->actingAs($admin)->post(route('admin.plans.store'), $this->planData($free, ['name' => 'Starter', 'slug' => 'starter', 'features' => ['commerce']]))->assertSessionHasNoErrors();
        $this->assertFalse(Plan::where('slug', 'starter')->firstOrFail()->hasFeature('commerce'));
        $this->patch(route('admin.plans.update', $free), $this->planData($free, ['is_active' => false]))->assertSessionHasNoErrors();
        $glow = Plan::where('slug', 'glow')->firstOrFail();
        $this->patch(route('admin.plans.update', $glow), $this->planData($glow, ['price' => 15500, 'features' => ['link_pages', 'commerce', 'bookings', 'halo_ai', 'whatsapp_ai', 'priority_support', 'contactless']]))->assertSessionHasNoErrors();
        $glow->refresh();
        $this->assertSame(15500, $glow->price);
        $this->assertTrue($glow->hasFeature('bookings'));
        $this->assertTrue($glow->hasFeature('whatsapp_ai'));
        $this->assertTrue($glow->hasFeature('contactless'));
    }

    public function test_admin_generated_slug_must_also_be_unique_and_members_cannot_edit_plans(): void
    {
        $admin = $this->user(['role' => 'admin']);
        $free = Plan::where('slug', 'free')->firstOrFail();
        $this->actingAs($admin)->post(route('admin.plans.store'), $this->planData($free, ['slug' => '', 'name' => 'Free']))->assertSessionHasErrors('slug');
        $this->actingAs($this->user())->patch(route('admin.plans.update', $free), $this->planData($free))->assertForbidden();
    }

    public function test_selecting_preassigned_free_plan_marks_selection_and_opens_profile_form(): void
    {
        $user = $this->user();
        $this->actingAs($user)->post(route('plans.upgrade', $user->planRecord), ['onboarding' => 1])->assertRedirect(route('onboarding'));
        $this->assertNotNull($user->fresh()->plan_selected_at);
        $this->assertNull($user->fresh()->onboarding_completed_at);
        $this->assertFalse($user->fresh()->hasPlanFeature('commerce'));
        Http::assertNothingSent();
    }

    public function test_invalid_context_or_inactive_plan_cannot_be_selected(): void
    {
        $user = $this->user();
        $glow = Plan::where('slug', 'glow')->firstOrFail();
        $this->actingAs($user)->post(route('plans.upgrade', $glow), ['onboarding' => 'https://evil.test'])->assertSessionHasErrors('onboarding');
        $glow->update(['is_active' => false]);
        $this->post(route('plans.upgrade', $glow), ['onboarding' => 1])->assertNotFound();
        $this->assertNull($user->fresh()->plan_selected_at);
        Http::assertNothingSent();
    }

    public function test_onboarding_excludes_plans_that_cannot_publish_the_required_link_page(): void
    {
        $user = $this->user();
        $plan = Plan::create(['name'=>'API only plan','slug'=>'api-only','price'=>9000,'features'=>['whatsapp_ai'=>true],'is_active'=>true]);
        $this->actingAs($user)->get(route('onboarding.plans'))->assertOk()->assertDontSee('API only plan')->assertSee('Free');
        $this->post(route('plans.upgrade',$plan),['onboarding'=>1])->assertSessionHasErrors('plan');
        $this->assertDatabaseCount('plan_subscriptions',0);
        $this->assertNull($user->fresh()->plan_selected_at);
        Http::assertNothingSent();
    }

    public function test_manual_gateway_never_activates_paid_plan(): void
    {
        config(['services.payments.driver' => 'manual']);
        $user = $this->user();
        $this->readySelection($user);
        $this->from(route('review'))->post(route('onboarding.checkout'), $this->checkoutData($user))->assertRedirect(route('review'))->assertSessionHasErrors('payment');
        $this->assertNotNull($user->fresh()->plan_selected_at);
        $this->assertFalse($user->fresh()->hasPlanFeature('commerce'));
        $this->assertSame(0, $user->planSubscriptions()->count());
        Http::assertNothingSent();
    }

    public function test_paid_onboarding_stays_free_until_verified_webhook(): void
    {
        $user = $this->user();
        $subscription = $this->checkout($user);
        $this->assertSame('pending', $subscription->status);
        $this->assertNotNull($user->fresh()->plan_selected_at);
        $this->assertFalse($user->fresh()->hasPlanFeature('commerce'));
        $this->webhook($this->verifiedData($subscription))->assertOk();
        $this->assertSame('active', $subscription->fresh()->status);
        $this->assertSame($subscription->plan_id, $user->fresh()->plan_id);
        $this->assertNotNull($user->fresh()->plan_selected_at);
        $this->assertTrue($user->fresh()->hasPlanFeature('commerce'));
    }

    public function test_repeated_checkout_clicks_reuse_the_accounts_pending_payment(): void
    {
        $user = $this->user();
        $subscription = $this->checkout($user);
        $this->post(route('onboarding.checkout'), $this->checkoutData($user))->assertRedirect('https://checkout.paystack.com/onboarding');
        $this->assertSame(1, $user->planSubscriptions()->count());
        Http::assertSentCount(3);
        $this->assertNotNull($user->fresh()->plan_selected_at);
    }

    public function test_failed_initialization_keeps_user_free_and_the_saved_onboarding_draft(): void
    {
        $user = $this->user();
        $plan = $this->readySelection($user);
        $this->fakeCheckout($plan, true);
        $this->from(route('review'))->post(route('onboarding.checkout'), $this->checkoutData($user))->assertSessionHasErrors('payment');
        $this->assertNotNull($user->fresh()->plan_selected_at);
        $this->assertNull($user->fresh()->onboarding_completed_at);
        $this->assertFalse($user->fresh()->hasPlanFeature('commerce'));
        $this->assertSame('failed', $user->planSubscriptions()->firstOrFail()->status);
    }

    public function test_callback_continues_only_its_authenticated_owner_onboarding(): void
    {
        $user = $this->user();
        $subscription = $this->checkout($user);
        Http::fake(['https://api.paystack.co/transaction/verify/*' => Http::response(['status' => true, 'data' => $this->verifiedData($subscription)], 200)]);
        $this->get(route('paystack.callback', ['reference' => $subscription->payment_reference]))->assertRedirect(route('review'));
        $other = $this->user();
        $this->actingAs($other)->get(route('paystack.callback', ['reference' => $subscription->payment_reference]))->assertRedirect(route('settings'));
        $this->assertNull($other->fresh()->plan_selected_at);
        $this->assertFalse($other->fresh()->hasPlanFeature('commerce'));
    }

    public function test_amount_mismatch_cannot_unlock_paid_tools(): void
    {
        $user = $this->user();
        $subscription = $this->checkout($user);
        $this->webhook($this->verifiedData($subscription, ['amount' => 100]))->assertStatus(500);
        $this->assertNotNull($user->fresh()->plan_selected_at);
        $this->assertSame('pending', $subscription->fresh()->status);
        $this->assertFalse($user->fresh()->hasPlanFeature('commerce'));
    }

    public function test_paid_terms_are_snapshotted_and_replayed_notification_cannot_undo_free_downgrade(): void
    {
        $user = $this->user();
        $subscription = $this->checkout($user);
        $subscription->plan->update(['billing_interval' => 'year']);
        $data = $this->verifiedData($subscription);
        $this->webhook($data)->assertOk();
        $this->assertTrue($subscription->fresh()->ends_at->equalTo($subscription->fresh()->starts_at->addMonthNoOverflow()));
        RecurringSubscription::where('plan_subscription_id', $subscription->id)->update(['status' => 'not_renewing', 'cancelled_at' => now()]);
        $user->forceFill(['onboarding_completed_at' => now()])->save();
        $free = Plan::where('slug', 'free')->firstOrFail();
        $this->actingAs($user->fresh())->post(route('plans.upgrade', $free))->assertRedirect(route('settings'));
        $this->assertSame('cancelled', $subscription->fresh()->status);
        $this->webhook($data)->assertOk();
        $this->assertSame($free->id, $user->fresh()->plan_id);
        $this->assertFalse($user->fresh()->hasPlanFeature('commerce'));
    }

    public function test_verified_signup_starts_plan_choice_even_with_an_intended_url(): void
    {
        $code = null;
        $this->withSession(['url.intended' => route('dashboard')])->post(route('register.store'), [
            'name' => 'New Creator', 'email' => 'creator@example.test', 'phone' => '+2348012345678', 'password' => 'password', 'password_confirmation' => 'password',
        ])->assertRedirect(route('login.otp'));
        Mail::assertSent(HaloMail::class, function ($mail) use (&$code) { $code = $mail->data['code'] ?? null; return $mail->template === 'login-otp'; });
        $this->post(route('login.otp.verify'), ['code' => $code])->assertRedirect(route('onboarding.plans'));
        $this->assertAuthenticated();
        $this->assertNotNull(User::where('email', 'creator@example.test')->firstOrFail()->email_verified_at);
        $this->assertNull(User::where('email', 'creator@example.test')->firstOrFail()->plan_selected_at);
    }

    public function test_signup_uses_active_free_plan_after_admin_renames_it(): void
    {
        $free = Plan::where('slug', 'free')->firstOrFail();
        $free->update(['name' => 'Starter', 'slug' => 'starter']);
        $this->post(route('register.store'), ['name' => 'Starter Person', 'email' => 'starter@example.test', 'phone' => '+2348012345688', 'password' => 'password', 'password_confirmation' => 'password'])->assertRedirect(route('login.otp'));
        $user = User::where('email', 'starter@example.test')->firstOrFail();
        $this->assertSame($free->id, $user->plan_id);
        $this->assertSame('starter', $user->plan);
    }
}
