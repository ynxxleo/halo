<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\SalesAssistant\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SalesAssistantLanguageSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['sales_assistant.enabled' => true, 'sales_assistant.simulator' => true]);
        Queue::fake();
    }

    private function merchant(): User
    {
        return User::factory()->create(['plan' => 'studio', 'plan_id' => Plan::where('slug', 'studio')->value('id')]);
    }

    private function payload(array $overrides = []): array
    {
        return array_replace([
            'name' => 'MyGee', 'tone' => 'luxury', 'response_length' => 'short',
            'instructions' => 'Keep our boutique voice calm and welcoming.',
            'greeting' => 'Welcome to our boutique.', 'resume_minutes' => 0,
            'enabled' => 1, 'emojis' => 0, 'voice_enabled' => 0, 'images_enabled' => 0,
            'auto_orders' => 1, 'auto_payments' => 1, 'pickup_enabled' => 0,
        ], $overrides);
    }

    private function languageSelect(string $html): \DOMElement
    {
        $document = new \DOMDocument;
        @$document->loadHTML($html);
        $select = (new \DOMXPath($document))->query('//select[@id="assistant-language"]')->item(0);
        $this->assertInstanceOf(\DOMElement::class, $select);

        return $select;
    }

    private function selectedLanguage(string $html): string
    {
        foreach ($this->languageSelect($html)->getElementsByTagName('option') as $option) {
            if ($option->hasAttribute('selected')) {
                return $option->getAttribute('value');
            }
        }

        $this->fail('A language option must be selected.');
    }

    public function test_new_business_defaults_to_english_in_storage_model_and_dashboard(): void
    {
        $this->assertSame('en', (new Settings)->language_preference);
        $user = $this->merchant();
        $response = $this->actingAs($user)->get('/whatsapp-ai?section=settings')->assertOk();
        $this->assertDatabaseHas('sales_settings', ['user_id' => $user->id, 'language_preference' => 'en']);
        $this->assertSame('en', $this->selectedLanguage($response->getContent()));

        $other = $this->merchant();
        DB::table('sales_settings')->insert(['user_id' => $other->id]);
        $this->assertSame('en', Settings::where('user_id', $other->id)->value('language_preference'));
    }

    public function test_each_language_can_be_saved_without_changing_personality_or_capabilities(): void
    {
        $user = $this->merchant();
        $this->actingAs($user);

        foreach (['en', 'pcm', 'auto'] as $language) {
            $this->post('/whatsapp-ai/settings', $this->payload(['language_preference' => $language]))
                ->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('status', 'Assistant settings saved.');
            $settings = Settings::where('user_id', $user->id)->firstOrFail();
            $this->assertSame($language, $settings->language_preference);
            $this->assertSame('luxury', $settings->tone);
            $this->assertSame('Keep our boutique voice calm and welcoming.', $settings->instructions);
            $this->assertSame('Welcome to our boutique.', $settings->greeting);
            $this->assertTrue($settings->auto_orders);
            $this->assertTrue($settings->auto_payments);
            $this->assertFalse($settings->voice_enabled);
            $response = $this->get('/whatsapp-ai?section=settings')->assertOk();
            $this->assertSame($language, $this->selectedLanguage($response->getContent()));
        }
    }

    public function test_language_is_isolated_to_authenticated_business_and_identity_fields_are_ignored(): void
    {
        $owner = $this->merchant();
        $other = $this->merchant();
        $otherSettings = Settings::create(['user_id' => $other->id, 'language_preference' => 'pcm', 'tone' => 'professional']);

        $this->actingAs($owner)->post('/whatsapp-ai/settings', $this->payload([
            'language_preference' => 'auto', 'user_id' => $other->id,
            'id' => $otherSettings->id, 'suspended' => 1,
        ]))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseCount('sales_settings', 2);
        $this->assertDatabaseHas('sales_settings', ['user_id' => $owner->id, 'language_preference' => 'auto', 'suspended' => false]);
        $this->assertSame('pcm', $otherSettings->fresh()->language_preference);
        $this->assertSame('professional', $otherSettings->fresh()->tone);
    }

    public function test_legacy_settings_requests_keep_saved_language_and_new_requests_default_to_english(): void
    {
        $owner = $this->merchant();
        Settings::create(['user_id' => $owner->id, 'language_preference' => 'pcm']);
        $this->actingAs($owner)->post('/whatsapp-ai/settings', $this->payload())
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('sales_settings', ['user_id' => $owner->id, 'language_preference' => 'pcm']);

        $other = $this->merchant();
        $this->actingAs($other)->post('/whatsapp-ai/settings', $this->payload())
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('sales_settings', ['user_id' => $other->id, 'language_preference' => 'en']);
    }

    public function test_unsupported_empty_and_non_string_languages_are_rejected_without_saving(): void
    {
        $owner = $this->merchant();
        Settings::create(['user_id' => $owner->id, 'language_preference' => 'pcm', 'name' => 'Existing assistant']);
        $this->actingAs($owner);

        foreach (['fr', 'EN', '', null, ['en']] as $invalid) {
            $this->from('/whatsapp-ai?section=settings')->post('/whatsapp-ai/settings', $this->payload(['language_preference' => $invalid]))
                ->assertRedirect('/whatsapp-ai?section=settings')->assertSessionHasErrors('language_preference');
            $this->assertDatabaseHas('sales_settings', ['user_id' => $owner->id, 'language_preference' => 'pcm', 'name' => 'Existing assistant']);
        }
    }

    public function test_dashboard_has_exact_language_labels_and_preserves_choice_after_validation_error(): void
    {
        $owner = $this->merchant();
        Settings::create(['user_id' => $owner->id, 'language_preference' => 'en']);
        $this->actingAs($owner)->from('/whatsapp-ai?section=settings')
            ->post('/whatsapp-ai/settings', $this->payload(['name' => '', 'language_preference' => 'auto']))
            ->assertRedirect('/whatsapp-ai?section=settings')->assertSessionHasErrors('name');
        $response = $this->get('/whatsapp-ai?section=settings')->assertOk();
        $select = $this->languageSelect($response->getContent());
        $options = [];
        foreach ($select->getElementsByTagName('option') as $option) {
            $options[$option->getAttribute('value')] = trim($option->textContent);
        }
        $this->assertSame(['en' => 'English', 'pcm' => 'Nigerian Pidgin', 'auto' => 'Automatic language detection'], $options);
        $this->assertSame('auto', $this->selectedLanguage($response->getContent()));
        $this->assertSame('language_preference', $select->getAttribute('name'));
        $this->assertDatabaseHas('sales_settings', ['user_id' => $owner->id, 'language_preference' => 'en']);
    }

    public function test_language_validation_error_is_accessibly_associated_with_select(): void
    {
        $owner = $this->merchant();
        $this->actingAs($owner)->from('/whatsapp-ai?section=settings')
            ->post('/whatsapp-ai/settings', $this->payload(['language_preference' => 'unsupported']))
            ->assertSessionHasErrors('language_preference');
        $response = $this->get('/whatsapp-ai?section=settings')->assertOk();
        $select = $this->languageSelect($response->getContent());
        $this->assertSame('true', $select->getAttribute('aria-invalid'));
        $this->assertStringContainsString('assistant-language-error', $select->getAttribute('aria-describedby'));
        $response->assertSee('id="assistant-language-error"', false)->assertSee('role="alert"', false);
    }

    public function test_upgrade_preserves_legacy_pidgin_choice_without_changing_other_businesses_or_tone(): void
    {
        $migration = require database_path('migrations/2026_12_30_000001_add_language_preference_to_sales_settings.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('sales_settings', 'language_preference'));
        $legacy = $this->merchant();
        $english = $this->merchant();
        DB::table('sales_settings')->insert([
            ['user_id' => $legacy->id, 'tone' => 'pidgin', 'instructions' => 'Warm and reassuring.'],
            ['user_id' => $english->id, 'tone' => 'professional', 'instructions' => 'Precise and formal.'],
        ]);
        $migration->up();

        $this->assertDatabaseHas('sales_settings', ['user_id' => $legacy->id, 'language_preference' => 'pcm', 'tone' => 'pidgin', 'instructions' => 'Warm and reassuring.']);
        $this->assertDatabaseHas('sales_settings', ['user_id' => $english->id, 'language_preference' => 'en', 'tone' => 'professional', 'instructions' => 'Precise and formal.']);
        $newBusiness = $this->merchant();
        $newSettings = Settings::create(['user_id' => $newBusiness->id, 'tone' => 'pidgin']);
        $this->assertSame('en', $newSettings->fresh()->language_preference);
        $this->actingAs($legacy)->get('/whatsapp-ai?section=settings')->assertOk()
            ->assertSee('Nigerian Pidgin (legacy tone)');
    }
}
