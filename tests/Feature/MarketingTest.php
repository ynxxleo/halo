<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Profile;
use App\Models\User;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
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

    private function document(TestResponse $response): DOMXPath
    {
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8" ?>'.$response->getContent());
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new DOMXPath($document);
    }

    public function test_public_pages_share_one_footer_and_complete_floating_navigation(): void
    {
        $destinations = ['home', 'product', 'templates', 'pricing', 'contactless', 'contact', 'login'];

        foreach (array_slice($destinations, 0, 6) as $route) {
            $response = $this->get(route($route))->assertOk();
            $document = $this->document($response);
            $this->assertSame(1, $document->query('//body[contains(concat(" ", normalize-space(@class), " "), " mygee-public-workspace ")]')->length, $route);
            $this->assertSame(1, $document->query('//link[contains(@href, "/css/marketing-workspace.css")]')->length, $route);
            $this->assertSame(1, $document->query('//footer[@data-mygee-footer and not(ancestor::template)]')->length, 'Duplicate or missing visible footer on '.$route);
            $navigation = $document->query('//nav[contains(concat(" ", normalize-space(@class), " "), " floating-icon-nav ")]');
            $this->assertSame(1, $navigation->length, $route);
            $links = $document->query('.//a', $navigation->item(0));
            $this->assertSame(count($destinations), $links->length, $route);

            foreach ($destinations as $index => $destination) {
                $link = $links->item($index);
                $expectedUrl = $destination === $route && in_array($route, ['home', 'contactless'], true)
                    ? '#page-top' : route($destination);
                $this->assertSame($expectedUrl, $link->getAttribute('href'), $route.' navigation to '.$destination);
                $this->assertNotSame('', $link->getAttribute('aria-label'), $route.' accessible navigation label');
                $this->assertSame($destination === $route, $link->getAttribute('aria-current') === 'page', $route.' active navigation destination');
            }
            $this->assertSame(1, $document->query('.//a[@aria-current="page"]', $navigation->item(0))->length, $route);
            $this->assertSame(1, $document->query('//*[@id="page-top"]')->length, $route.' back-to-top target');
        }
    }

    public function test_contact_validation_keeps_the_real_form_and_submitted_values(): void
    {
        $submitted = [
            'name' => 'Ada <Studio>', 'email' => 'ada-studio@example.com',
            'category' => 'billing', 'subject' => 'Billing & renewal', 'description' => 'Short note',
        ];
        $this->from(route('contact'))->post(route('contact.store'), $submitted)
            ->assertRedirect(route('contact'))->assertSessionHasErrors('description');
        $error = session('errors')->first('description');
        $response = $this->get(route('contact'))->assertOk()->assertSee($error);
        $document = $this->document($response);
        $forms = $document->query('//form[@action="'.route('contact.store').'"]');
        $this->assertSame(1, $forms->length);
        $form = $forms->item(0);
        $this->assertSame('post', strtolower($form->getAttribute('method')));
        $token = $document->query('.//input[@name="_token"]', $form);
        $this->assertSame(1, $token->length);
        $this->assertNotSame('', $token->item(0)->getAttribute('value'));

        foreach (['name', 'email', 'subject'] as $field) {
            $controls = $document->query('.//input[@name="'.$field.'"]', $form);
            $this->assertSame(1, $controls->length, $field);
            $this->assertSame($submitted[$field], $controls->item(0)->getAttribute('value'));
            $this->assertTrue($controls->item(0)->hasAttribute('required'));
        }
        $this->assertSame(1, $document->query('.//select[@name="category"]/option[@value="billing" and @selected]', $form)->length);
        $message = $document->query('.//textarea[@name="description"]', $form)->item(0);
        $this->assertInstanceOf(DOMElement::class, $message);
        $this->assertSame($submitted['description'], $message->textContent);
        $this->assertSame('20', $message->getAttribute('minlength'));
        $this->assertSame('5000', $message->getAttribute('maxlength'));
        $this->assertTrue($message->hasAttribute('required'));
        $this->assertDatabaseCount('support_tickets', 0);
    }

    public function test_annual_pricing_keeps_saved_prices_explicit_consent_and_authenticated_upgrade_actions(): void
    {
        Http::preventStrayRequests();
        $free = Plan::where('slug', 'free')->firstOrFail();
        $glow = Plan::where('slug', 'glow')->firstOrFail();
        $glow->update(['annual_price' => 155001]);
        $user = User::factory()->create([
            'name' => 'Ada Price', 'plan' => $free->slug, 'plan_id' => $free->id,
            'plan_selected_at' => now(), 'profile_setup_at' => now(),
            'onboarding_business_mode' => 'skip', 'onboarding_completed_at' => now(),
        ]);
        Profile::create(['user_id' => $user->id, 'display_name' => $user->name, 'slug' => 'annual-pricing-member']);

        $response = $this->actingAs($user)->get(route('pricing', ['billing' => 'year']))
            ->assertOk()->assertSee('₦155,001');
        $document = $this->document($response);
        $forms = $document->query('//form[@action="'.route('plans.upgrade', $glow).'"]');
        $this->assertSame(1, $forms->length);
        $form = $forms->item(0);
        $this->assertSame('post', strtolower($form->getAttribute('method')));
        $this->assertSame(1, $document->query('.//input[@type="hidden" and @name="billing_interval" and @value="year"]', $form)->length);
        $consent = $document->query('.//input[@type="checkbox" and @name="recurring_consent" and @value="1" and @required]', $form);
        $this->assertSame(1, $consent->length);
        $this->assertFalse($consent->item(0)->hasAttribute('checked'));
        $token = $document->query('.//input[@name="_token"]', $form);
        $this->assertSame(1, $token->length);
        $this->assertNotSame('', $token->item(0)->getAttribute('value'));
        $this->assertStringContainsString('₦155,001', $form->textContent);
        $this->assertStringContainsString('every year', $form->textContent);
        $this->assertSame(1, $document->query('//nav[@aria-label="Subscription billing period"]/a[@href="'.route('pricing', ['billing' => 'year']).'" and @aria-current="true"]')->length);
        $this->assertSame(1, $document->query('//nav[@aria-label="Subscription billing period"]/a[@href="'.route('pricing', ['billing' => 'month']).'"]')->length);
        $this->assertDatabaseCount('plan_subscriptions', 0);
        $this->assertDatabaseCount('recurring_subscriptions', 0);
        $this->assertSame($free->id, $user->fresh()->plan_id);
        Http::assertNothingSent();
    }
}
