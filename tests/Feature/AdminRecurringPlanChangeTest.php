<?php

namespace Tests\Feature;

use App\Models\{AuditLog, Plan, PlanSubscription, Profile, RecurringSubscription, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Tests\TestCase;

class AdminRecurringPlanChangeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    private function member(array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        Profile::create(['user_id' => $user->id, 'display_name' => $user->name, 'slug' => 'admin-recurring-'.$user->id]);
        return $user;
    }

    private function subscription(User $user, string $status = 'active', bool $recurring = true): PlanSubscription
    {
        return $user->planSubscriptions()->create(['plan_id' => $user->plan_id, 'status' => $status,
            'amount' => $user->planRecord->price, 'currency' => 'NGN', 'payment_reference' => 'admin-change-'.$user->id,
            'starts_at' => now()->subDay(), 'ends_at' => $status === 'active' ? now()->addDays(29) : null,
            'metadata' => ['payment_driver' => 'paystack', 'paystack_id' => 400 + $user->id, 'billing_interval' => 'month', 'recurring' => $recurring]]);
    }

    private function automatic(User $user, PlanSubscription $local, string $status = 'active'): RecurringSubscription
    {
        $fingerprint = hash('sha256', 'admin-recurring-test');
        $price = DB::table('recurring_plan_prices')->insertGetId(['plan_id' => $user->plan_id,
            'identity' => hash('sha256', 'admin-price-'.$user->id), 'credential_fingerprint' => $fingerprint,
            'billing_interval' => 'month', 'amount' => $local->amount, 'currency' => 'NGN', 'status' => 'ready',
            'provider_plan_code' => 'PLN_admin'.$user->id, 'created_at' => now(), 'updated_at' => now()]);

        return RecurringSubscription::create(['user_id' => $user->id, 'plan_id' => $user->plan_id,
            'plan_subscription_id' => $local->id, 'recurring_plan_price_id' => $price,
            'credential_fingerprint' => $fingerprint, 'checkout_reference' => $local->payment_reference,
            'billing_interval' => 'month', 'amount' => $local->amount, 'currency' => 'NGN', 'status' => $status,
            'provider_plan_code' => 'PLN_admin'.$user->id, 'customer_code' => 'CUS_admin'.$user->id,
            'provider_subscription_code' => 'SUB_admin'.$user->id, 'initial_paid_at' => $local->starts_at,
            'paid_through_at' => $local->ends_at, 'cancelled_at' => $status === 'not_renewing' ? now() : null]);
    }

    public function test_active_automatic_billing_blocks_admin_plan_changes_without_partial_edits_or_audits(): void
    {
        $admin = $this->member(['role' => 'admin']);
        $member = $this->member(['role' => 'user', 'is_active' => true]);
        $local = $this->subscription($member);
        $automatic = $this->automatic($member, $local);
        $old = $member->only(['role', 'plan', 'plan_id', 'is_active']);

        $this->actingAs($admin)->from(route('admin.users'))->patch(route('admin.users.update', $member), [
            'role' => 'admin', 'plan' => 'studio', 'is_active' => 0,
        ])->assertRedirect(route('admin.users'))->assertSessionHasErrors('plan');

        $this->assertSame($old, $member->fresh()->only(array_keys($old)));
        $this->assertSame('active', $automatic->fresh()->status);
        $this->assertSame('active', $local->fresh()->status);
        $this->assertDatabaseCount('audit_logs', 0);
        Http::assertNothingSent();
    }

    public function test_same_plan_and_role_edits_remain_allowed_during_automatic_billing(): void
    {
        $admin = $this->member(['role' => 'admin']);
        $member = $this->member(['role' => 'user', 'is_active' => true]);
        $local = $this->subscription($member);
        $automatic = $this->automatic($member, $local);
        $planId = $member->plan_id;

        $this->actingAs($admin)->patch(route('admin.users.update', $member), [
            'role' => 'admin', 'plan' => $member->plan, 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame('admin', $member->fresh()->role);
        $this->assertTrue($member->fresh()->is_active);
        $this->assertSame($planId, $member->fresh()->plan_id);
        $this->patch(route('admin.users.update', $member), ['role' => 'user', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame('user', $member->fresh()->role);
        $this->assertTrue($member->fresh()->is_active);
        $this->assertSame($planId, $member->fresh()->plan_id);
        $this->assertSame('active', $automatic->fresh()->status);
        $this->assertDatabaseCount('audit_logs', 2);
        $audit = AuditLog::where('action', 'user.updated')->orderBy('id')->firstOrFail();
        $this->assertSame('user', $audit->old_values['role']);
        $this->assertSame('admin', $audit->new_values['role']);
        Http::assertNothingSent();
    }

    public function test_admin_can_change_plan_after_automatic_renewal_has_been_cancelled(): void
    {
        $admin = $this->member(['role' => 'admin']);
        $member = $this->member();
        $local = $this->subscription($member);
        $automatic = $this->automatic($member, $local, 'not_renewing');
        $paidThrough = $local->ends_at->copy();
        $studio = Plan::where('slug', 'studio')->firstOrFail();

        $this->actingAs($admin)->patch(route('admin.users.update', $member), ['plan' => $studio->slug])->assertSessionHasNoErrors();

        $this->assertSame($studio->id, $member->fresh()->plan_id);
        $this->assertSame($studio->slug, $member->fresh()->plan);
        $this->assertSame('not_renewing', $automatic->fresh()->status);
        $this->assertSame('active', $local->fresh()->status);
        $this->assertTrue($local->fresh()->ends_at->equalTo($paidThrough));
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.updated', 'user_id' => $admin->id, 'auditable_id' => $member->id]);
        Http::assertNothingSent();
    }

    public function test_disabling_the_account_requires_automatic_renewal_to_be_off_first(): void
    {
        $admin = $this->member(['role' => 'admin']);
        $member = $this->member(['role' => 'user', 'is_active' => true]);
        $local = $this->subscription($member);
        $automatic = $this->automatic($member, $local);

        $this->actingAs($admin)->patch(route('admin.users.update', $member), ['is_active' => 0, 'role' => 'admin'])->assertSessionHasErrors('plan');
        $this->assertTrue($member->fresh()->is_active);
        $this->assertSame('user', $member->fresh()->role);
        $this->assertDatabaseCount('audit_logs', 0);

        $automatic->update(['status' => 'not_renewing', 'cancelled_at' => now()]);
        $this->patch(route('admin.users.update', $member), ['is_active' => 0, 'role' => 'admin'])->assertSessionHasNoErrors();
        $this->assertFalse($member->fresh()->is_active);
        $this->assertSame('admin', $member->fresh()->role);
        $this->assertSame('not_renewing', $automatic->fresh()->status);
        $this->assertSame('active', $local->fresh()->status);
        $this->assertDatabaseCount('audit_logs', 1);
        Http::assertNothingSent();
    }

    public function test_pending_recurring_checkout_blocks_admin_plan_changes_before_remote_record_exists(): void
    {
        $admin = $this->member(['role' => 'admin']);
        $member = $this->member(['role' => 'user', 'is_active' => true]);
        $local = $this->subscription($member, 'pending');
        $old = $member->only(['role', 'plan', 'plan_id', 'is_active']);
        $this->assertDatabaseCount('recurring_subscriptions', 0);

        $this->actingAs($admin)->patch(route('admin.users.update', $member), ['plan' => 'free', 'role' => 'admin', 'is_active' => 0])
            ->assertSessionHasErrors('plan');
        $this->patch(route('admin.users.update', $member), ['is_active' => 0])->assertSessionHasErrors('plan');

        $this->assertSame($old, $member->fresh()->only(array_keys($old)));
        $this->assertSame('pending', $local->fresh()->status);
        $this->assertDatabaseCount('audit_logs', 0);
        Http::assertNothingSent();
    }

    public function test_legacy_one_time_billing_keeps_existing_admin_plan_assignment_behavior(): void
    {
        $admin = $this->member(['role' => 'admin']);
        $member = $this->member(['role' => 'user', 'is_active' => true]);
        $local = $this->subscription($member, 'active', false);
        $studio = Plan::where('slug', 'studio')->firstOrFail();

        $this->actingAs($admin)->patch(route('admin.users.update', $member), ['role' => 'admin', 'plan' => 'studio', 'is_active' => 0])
            ->assertSessionHasNoErrors();

        $this->assertSame('admin', $member->fresh()->role);
        $this->assertFalse($member->fresh()->is_active);
        $this->assertSame($studio->id, $member->fresh()->plan_id);
        $this->assertSame('studio', $member->fresh()->plan);
        $this->assertSame('active', $local->fresh()->status);
        $this->assertDatabaseCount('recurring_subscriptions', 0);
        $this->assertDatabaseCount('plan_subscriptions', 1);
        $this->assertDatabaseCount('audit_logs', 1);
        Http::assertNothingSent();
    }
}
