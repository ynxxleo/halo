<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Profile;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class OnboardingSocialProfilesTest extends TestCase
{
    use RefreshDatabase;

    private const HANDLES = [
        'instagram' => '@ada.studio',
        'x' => '@ada_studio',
        'tiktok' => '@ada.studio',
        'linkedin' => 'ada-studio',
        'youtube' => '@ada-studio',
        'facebook' => 'ada.studio',
    ];

    private const URLS = [
        'instagram' => 'https://instagram.com/ada.studio',
        'x' => 'https://x.com/ada_studio',
        'tiktok' => 'https://www.tiktok.com/@ada.studio',
        'linkedin' => 'https://www.linkedin.com/in/ada-studio',
        'youtube' => 'https://www.youtube.com/@ada-studio',
        'facebook' => 'https://www.facebook.com/ada.studio',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Http::preventStrayRequests();
    }

    private function member(array $socials = []): User
    {
        $user = User::factory()->create([
            'plan' => 'free',
            'plan_id' => Plan::where('slug', 'free')->firstOrFail()->id,
            'plan_selected_at' => now(),
            'profile_setup_at' => null,
            'onboarding_completed_at' => null,
            'onboarding_business_mode' => null,
            'whatsapp_phone' => '+2348012345678',
        ]);
        Profile::create([
            'user_id' => $user->id,
            'display_name' => 'Ada Studio',
            'slug' => 'social-onboarding-'.$user->id,
            'socials' => $socials,
        ]);

        return $user;
    }

    private function pageData(User $user, array $extra = []): array
    {
        return array_replace([
            'display_name' => 'Ada Studio',
            'bio' => 'Thoughtful ideas and useful designs.',
            'slug' => $user->profile->slug,
            'theme' => 'editorial-aura',
            'links' => [],
        ], $extra);
    }

    private function xpath(string $html): DOMXPath
    {
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new DOMXPath($document);
    }

    public function test_all_social_fields_are_visible_before_regular_link_fields(): void
    {
        $user = $this->member();
        $response = $this->actingAs($user)->get(route('onboarding'))->assertOk();
        $html = $response->getContent();
        $xpath = $this->xpath($html);

        foreach (array_keys(self::HANDLES) as $platform) {
            $fields = $xpath->query('//input[@name="socials['.$platform.']"]');
            $this->assertCount(1, $fields);
            $field = $fields->item(0);
            $this->assertSame('text', $field->getAttribute('type'));
            $this->assertCount(0, $xpath->query('ancestor::details|ancestor::*[@hidden]', $field));
            $labels = $xpath->query('//label[@for="'.$field->getAttribute('id').'"]');
            $this->assertCount(1, $labels);
            $this->assertCount(1, $xpath->query('.//*[local-name()="svg" and @aria-hidden="true"]/*[local-name()="path" and string-length(@d)>0]', $labels->item(0)));
            $this->assertLessThan(strpos($html, 'name="links[0][title]"'), strpos($html, 'name="socials['.$platform.']"'));
        }
    }

    public function test_native_profile_submission_accepts_handles_for_all_six_platforms(): void
    {
        $user = $this->member();
        $this->actingAs($user)->post(route('onboarding.setup'), $this->pageData($user, ['socials' => self::HANDLES]))
            ->assertSessionHasNoErrors()->assertRedirect(route('onboarding.business'));

        $this->assertSame(self::URLS, $user->profile->fresh()->socials);
        $this->assertNotNull($user->fresh()->profile_setup_at);
        $this->assertSame('+2348012345678', $user->fresh()->whatsapp_phone);
        $this->assertSame('free', $user->fresh()->plan);
        $this->assertDatabaseCount('plan_subscriptions', 0);
        Http::assertNothingSent();
    }

    public function test_native_profile_submission_accepts_bare_domains_and_full_http_urls(): void
    {
        $user = $this->member();
        $socials = [
            'instagram' => 'instagram.com/ada.studio',
            'x' => 'https://twitter.com/ada_studio',
            'tiktok' => 'www.tiktok.com/@ada.studio',
            'linkedin' => 'linkedin.com/company/ada-studio',
            'youtube' => 'https://www.youtube.com/channel/UCExample123',
            'facebook' => 'http://www.facebook.com/ada.studio',
        ];
        $this->actingAs($user)->post(route('onboarding.setup'), $this->pageData($user, ['socials' => $socials]))
            ->assertSessionHasNoErrors()->assertRedirect(route('onboarding.business'));

        $this->assertSame([
            'instagram' => 'https://instagram.com/ada.studio',
            'x' => 'https://twitter.com/ada_studio',
            'tiktok' => 'https://www.tiktok.com/@ada.studio',
            'linkedin' => 'https://linkedin.com/company/ada-studio',
            'youtube' => 'https://www.youtube.com/channel/UCExample123',
            'facebook' => 'http://www.facebook.com/ada.studio',
        ], $user->profile->fresh()->socials);
    }

    public function test_linkedin_and_youtube_account_paths_are_not_mistaken_for_handles(): void
    {
        $user = $this->member();
        foreach ([
            ['company/ada-studio', 'channel/UCExample123'],
            ['school/ada-academy', 'c/AdaStudio'],
            ['showcase/ada-designs', 'user/AdaStudio'],
            ['in/ada-studio', '@ada-studio'],
        ] as [$linkedin, $youtube]) {
            $this->actingAs($user)->post(route('onboarding.setup'), $this->pageData($user, [
                'socials' => ['linkedin' => $linkedin, 'youtube' => $youtube],
            ]))->assertSessionHasNoErrors();

            $socials = $user->profile->fresh()->socials;
            $this->assertSame('https://www.linkedin.com/'.$linkedin, $socials['linkedin']);
            $this->assertSame('https://www.youtube.com/'.$youtube, $socials['youtube']);
        }
    }

    public function test_invalid_social_values_do_not_advance_or_overwrite_saved_profiles(): void
    {
        $saved = ['instagram' => 'https://instagram.com/keep-me'];
        $user = $this->member($saved);
        foreach (['javascript:alert(1)', 'data:text/html,hello', 'ftp://instagram.com/ada', 'ada studio', 'instagram.com.evil.example/ada', '<script>alert(1)</script>', ['nested' => 'value'], 42, true] as $value) {
            $this->actingAs($user)->post(route('onboarding.setup'), $this->pageData($user, ['socials' => ['instagram' => $value]]))
                ->assertSessionHasErrors('socials.instagram');
            $this->get(route('onboarding'))->assertOk();
            $this->assertSame($saved, $user->profile->fresh()->socials);
            $this->assertNull($user->fresh()->profile_setup_at);
        }
    }

    public function test_unknown_platforms_and_non_array_social_payloads_are_rejected(): void
    {
        $user = $this->member();
        foreach ([['unlisted' => 'https://example.com/ada'], 'https://instagram.com/ada', 42] as $value) {
            $this->actingAs($user)->post(route('onboarding.setup'), $this->pageData($user, ['socials' => $value]))
                ->assertSessionHasErrors('socials');
            $this->get(route('onboarding'))->assertOk();
            $this->assertEmpty($user->profile->fresh()->socials);
            $this->assertNull($user->fresh()->profile_setup_at);
        }
    }

    public function test_omitted_socials_are_preserved_and_only_explicit_blank_values_are_removed(): void
    {
        $user = $this->member([
            'instagram' => 'https://instagram.com/old-ada',
            'x' => 'https://x.com/keep_ada',
            'mastodon' => 'https://social.example/@ada',
        ]);
        $this->actingAs($user)->post(route('onboarding.setup'), $this->pageData($user, [
            'socials' => ['instagram' => '', 'youtube' => '@ada-studio'],
        ]))->assertSessionHasNoErrors();

        $expected = [
            'x' => 'https://x.com/keep_ada',
            'mastodon' => 'https://social.example/@ada',
            'youtube' => 'https://www.youtube.com/@ada-studio',
        ];
        $this->assertSame($expected, $user->profile->fresh()->socials);
        $this->post(route('onboarding.setup'), $this->pageData($user))->assertSessionHasNoErrors();
        $this->assertSame($expected, $user->profile->fresh()->socials);
        $this->post(route('onboarding.setup'), $this->pageData($user, ['socials' => []]))->assertSessionHasNoErrors();
        $this->assertSame($expected, $user->profile->fresh()->socials);
    }

    public function test_invalid_social_input_remains_visible_and_escaped_after_validation(): void
    {
        $user = $this->member();
        $invalid = '<img src=x onerror="social-injection">';
        $this->actingAs($user)->from(route('onboarding'))->post(route('onboarding.setup'), $this->pageData($user, [
            'socials' => ['instagram' => $invalid],
        ]))->assertRedirect(route('onboarding'))->assertSessionHasErrors('socials.instagram');

        $response = $this->get(route('onboarding'))->assertOk()
            ->assertSee(e($invalid), false)->assertDontSee($invalid, false);
        $xpath = $this->xpath($response->getContent());
        $field = $xpath->query('//input[@name="socials[instagram]"]')->item(0);
        $this->assertSame($invalid, $field->getAttribute('value'));
        $this->assertCount(0, $xpath->query('ancestor::details|ancestor::*[@hidden]', $field));
    }

    public function test_saved_social_profiles_appear_as_public_icons_after_publishing(): void
    {
        $user = $this->member();
        $this->actingAs($user)->post(route('onboarding.setup'), $this->pageData($user, ['socials' => self::HANDLES]))
            ->assertSessionHasNoErrors();
        $this->post(route('onboarding.business.save'), ['mode' => 'skip'])->assertRedirect(route('review'));
        $this->post(route('profile.publish'))->assertRedirect(route('published'));
        $this->post(route('logout'))->assertRedirect(route('home'));

        $response = $this->get(route('profile.show', $user->profile->slug))->assertOk();
        $xpath = $this->xpath($response->getContent());
        $this->assertCount(6, $xpath->query('//*[contains(concat(" ",normalize-space(@class)," ")," profile-socials ")]/a'));
        foreach (self::URLS as $platform => $url) {
            $label = $platform === 'x' ? 'X / Twitter' : ucfirst($platform);
            $links = $xpath->query('//a[@href="'.$url.'" and @aria-label="'.$label.'" and @rel="noopener noreferrer"]');
            $this->assertCount(1, $links);
            $this->assertCount(1, $xpath->query('.//*[local-name()="svg" and @aria-hidden="true"]/*[local-name()="path" and string-length(@d)>0]', $links->item(0)));
        }
    }

    public function test_legacy_stored_handles_render_as_public_icon_links_without_rewriting_saved_socials(): void
    {
        // Legacy rows may contain handles directly instead of onboarding-normalized URLs.
        $user = $this->member(self::HANDLES);
        $user->profile->update(['is_published' => true]);
        $saved = $user->profile->fresh()->getRawOriginal('socials');

        $response = $this->get(route('profile.show', $user->profile->slug))->assertOk();
        $xpath = $this->xpath($response->getContent());
        $links = $xpath->query('//*[contains(concat(" ",normalize-space(@class)," ")," profile-socials ")]/a');
        $this->assertCount(6, $links);
        foreach (array_values(self::URLS) as $index => $url) {
            $link = $links->item($index);
            $platform = array_keys(self::URLS)[$index];
            $label = $platform === 'x' ? 'X / Twitter' : ucfirst($platform);
            $this->assertSame($url, $link->getAttribute('href'));
            $this->assertSame($label, $link->getAttribute('aria-label'));
            $this->assertSame($label, $link->getAttribute('title'));
            $this->assertSame('_blank', $link->getAttribute('target'));
            $this->assertSame('noopener noreferrer', $link->getAttribute('rel'));
            $this->assertCount(1, $xpath->query('.//*[local-name()="svg" and @aria-hidden="true"]/*[local-name()="path" and string-length(@d)>0]', $link));
        }
        $this->assertSame($saved, $user->profile->fresh()->getRawOriginal('socials'));
        $this->assertSame(self::HANDLES, $user->profile->fresh()->socials);
        Http::assertNothingSent();
    }

    public function test_stored_bare_domains_and_existing_http_urls_keep_their_order_and_valid_destinations(): void
    {
        $socials = [
            'youtube' => 'youtube.com/@ada-studio',
            'instagram' => 'instagram.com/ada.studio',
            'facebook' => 'http://www.facebook.com/ada.studio?ref=mygee&source=profile',
            'linkedin' => 'linkedin.com/company/ada-studio',
        ];
        $user = $this->member($socials);
        $user->profile->update(['is_published' => true]);
        $saved = $user->profile->fresh()->getRawOriginal('socials');

        $response = $this->get(route('profile.show', $user->profile->slug))->assertOk();
        $xpath = $this->xpath($response->getContent());
        $links = $xpath->query('//*[contains(concat(" ",normalize-space(@class)," ")," profile-socials ")]/a');
        $this->assertCount(4, $links);
        foreach ([
            'https://youtube.com/@ada-studio',
            'https://instagram.com/ada.studio',
            'http://www.facebook.com/ada.studio?ref=mygee&source=profile',
            'https://linkedin.com/company/ada-studio',
        ] as $index => $url) $this->assertSame($url, $links->item($index)->getAttribute('href'));

        $this->assertSame($saved, $user->profile->fresh()->getRawOriginal('socials'));
        $this->assertSame($socials, $user->profile->fresh()->socials);
        Http::assertNothingSent();
    }

    public function test_invalid_or_unsupported_stored_social_values_are_not_rendered_as_links(): void
    {
        $socials = [
            'instagram' => ['nested' => 'array-social-marker'],
            'x' => 'javascript:alert(1)',
            'tiktok' => true,
            'linkedin' => 'ftp://linkedin.com/in/ada',
            'youtube' => 'data:text/html,unsafe-social-marker',
            'facebook' => '@',
            'unsupported' => 'https://example.test/unsupported-social-marker',
        ];
        $user = $this->member($socials);
        $user->profile->update(['is_published' => true]);
        $saved = $user->profile->fresh()->getRawOriginal('socials');

        $response = $this->get(route('profile.show', $user->profile->slug))->assertOk()
            ->assertDontSee('array-social-marker')->assertDontSee('javascript:alert(1)', false)
            ->assertDontSee('unsafe-social-marker')->assertDontSee('unsupported-social-marker');
        $xpath = $this->xpath($response->getContent());
        $this->assertCount(0, $xpath->query('//*[contains(concat(" ",normalize-space(@class)," ")," profile-socials ")]'));
        $this->assertSame($saved, $user->profile->fresh()->getRawOriginal('socials'));
        $this->assertSame($socials, $user->profile->fresh()->socials);
        Http::assertNothingSent();
    }
}
