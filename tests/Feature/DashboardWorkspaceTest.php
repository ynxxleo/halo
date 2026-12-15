<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private function workspaceUser(array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        Profile::create([
            'user_id' => $user->id,
            'display_name' => $user->name,
            'slug' => 'workspace-user-'.$user->id,
        ]);

        return $user;
    }

    public function test_dashboard_restores_only_the_owners_twelve_latest_messages_in_conversation_order(): void
    {
        $user = $this->workspaceUser();
        $otherUser = $this->workspaceUser();
        $messages = collect();

        for ($number = 1; $number <= 14; $number++) {
            $messages->push($user->haloAssistantMessages()->create([
                'role' => $number % 2 ? 'user' : 'assistant',
                'content' => sprintf('Owned conversation message %02d.', $number),
            ]));
        }

        $otherUser->haloAssistantMessages()->create([
            'role' => 'assistant',
            'content' => 'Private reply belonging to another account.',
        ]);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk()
            ->assertViewHas('canUseAI', true)
            ->assertViewHas('aiMessages', fn ($history) => $history->pluck('id')->all() === $messages->slice(2)->pluck('id')->all())
            ->assertSeeInOrder($messages->slice(2)->pluck('content')->all())
            ->assertDontSee('Owned conversation message 01.')
            ->assertDontSee('Owned conversation message 02.')
            ->assertDontSee('Private reply belonging to another account.')
            ->assertSee('data-account-ai-form', false)
            ->assertSee('name="halo-ai-endpoint"', false)
            ->assertSee(route('halo-ai.message'), false);
    }

    public function test_dashboard_escapes_user_messages_and_sanitizes_assistant_markdown(): void
    {
        $user = $this->workspaceUser();
        $user->haloAssistantMessages()->create([
            'role' => 'user',
            'content' => '<b>Keep this user text literal</b>',
        ]);
        $user->haloAssistantMessages()->create([
            'role' => 'assistant',
            'content' => '**Helpful answer** [Unsafe link](javascript:alert(1)) <script>unsafe-script-marker</script> <img src="x" onerror="unsafe-image-marker">',
        ]);

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('&lt;b&gt;Keep this user text literal&lt;/b&gt;', false)
            ->assertDontSee('<b>Keep this user text literal</b>', false)
            ->assertSee('<strong>Helpful answer</strong>', false)
            ->assertDontSee('href="javascript:', false)
            ->assertDontSee('<script>unsafe-script-marker</script>', false)
            ->assertDontSee('onerror="unsafe-image-marker"', false);
    }

    public function test_plan_without_ai_hides_conversation_and_composer_and_keeps_message_endpoint_protected(): void
    {
        $plan = Plan::create([
            'name' => 'Workspace without AI',
            'slug' => 'workspace-without-ai',
            'price' => 0,
            'billing_interval' => 'forever',
            'features' => ['link_pages' => true, 'halo_ai' => false],
            'is_active' => true,
        ]);
        $user = $this->workspaceUser(['plan' => $plan->slug, 'plan_id' => $plan->id]);
        $user->haloAssistantMessages()->create([
            'role' => 'assistant',
            'content' => 'Historical assistant reply must remain hidden on this plan.',
        ]);

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('canUseAI', false)
            ->assertViewHas('aiMessages', fn ($history) => $history->isEmpty())
            ->assertSee('Explore AI plans')
            ->assertDontSee('Historical assistant reply must remain hidden on this plan.')
            ->assertDontSee('data-account-ai-form', false)
            ->assertDontSee('name="halo-ai-endpoint"', false);

        $this->postJson(route('halo-ai.message'), ['content' => 'Summarize my account'])
            ->assertForbidden();

        $this->assertDatabaseCount('halo_assistant_messages', 1);
    }
}
