<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MarketingTest extends TestCase
{
    use RefreshDatabase;

    public function test_marketing_pages_render_for_guests(): void
    {
        foreach (['home','product','templates','pricing','contactless','contact'] as $route) {
            $this->get(route($route))->assertOk();
        }
    }

    public function test_signed_in_users_see_their_name_and_dashboard_link(): void
    {
        $user = User::factory()->create(['name' => 'Ada Nwosu']);
        $this->actingAs($user)->get(route('home'))
            ->assertOk()
            ->assertSee('Open Ada’s dashboard')
            ->assertSee(route('dashboard'));
    }

    public function test_guest_can_create_contact_request(): void
    {
        $this->post(route('contact.store'), [
            'name' => 'Ada Nwosu',
            'email' => 'ada@example.com',
            'category' => 'sales',
            'subject' => 'Studio plan for our team',
            'description' => 'We would like to understand the Studio plan for our creative team.',
        ])->assertSessionHasNoErrors()->assertSessionHas('status');

        $this->assertDatabaseHas('support_tickets', [
            'email' => 'ada@example.com',
            'category' => 'sales',
            'status' => 'open',
        ]);
    }
}
