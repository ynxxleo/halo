<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingService;
use App\Models\Plan;
use App\Models\Profile;
use App\Models\User;
use App\Services\BookingAvailability;
use App\Services\BookingServiceManager;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BookingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('UTC')->setDate(2027, 1, 4)->setTime(7, 0)); // Monday, 08:00 in Lagos.
    }

    private function creator(string $slug = 'ada', bool $enabled = true): array
    {
        $plan = Plan::create(['name' => $slug.' plan', 'slug' => $slug.'-plan', 'price' => $enabled ? 5000 : 0, 'features' => ['bookings' => $enabled, 'link_pages' => true], 'is_active' => true]);
        $user = User::factory()->create(['plan_id' => $plan->id]);
        $profile = Profile::create(['user_id' => $user->id, 'slug' => $slug, 'display_name' => 'Ada Okafor', 'is_published' => true]);
        return [$user, $profile];
    }

    private function service(User $owner, array $overrides = []): BookingService
    {
        return app(BookingServiceManager::class)->create($owner, array_replace([
            'name' => 'Discovery call', 'description' => 'A little time for your big idea.',
            'duration_minutes' => 30, 'timezone' => 'Africa/Lagos', 'weekdays' => [1,2,3,4,5],
            'start_time' => '09:00', 'end_time' => '17:00', 'lead_time_minutes' => 60,
            'price' => 10000, 'location' => 'Online', 'is_active' => true,
        ], $overrides));
    }

    private function guest(array $overrides = []): array
    {
        return array_replace(['name' => 'Visitor Name', 'email' => 'visitor@example.test', 'phone' => '+2348012345678', 'notes' => 'My project is private.', 'date' => '2027-01-04', 'time' => '09:00'], $overrides);
    }

    public function test_owner_can_create_a_service_and_duplicate_names_get_distinct_urls(): void
    {
        [$user] = $this->creator();
        $payload = $this->service($user)->only(['name','description','duration_minutes','timezone','weekdays','start_time','end_time','lead_time_minutes','price','location','is_active']);
        $this->actingAs($user)->post(route('booking-services.store'), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('booking_services', ['user_id' => $user->id, 'slug' => 'discovery-call-2', 'price' => 10000]);
    }

    public function test_dashboard_and_mutations_are_scoped_to_the_owner(): void
    {
        [$owner, $profile] = $this->creator();
        [$other] = $this->creator('other');
        $service = $this->service($owner);
        $this->post(route('booking.public.store', [$profile, $service->slug]), $this->guest())->assertRedirect();
        $booking = Booking::firstOrFail();
        $this->actingAs($other)->get(route('bookings.index'))->assertOk()->assertDontSee('Visitor Name');
        $this->patch(route('booking-services.update', $service), [])->assertForbidden();
        $this->patch(route('bookings.status', $booking), ['status' => 'confirmed'])->assertForbidden();
        $this->actingAs($owner)->get(route('bookings.index'))->assertOk()->assertSee('Visitor Name')->assertSee('My project is private.');
    }

    public function test_free_plan_has_no_owner_or_public_booking_access(): void
    {
        [$owner, $profile] = $this->creator('free', false);
        $service = $this->service($owner);
        $this->get(route('booking.public.index', $profile))->assertNotFound();
        $this->post(route('booking.public.store', [$profile,$service->slug]), $this->guest())->assertNotFound();
        $this->actingAs($owner)->get(route('bookings.index'))->assertForbidden();
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_unpublished_inactive_and_cross_owner_services_cannot_accept_requests(): void
    {
        [$owner, $profile] = $this->creator();
        [$other, $otherProfile] = $this->creator('other');
        $service = $this->service($owner);
        $this->get(route('booking.public.show', [$otherProfile,$service->slug]))->assertNotFound();
        $service->update(['is_active' => false]);
        $this->get(route('booking.public.show', [$profile,$service->slug]))->assertNotFound();
        $service->update(['is_active' => true]);
        $profile->update(['is_published' => false]);
        $this->post(route('booking.public.store', [$profile,$service->slug]), $this->guest())->assertNotFound();
        $profile->update(['is_published' => true]);
        $owner->update(['is_active' => false]);
        $this->get(route('booking.public.index', $profile))->assertNotFound();
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_guest_request_saves_utc_time_and_only_server_owned_identity_and_price(): void
    {
        [$owner, $profile] = $this->creator();
        $service = $this->service($owner);
        $this->post(route('booking.public.store', [$profile,$service->slug]), $this->guest(['user_id' => 999, 'status' => 'confirmed', 'price' => 0]))
            ->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('booking_confirmation');
        $this->assertDatabaseHas('bookings', ['user_id' => $owner->id, 'booking_service_id' => $service->id, 'starts_at' => '2027-01-04 08:00:00', 'ends_at' => '2027-01-04 08:30:00', 'status' => 'pending', 'price' => 10000]);
        $this->assertDatabaseCount('booking_slot_reservations', 2);
    }

    public function test_overlapping_services_are_blocked_and_cancellation_releases_the_time(): void
    {
        [$owner, $profile] = $this->creator();
        $first = $this->service($owner, ['duration_minutes' => 60]);
        $second = $this->service($owner, ['name' => 'Second service']);
        $this->post(route('booking.public.store', [$profile,$first->slug]), $this->guest())->assertSessionHasNoErrors();
        $this->post(route('booking.public.store', [$profile,$second->slug]), $this->guest(['time' => '09:30']))->assertSessionHasErrors('time');
        $this->assertDatabaseCount('bookings', 1);
        $booking = Booking::firstOrFail();
        $this->actingAs($owner)->patch(route('bookings.status', $booking), ['status' => 'cancelled'])->assertRedirect();
        $this->assertDatabaseCount('booking_slot_reservations', 0);
        $this->post(route('booking.public.store', [$profile,$second->slug]), $this->guest(['time' => '09:30']))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('bookings', 2);
    }

    public function test_schedule_lead_time_and_day_limits_are_enforced_on_post(): void
    {
        [$owner, $profile] = $this->creator();
        $service = $this->service($owner, ['lead_time_minutes' => 120]);
        foreach ([['time'=>'09:00'], ['time'=>'08:45'], ['time'=>'16:45'], ['date'=>'2027-01-09'], ['date'=>'2027-05-04'], ['time'=>'09:07'], ['date'=>'2027-01-03']] as $invalid) {
            $this->post(route('booking.public.store', [$profile,$service->slug]), $this->guest($invalid))->assertSessionHasErrors('time');
        }
        $this->assertDatabaseCount('bookings', 0);
        $this->post(route('booking.public.store', [$profile,$service->slug]), $this->guest(['time'=>'10:00']))->assertSessionHasNoErrors();
    }

    public function test_cancelled_bookings_cannot_be_reactivated_or_completed(): void
    {
        [$owner, $profile] = $this->creator();
        $service = $this->service($owner);
        $this->post(route('booking.public.store', [$profile,$service->slug]), $this->guest());
        $booking = Booking::firstOrFail();
        $this->actingAs($owner)->patch(route('bookings.status',$booking), ['status'=>'completed'])->assertStatus(422);
        $this->patch(route('bookings.status',$booking), ['status'=>'confirmed'])->assertRedirect();
        $this->patch(route('bookings.status',$booking), ['status'=>'completed'])->assertStatus(422);
        $this->patch(route('bookings.status',$booking), ['status'=>'cancelled'])->assertRedirect();
        $this->patch(route('bookings.status',$booking), ['status'=>'confirmed'])->assertStatus(422);
        $this->assertDatabaseHas('bookings',['id'=>$booking->id,'status'=>'cancelled']);
    }

    public function test_confirmed_sessions_can_be_completed_after_their_scheduled_end(): void
    {
        [$owner, $profile] = $this->creator();
        $service = $this->service($owner);
        $this->post(route('booking.public.store', [$profile,$service->slug]), $this->guest());
        $booking = Booking::firstOrFail();
        $this->actingAs($owner)->patch(route('bookings.status',$booking), ['status'=>'confirmed'])->assertRedirect();
        $this->travelTo(now('UTC')->setTime(9,0));
        $this->patch(route('bookings.status',$booking), ['status'=>'completed'])->assertRedirect();
        $this->assertDatabaseHas('bookings',['id'=>$booking->id,'status'=>'completed']);
    }

    public function test_invalid_service_schedule_is_rejected_without_changes(): void
    {
        [$owner] = $this->creator();
        $service = $this->service($owner);
        $payload = $service->only(['name','duration_minutes','timezone','weekdays','start_time','end_time','lead_time_minutes']);
        foreach ([['start_time'=>'09:07'], ['end_time'=>'08:00'], ['duration_minutes'=>240,'end_time'=>'10:00'], ['timezone'=>'Not/AZone'], ['weekdays'=>[]]] as $invalid) {
            $this->actingAs($owner)->patch(route('booking-services.update',$service), array_replace($payload,$invalid))->assertSessionHasErrors();
        }
        $this->assertSame('09:00',$service->fresh()->start_time);
    }

    public function test_public_pages_never_show_existing_guest_details_or_notes(): void
    {
        [$owner, $profile] = $this->creator();
        $service = $this->service($owner);
        $this->post(route('booking.public.store', [$profile,$service->slug]), $this->guest());
        $this->flushSession();
        $this->get(route('booking.public.show', [$profile,$service->slug,'date'=>'2027-01-04']))->assertOk()
            ->assertSee('Choose a date')->assertDontSee('visitor@example.test')->assertDontSee('Visitor Name')->assertDontSee('My project is private.')->assertDontSee('value="09:00"',false);
        $this->get(route('booking.public.index',$profile))->assertOk()->assertSee('Discovery call')->assertDontSee('visitor@example.test');
    }

    public function test_spring_forward_nonexistent_wall_clock_times_are_not_offered(): void
    {
        [$owner] = $this->creator();
        $this->travelTo(now('UTC')->setDate(2027,3,13)->setTime(0,0));
        $service = $this->service($owner,['timezone'=>'America/New_York','weekdays'=>[0],'start_time'=>'01:00','end_time'=>'04:00','duration_minutes'=>30,'lead_time_minutes'=>0]);
        $availability = app(BookingAvailability::class);
        $this->assertNull($availability->localTime('2027-03-14','02:15','America/New_York'));
        $slots = $availability->slots($service,'2027-03-14');
        $this->assertNotContains('02:00',$slots);
        $this->assertNotContains('02:30',$slots);
        $this->assertContains('03:00',$slots);
    }

    public function test_unique_slot_constraint_rejects_conflicting_reservation_atomically(): void
    {
        [$owner,$profile] = $this->creator();
        $service = $this->service($owner);
        $this->post(route('booking.public.store',[$profile,$service->slug]),$this->guest());
        $booking = Booking::firstOrFail();
        try {
            DB::transaction(fn () => DB::table('booking_slot_reservations')->insert(['booking_id'=>$booking->id,'user_id'=>$owner->id,'starts_at'=>'2027-01-04 08:00:00']));
            $this->fail('The database accepted a duplicate owner time slot.');
        } catch (QueryException $exception) {
            $this->assertContains((string)$exception->getCode(),['23000','23505']);
        }
        $this->assertDatabaseCount('booking_slot_reservations',2);
    }

    public function test_plan_revocation_between_view_and_submit_blocks_new_requests(): void
    {
        [$owner,$profile] = $this->creator();
        $service = $this->service($owner);
        $this->get(route('booking.public.show',[$profile,$service->slug]))->assertOk();
        $owner->planRecord->update(['features'=>['link_pages'=>true,'bookings'=>false]]);
        $this->post(route('booking.public.store',[$profile,$service->slug]),$this->guest())->assertNotFound();
        $this->assertDatabaseCount('bookings',0);
    }
}
