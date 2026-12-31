<?php

namespace Tests\Feature;

use App\Models\HaloAssistantAction;
use App\Models\HaloAssistantMessage;
use App\Models\Order;
use App\Models\Plan;
use App\Models\Profile;
use App\Models\SalesAssistant\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AccountAssistantLanguageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.openai.key' => null, 'services.openai.model' => 'existing-fixture-model']);
        Http::preventStrayRequests();
    }

    private function owner(bool $entitled = true): User
    {
        $plan = Plan::create([
            'name' => 'Language fixture', 'slug' => 'language-fixture-'.Plan::count(), 'price' => 1000,
            'billing_interval' => 'month', 'is_active' => true,
            'features' => ['halo_ai' => $entitled, 'commerce' => true, 'bookings' => true, 'link_pages' => true],
        ]);
        $user = User::factory()->create(['name' => 'Leo Fixture', 'plan' => $plan->slug, 'plan_id' => $plan->id]);
        Profile::create(['user_id' => $user->id, 'display_name' => 'Leo', 'slug' => 'language-owner-'.$user->id]);

        return $user;
    }

    private function preference(User $user, string $language): Settings
    {
        return Settings::updateOrCreate(['user_id' => $user->id], ['language_preference' => $language]);
    }

    private function reply(string $message): string
    {
        return $this->postJson(route('halo-ai.message'), ['content' => $message])->assertOk()->json('reply');
    }

    private function lastLocale(User $user): string
    {
        return $user->haloAssistantMessages()->where('role', 'assistant')->latest('id')->firstOrFail()->metadata['language'];
    }

    private function languageSelect(string $html): \DOMElement
    {
        $document = new \DOMDocument;
        @$document->loadHTML($html);
        $select = (new \DOMXPath($document))->query('//form[@action="'.route('halo-ai.language').'"]//select[@name="language_preference"]')->item(0);
        $this->assertInstanceOf(\DOMElement::class, $select, 'The language selector must be visible beside the account assistant.');

        return $select;
    }

    public function test_dashboard_and_full_chat_show_the_shared_language_setting_with_english_default(): void
    {
        $user = $this->owner();
        $this->actingAs($user);
        foreach (['dashboard', 'halo-ai'] as $route) {
            $response = $this->get(route($route))->assertOk()->assertSee('Reply language');
            $select = $this->languageSelect($response->getContent());
            $options = [];
            $selected = null;
            foreach ($select->getElementsByTagName('option') as $option) {
                $options[$option->getAttribute('value')] = trim($option->textContent);
                if ($option->hasAttribute('selected')) $selected = $option->getAttribute('value');
            }
            $this->assertSame(['en' => 'English', 'pcm' => 'Nigerian Pidgin', 'auto' => 'Automatic language detection'], $options);
            $this->assertSame('en', $selected);
        }
        Http::assertNothingSent();
    }

    public function test_each_option_saves_to_only_the_authenticated_business_without_changing_other_settings(): void
    {
        $owner = $this->owner();
        $other = $this->owner();
        $settings = Settings::create(['user_id' => $owner->id, 'tone' => 'luxury', 'instructions' => 'Keep our voice calm.', 'auto_orders' => true]);
        $otherSettings = $this->preference($other, 'pcm');
        $this->actingAs($owner);

        foreach (['en', 'pcm', 'auto'] as $language) {
            $this->postJson(route('halo-ai.language'), [
                'language_preference' => $language, 'user_id' => $other->id,
                'id' => $otherSettings->id, 'tone' => 'casual', 'suspended' => 1,
            ])->assertOk()->assertJsonPath('language_preference', $language);
            $this->assertSame($language, $settings->fresh()->language_preference);
            $this->assertSame('luxury', $settings->fresh()->tone);
            $this->assertSame('Keep our voice calm.', $settings->fresh()->instructions);
            $this->assertTrue($settings->fresh()->auto_orders);
            $this->assertFalse($settings->fresh()->suspended);
            $this->assertSame('pcm', $otherSettings->fresh()->language_preference);
            foreach (['dashboard', 'halo-ai'] as $route) {
                $select = $this->languageSelect($this->get(route($route))->assertOk()->getContent());
                foreach ($select->getElementsByTagName('option') as $option) {
                    if ($option->getAttribute('value') === $language) $this->assertTrue($option->hasAttribute('selected'));
                }
            }
        }
        $this->assertDatabaseCount('sales_settings', 2);
        Http::assertNothingSent();
    }

    public function test_html_save_redirects_back_and_invalid_values_never_replace_the_saved_preference(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner)->from(route('dashboard'))->post(route('halo-ai.language'), ['language_preference' => 'pcm'])
            ->assertRedirect(route('dashboard'))->assertSessionHas('status', 'Reply language saved.');
        foreach (['fr', 'PCM', '', null, ['pcm']] as $invalid) {
            $this->postJson(route('halo-ai.language'), ['language_preference' => $invalid])
                ->assertUnprocessable()->assertJsonValidationErrors('language_preference');
            $this->assertDatabaseHas('sales_settings', ['user_id' => $owner->id, 'language_preference' => 'pcm']);
        }
        $this->postJson(route('halo-ai.language'), [])->assertUnprocessable()->assertJsonValidationErrors('language_preference');
        Http::assertNothingSent();
    }

    public function test_language_setting_requires_authentication_and_the_same_ai_plan_entitlement(): void
    {
        $this->postJson(route('halo-ai.language'), ['language_preference' => 'pcm'])->assertUnauthorized();
        $owner = $this->owner(false);
        $this->actingAs($owner)->postJson(route('halo-ai.language'), ['language_preference' => 'pcm'])->assertForbidden();
        $this->get(route('halo-ai'))->assertForbidden();
        $this->postJson(route('halo-ai.message'), ['content' => 'How far my gee'])->assertForbidden();
        $this->get(route('dashboard'))->assertOk()->assertDontSee('Reply language');
        $this->assertDatabaseMissing('sales_settings', ['user_id' => $owner->id]);
        Http::assertNothingSent();
    }

    public function test_screenshot_greeting_is_understood_without_a_key_and_english_remains_the_default(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner);
        $message = 'How far my gee';
        $reply = $this->reply($message);
        $this->assertStringContainsString('Hello, my gee', $reply);
        $this->assertStringNotContainsString('profile views', $reply);
        $this->assertStringNotContainsString('link clicks', $reply);
        $this->assertSame('en', $this->lastLocale($owner));
        $this->assertDatabaseHas('halo_assistant_messages', ['user_id' => $owner->id, 'role' => 'user', 'content' => $message]);
        Http::assertNothingSent();
    }

    public function test_pidgin_preference_greets_naturally_even_when_the_user_greets_in_english(): void
    {
        $owner = $this->owner();
        $this->preference($owner, 'pcm');
        $this->actingAs($owner);
        $reply = $this->reply('Hello');
        $this->assertStringContainsString('How far, my gee', $reply);
        $this->assertStringContainsString('Wetin you wan work on', $reply);
        $this->assertSame('pcm', $this->lastLocale($owner));
        $this->assertSame(1, preg_match_all('/\bmy gee\b/iu', $reply));
        Http::assertNothingSent();
    }

    public function test_automatic_language_switches_and_short_acknowledgements_keep_the_current_language(): void
    {
        $owner = $this->owner();
        $this->preference($owner, 'auto');
        $this->actingAs($owner);
        $this->assertStringContainsString('Wetin', $this->reply('How far my gee'));
        $this->assertSame('pcm', $this->lastLocale($owner));
        $this->reply('ok');
        $this->assertSame('pcm', $this->lastLocale($owner));
        $this->reply('Please tell me how to improve my page');
        $this->assertSame('en', $this->lastLocale($owner));
        $this->reply('thanks');
        $this->assertSame('en', $this->lastLocale($owner));
        $this->reply('Abeg tell me wetin I fit improve for my page');
        $this->assertSame('pcm', $this->lastLocale($owner));
        Http::assertNothingSent();
    }

    public function test_auto_switches_from_pidgin_to_substantive_english_native_requests(): void
    {
        foreach (['How much did I make last week?', 'Create a product', 'Show recent sales', 'How many orders did I get today?'] as $message) {
            $owner = $this->owner();
            $this->preference($owner, 'auto');
            $this->actingAs($owner);
            $this->reply('How far my gee');
            $this->assertSame('pcm', $this->lastLocale($owner));
            $reply = $this->reply($message);
            $this->assertSame('en', $this->lastLocale($owner), $message);
            $this->assertStringNotContainsString('You never', $reply);
        }
        $policy = app(\App\Services\SalesAssistant\LanguagePolicy::class);
        $this->assertSame('pcm', $policy->forText('auto', 'Abeg show recent sales wey I get', ['Show recent sales']));
        $this->assertSame('pcm', $policy->forText('auto', 'How much?', ['How far my gee']));
        $this->assertSame('pcm', $policy->forText('auto', 'CHECKOUT', ['How far my gee']));
        Http::assertNothingSent();
    }

    public function test_fixed_preferences_reach_the_existing_provider_and_model_without_extra_language_calls(): void
    {
        config(['services.openai.key' => 'fixture-only']);
        Http::fake(['api.openai.com/*' => Http::response(['output_text' => 'Your account details stay accurate, my gee.'])]);
        foreach (['en' => 'Abeg tell me wetin I fit improve for my page', 'pcm' => 'Please tell me how to improve my page'] as $preference => $message) {
            $owner = $this->owner();
            $this->preference($owner, $preference);
            $this->actingAs($owner);
            $this->reply($message);
            $this->assertSame($preference, $this->lastLocale($owner));
        }
        Http::assertSentCount(2);
        $requests = Http::recorded();
        $this->assertStringContainsString('Reply in English, even when', $requests[0][0]['instructions']);
        $this->assertStringContainsString('Reply in natural Nigerian Pidgin, even when', $requests[1][0]['instructions']);
        foreach ($requests as [$request]) {
            $this->assertSame('https://api.openai.com/v1/responses', $request->url());
            $this->assertSame('existing-fixture-model', $request['model']);
            $this->assertStringContainsString('product names, prices, currencies', $request['instructions']);
            $this->assertStringContainsString('Preserve the configured business personality', $request['instructions']);
        }
    }

    public function test_automatic_provider_context_is_owned_bounded_and_adapts_without_translation_requests(): void
    {
        $owner = $this->owner();
        $other = $this->owner();
        $this->preference($owner, 'auto');
        $this->preference($other, 'pcm');
        HaloAssistantMessage::create(['user_id' => $other->id, 'role' => 'user', 'content' => 'OTHER BUSINESS SECRET']);
        HaloAssistantMessage::create(['user_id' => $owner->id, 'role' => 'user', 'content' => 'STALE OWN HISTORY']);
        for ($i = 0; $i < 14; $i++) HaloAssistantMessage::create(['user_id' => $owner->id, 'role' => 'assistant', 'content' => 'Earlier answer '.$i]);
        config(['services.openai.key' => 'fixture-only']);
        Http::fake(['api.openai.com/*' => Http::response(['output_text' => 'A useful answer, my gee.'])]);
        $this->actingAs($owner);
        foreach ([
            ['Abeg tell me wetin I fit improve for my page', 'pcm'],
            ['Please tell me how to improve my page', 'en'],
            ['Abeg tell me wetin I fit improve for my page', 'pcm'],
        ] as [$message, $locale]) {
            $this->reply($message);
            $this->assertSame($locale, $this->lastLocale($owner));
        }
        Http::assertSentCount(3);
        foreach (Http::recorded() as [$request]) {
            $this->assertStringContainsString('Detect the language of the latest substantive customer message', $request['instructions']);
            $this->assertCount(13, $request['input']); // One account snapshot plus the existing 12-message window.
            $input = json_encode($request['input']);
            $this->assertStringNotContainsString('OTHER BUSINESS SECRET', $input);
            $this->assertStringNotContainsString('STALE OWN HISTORY', $input);
        }
    }

    public function test_greeting_during_an_active_draft_does_not_advance_or_replace_product_fields(): void
    {
        $owner = $this->owner();
        $this->preference($owner, 'pcm');
        $draft = HaloAssistantAction::create([
            'user_id' => $owner->id, 'type' => 'product_create', 'status' => 'active', 'step' => 'description',
            'payload' => ['name' => 'Wetin Dey Inside — Creator Edition'],
        ]);
        $this->actingAs($owner);
        $reply = $this->reply('How far my gee');
        $this->assertStringContainsString('How far, my gee', $reply);
        $this->assertSame('description', $draft->fresh()->step);
        $this->assertSame(['name' => 'Wetin Dey Inside — Creator Edition'], $draft->fresh()->payload);
        $description = 'A practical English & Pidgin guide — keep this exact text.';
        $this->reply($description);
        $this->assertSame('type', $draft->fresh()->step);
        $this->assertSame($description, $draft->fresh()->payload['description']);
        $this->assertSame('Wetin Dey Inside — Creator Edition', $draft->fresh()->payload['name']);
        $this->assertDatabaseMissing('products', ['user_id' => $owner->id]);
        Http::assertNothingSent();
    }

    public function test_pidgin_native_facts_and_provider_fallback_preserve_owned_amounts(): void
    {
        $owner = $this->owner();
        $other = $this->owner();
        $this->preference($owner, 'pcm');
        foreach ([[$owner, 31000], [$other, 99000]] as [$seller, $amount]) {
            Order::create(['seller_id' => $seller->id, 'email' => 'buyer@example.test', 'status' => 'completed', 'payment_status' => 'paid', 'fulfillment_status' => 'delivered', 'currency' => 'NGN', 'subtotal' => $amount, 'total' => $amount]);
        }
        $this->actingAs($owner);
        $reply = $this->reply('How much have I made?');
        $this->assertStringContainsString('₦31,000', $reply);
        $this->assertStringNotContainsString('₦99,000', $reply);
        $this->assertStringContainsString('my gee', $reply);
        $this->assertSame('pcm', $this->lastLocale($owner));
        Http::assertNothingSent();

        config(['services.openai.key' => 'fixture-only']);
        Http::fake(['api.openai.com/*' => Http::response(['output' => []])]);
        $reply = $this->reply('Abeg tell me wetin I fit improve for my page');
        $this->assertStringContainsString('I no fit reach my full analysis service', $reply);
        $this->assertStringContainsString('Wetin you wan check', $reply);
        $this->assertSame('pcm', $this->lastLocale($owner));
        Http::assertSentCount(1);
    }

    public function test_pidgin_revenue_and_service_questions_preserve_product_drafts_and_exact_owned_facts(): void
    {
        $owner=$this->owner();$other=$this->owner();$this->preference($owner,'pcm');
        foreach ([[$owner,31000],[$other,99000]] as [$seller,$amount]) Order::create(['seller_id'=>$seller->id,'email'=>'buyer@example.test','status'=>'completed','payment_status'=>'paid','currency'=>'NGN','subtotal'=>$amount,'total'=>$amount]);
        $this->actingAs($owner);$this->reply('I wan create product');
        $draft=$owner->haloAssistantActions()->firstOrFail();
        $reply=$this->reply('Abeg how much I don make for the last 30 days?');
        $this->assertStringContainsString('You don make **₦31,000**',$reply);
        $this->assertStringNotContainsString('99,000',$reply);
        $this->assertSame('name',$draft->fresh()->step);
        $reply=$this->postJson(route('halo-ai.message'),['content'=>'Abeg I wan create booking service'])->assertOk();
        $reply->assertJsonPath('action.url',route('bookings.index').'#new-booking-service');
        $this->assertStringContainsString('I never create or publish',$reply->json('reply'));
        $this->assertSame('name',$draft->fresh()->step);
        Http::assertNothingSent();
    }

    public function test_pidgin_product_flow_keeps_original_fields_and_requires_explicit_confirmation(): void
    {
        $owner=$this->owner();$this->preference($owner,'pcm');$this->actingAs($owner);
        foreach (['I wan create product','Wetin Dey Inside — Original Guide','Keep THIS exact description.','digital','31000','unlimited','skip'] as $text) $this->reply($text);
        $draft=$owner->haloAssistantActions()->firstOrFail();
        $this->assertSame('confirm',$draft->fresh()->step);
        $this->reply('Do not publish this product yet');
        $this->assertDatabaseCount('products',0);
        $reply=$this->reply('publish am');
        $this->assertStringContainsString('don go live',$reply);
        $this->assertStringContainsString('₦31,000',$reply);
        $this->assertDatabaseHas('products',['user_id'=>$owner->id,'name'=>'Wetin Dey Inside — Original Guide','description'=>'Keep THIS exact description.','price'=>31000]);
        Http::assertNothingSent();
    }

    public function test_existing_owner_whatsapp_uses_the_same_preference_and_separate_language_context(): void
    {
        $owner=$this->owner();$phone='2348000009999';$owner->update(['whatsapp_phone'=>$phone]);
        $this->preference($owner,'auto');
        \App\Models\WhatsAppConversation::create(['phone'=>$phone,'user_id'=>$owner->id,'state'=>'active','data'=>[]]);
        config(['services.whatsapp.token'=>'fixture-token','services.whatsapp.phone_number_id'=>'fixture-id','services.whatsapp.graph_version'=>'v25.0','services.whatsapp.app_secret'=>'fixture-secret']);
        Http::fake(['graph.facebook.com/*'=>Http::response(['messages'=>[['id'=>'fixture-send']]])]);
        $send=function(string $text)use($phone){
            $body=json_encode(['entry'=>[['changes'=>[['value'=>['messages'=>[['from'=>$phone,'type'=>'text','text'=>['body'=>$text]]]]]]]]]);
            $this->call('POST','/webhooks/whatsapp',[],[],[],['CONTENT_TYPE'=>'application/json','HTTP_X_HUB_SIGNATURE_256'=>'sha256='.hash_hmac('sha256',$body,'fixture-secret')],$body)->assertOk();
        };
        $send('How far my gee');$send('thanks');
        $requests=Http::recorded();
        $this->assertStringContainsString('How far, my gee',$requests[0][0]['text']['body']);
        $this->assertStringContainsString('Wetin you wan check',$requests[1][0]['text']['body']);
        $this->assertSame('pcm',\App\Models\WhatsAppConversation::where('phone',$phone)->firstOrFail()->data['assistant_language']);
        $send('Could you tell me about my account?');
        $this->assertSame('en',\App\Models\WhatsAppConversation::where('phone',$phone)->firstOrFail()->data['assistant_language']);
        $this->preference($owner,'pcm');config(['services.openai.key'=>'fixture-key']);
        Http::fake(['api.openai.com/*'=>Http::response(['output'=>[['content'=>[['type'=>'output_text','text'=>'Na your account summary be this, my gee.']]]]])]);
        $send('Please summarize my account');
        $api=Http::recorded(fn($request)=>str_contains($request->url(),'api.openai.com'));
        $this->assertCount(1,$api);
        $this->assertSame('existing-fixture-model',$api[0][0]['model']);
        $this->assertStringContainsString('Reply in natural Nigerian Pidgin',$api[0][0]['instructions']);
    }

}
