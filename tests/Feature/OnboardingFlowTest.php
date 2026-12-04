<?php

namespace Tests\Feature;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OnboardingFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_saved_ai_answers_appear_in_review_published_and_public_pages(): void
    {
        $user=User::factory()->create(['name'=>'Initial Name']);
        Profile::create(['user_id'=>$user->id,'display_name'=>'Initial Name','slug'=>'initial-name']);
        $answers=[
            'Kemi Studio',
            'I design useful brands for growing African companies.',
            'See my portfolio and book a consultation.',
            "Portfolio | kemi.example/work\nBook a consultation | https://cal.example/kemi",
            'bold digital',
            'kemi-studio',
            'instagram.com/kemi, https://x.com/kemi',
        ];

        foreach($answers as $step=>$content){
            $response=$this->actingAs($user)->postJson(route('onboarding.message'),compact('content','step'));
            $response->assertOk();
            if($step===6)$response->assertJson(['complete'=>true,'redirect'=>route('review')]);
        }

        $this->actingAs($user)->get(route('review'))
            ->assertOk()
            ->assertSee('Kemi Studio')
            ->assertSee('Publish my MyGee')
            ->assertSee('Portfolio')
            ->assertSee('Book a consultation')
            ->assertSee('kemi.example')
            ->assertSee('cal.example');
        $this->assertSame('https://instagram.com/kemi',$user->profile->fresh()->socials['instagram']);

        $this->actingAs($user)->post(route('profile.publish'))->assertRedirect(route('published'));
        $this->actingAs($user)->get(route('published'))
            ->assertOk()
            ->assertSee(route('profile.show','kemi-studio'));

        $this->get(route('profile.show','kemi-studio'))
            ->assertOk()
            ->assertSee('Kemi Studio')
            ->assertSee('kemi.example')
            ->assertSee('cal.example');
    }

    public function test_revisiting_onboarding_resumes_saved_progress(): void
    {
        $user=User::factory()->create();
        Profile::create(['user_id'=>$user->id,'display_name'=>$user->name,'slug'=>'resume-test']);
        $this->actingAs($user)->postJson(route('onboarding.message'),['content'=>'Resume Studio','step'=>0])->assertOk();
        $this->actingAs($user)->get(route('onboarding'))
            ->assertOk()
            ->assertSee('Build your public page.')
            ->assertSee('Link name 1')
            ->assertSee('Resume Studio');
    }

    public function test_authenticated_user_can_log_out(): void
    {
        $user=User::factory()->create();
        $this->actingAs($user)->post(route('logout'))->assertRedirect(route('home'));
        $this->assertGuest();
    }
}
