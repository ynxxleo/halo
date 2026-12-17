<?php

namespace Tests\Feature;

use App\Models\ContactlessCard;
use App\Models\Link;
use App\Models\Order;
use App\Models\Plan;
use App\Models\Product;
use App\Models\ProductCollection;
use App\Models\Profile;
use App\Models\SalesAssistant\Conversation;
use App\Models\SalesAssistant\Knowledge;
use App\Models\Subscriber;
use App\Models\User;
use App\Services\SalesAssistant\Connections;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AccountWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'sales_assistant.enabled' => false,
            'sales_assistant.simulator' => false,
            'services.openai.key' => null,
            'services.paystack.secret_key' => 'sk_test_workspace_fixture',
            'services.paystack.base_url' => 'https://api.paystack.co',
        ]);
        Cache::flush();
        Mail::fake();
        Queue::fake();
        Http::preventStrayRequests();
        Http::fake([
            'https://api.paystack.co/bank*' => Http::response([
                'status' => true,
                'data' => [['name' => 'Workspace Test Bank', 'code' => '999', 'active' => true]],
            ]),
        ]);
    }

    private function creator(array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        Profile::create([
            'user_id' => $user->id,
            'display_name' => 'Workspace owner '.$user->id,
            'slug' => 'account-workspace-'.$user->id,
            'bio' => 'A saved bio for this workspace.',
            'phone' => '+2348012345678',
            'is_published' => true,
            'published_at' => now(),
            'view_count' => 1234,
            'bio_click_count' => 24,
        ]);

        return $user;
    }

    private function records(User $user): array
    {
        $link = Link::create([
            'profile_id' => $user->profile->id, 'title' => 'Owned portfolio destination',
            'url' => 'https://example.com/owned-portfolio', 'position' => 0,
            'is_active' => true, 'click_count' => 56,
        ]);
        $product = Product::create([
            'user_id' => $user->id, 'name' => 'Owned workspace guide', 'slug' => 'owned-workspace-guide',
            'price' => 6500, 'type' => 'digital', 'is_active' => true, 'stock' => 7,
        ]);
        $collection = ProductCollection::create([
            'user_id' => $user->id, 'name' => 'Owned launch collection', 'slug' => 'owned-launch-collection',
            'is_active' => true, 'sort_order' => 0,
        ]);
        $collection->products()->attach($product->id);
        $subscriber = Subscriber::create([
            'user_id' => $user->id, 'name' => 'Owned audience member',
            'email' => 'owned-audience@example.com', 'status' => 'subscribed', 'subscribed_at' => now(),
        ]);
        $card = ContactlessCard::create([
            'user_id' => $user->id, 'profile_id' => $user->profile->id,
            'printed_name' => 'Owned workspace card', 'status' => 'active', 'tap_count' => 19,
        ]);
        $order = Order::create([
            'seller_id' => $user->id, 'number' => 'HL-WORKSPACE-OWNED',
            'email' => 'owned-buyer@example.com', 'subtotal' => 6500,
            'total' => 6500, 'payment_status' => 'paid',
        ]);
        $order->items()->create([
            'product_id' => $product->id, 'name' => $product->name,
            'quantity' => 1, 'unit_price' => 6500, 'total' => 6500,
        ]);

        return compact('link', 'product', 'collection', 'subscriber', 'card', 'order');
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

    private function assertWorkspace(TestResponse $response): DOMXPath
    {
        $response->assertOk();
        $document = $this->document($response);
        $this->assertSame(1, $document->query('//body[contains(concat(" ", normalize-space(@class), " "), " dashboard-workspace ")]')->length);
        $this->assertSame(1, $document->query('//*[@id="workspace-navigation"]')->length);
        $this->assertSame(1, $document->query('//main[@id="workspace-content"]')->length);
        $this->assertSame(1, $document->query('//*[@data-workspace-menu]')->length);
        $this->assertForm($document, route('logout'), 'POST', []);

        return $document;
    }

    private function assertForm(DOMXPath $document, string $action, string $method, array $fields, bool $multipart = false): void
    {
        $methodCondition = $method === 'POST'
            ? 'not(.//input[@name="_method"])'
            : './/input[@name="_method" and @value="'.$method.'"]';
        $forms = $document->query('//form[@action="'.$action.'" and '.$methodCondition.']');
        $this->assertGreaterThan(0, $forms->length, 'Missing form for '.$method.' '.$action);
        $form = $forms->item(0);
        $this->assertInstanceOf(DOMElement::class, $form);
        $this->assertSame('post', strtolower($form->getAttribute('method')), $action);
        $tokens = $document->query('.//input[@name="_token"]', $form);
        $this->assertSame(1, $tokens->length, 'Missing CSRF token for '.$action);
        $this->assertNotSame('', $tokens->item(0)->getAttribute('value'), $action);
        if ($method !== 'POST') {
            $overrides = $document->query('.//input[@name="_method"]', $form);
            $this->assertSame(1, $overrides->length, 'Missing method override for '.$action);
            $this->assertSame($method, $overrides->item(0)->getAttribute('value'), $action);
        }
        foreach ($fields as $field) {
            $this->assertGreaterThan(0, $document->query('.//*[@name="'.$field.'"]', $form)->length, 'Missing '.$field.' in '.$action);
        }
        if ($multipart) {
            $this->assertSame('multipart/form-data', $form->getAttribute('enctype'), $action);
        }
    }

    public function test_account_sections_keep_their_authenticated_shell_and_original_form_contracts(): void
    {
        $user = $this->creator(['name' => 'Ada Workspace']);
        ['link' => $link, 'product' => $product, 'collection' => $collection, 'subscriber' => $subscriber, 'card' => $card] = $this->records($user);
        $this->actingAs($user);
        $sections = [
            'links' => [
                [route('links.contact.update'), 'PATCH', ['phone', 'socials[instagram]']],
                [route('links.store'), 'POST', ['title', 'url']],
                [route('links.update', $link), 'PATCH', ['title', 'url', 'position', 'is_active']],
                [route('links.destroy', $link), 'DELETE', []],
            ],
            'analytics' => [],
            'appearance' => [[route('profile.update'), 'PATCH', ['display_name', 'bio', 'avatar', 'featured_image', 'theme'], true]],
            'audience' => [
                [route('subscribers.update', $subscriber), 'PATCH', ['status']],
                [route('subscribers.destroy', $subscriber), 'DELETE', []],
            ],
            'commerce' => [
                [route('storefront.banner.update'), 'PATCH', ['store_theme', 'store_banner_title', 'store_banner_url', 'banner_image'], true],
                [route('products.store'), 'POST', ['name', 'price', 'stock', 'type', 'image', 'file'], true],
                [route('products.update', $product), 'PATCH', ['name', 'price', 'stock', 'is_active'], true],
                [route('products.destroy', $product), 'DELETE', []],
            ],
            'collections' => [
                [route('collections.store'), 'POST', ['name', 'products[]', 'image', 'sort_order'], true],
                [route('collections.update', $collection), 'PATCH', ['name', 'products[]', 'is_active'], true],
                [route('collections.destroy', $collection), 'DELETE', []],
            ],
            'withdrawals' => [
                [route('withdrawals.account'), 'POST', ['bank_code', 'account_number']],
                [route('withdrawals.store'), 'POST', ['amount']],
            ],
            'card.manage' => [[route('cards.update', $card), 'PATCH', ['destination_type', 'destination_url', 'status']]],
            'settings' => [
                [route('account.update'), 'PATCH', ['name', 'display_name', 'email', 'slug', 'bio']],
                [route('account.password'), 'PATCH', ['current_password', 'password', 'password_confirmation']],
                [route('account.unpublish'), 'POST', []],
                [route('account.destroy'), 'DELETE', ['password']],
            ],
            'onboarding' => [[route('onboarding.setup'), 'POST', ['display_name', 'phone', 'slug', 'links[0][title]', 'links[0][url]', 'theme']]],
            'review' => [[route('profile.publish'), 'POST', []]],
            'published' => [],
        ];

        foreach ($sections as $route => $forms) {
            $response = $this->get(route($route));
            $document = $this->assertWorkspace($response);
            foreach ($forms as $contract) {
                $this->assertForm($document, ...$contract);
            }
            $response->assertSee('Ada Workspace')->assertDontSee('data-auth-form', false);
        }
    }

    public function test_section_cards_keep_owned_data_search_and_financial_values(): void
    {
        $user = $this->creator();
        $records = $this->records($user);
        $other = $this->creator();
        Product::create(['user_id' => $other->id, 'name' => 'Private other merchant product', 'slug' => 'private-other-product', 'price' => 900000, 'type' => 'digital']);
        Subscriber::create(['user_id' => $other->id, 'email' => 'private-other-audience@example.com']);
        Order::create(['seller_id' => $other->id, 'email' => 'private-other-buyer@example.com', 'subtotal' => 900000, 'total' => 900000, 'payment_status' => 'paid']);
        $this->actingAs($user);

        $this->get(route('analytics'))->assertOk()->assertSee('1,234')->assertSee('80')->assertSee('19')->assertSee('Owned portfolio destination');
        $this->get(route('commerce'))->assertOk()->assertSee('Owned workspace guide')->assertSee('6,500')
            ->assertSee('HL-WORKSPACE-OWNED')->assertSee('owned-buyer@example.com')
            ->assertDontSee('Private other merchant product')->assertDontSee('private-other-buyer@example.com')->assertDontSee('900,000');
        $this->get(route('collections'))->assertOk()->assertSee('Owned launch collection')->assertSee('Owned workspace guide')->assertDontSee('Private other merchant product');
        $this->get(route('audience', ['search' => 'owned-audience']))->assertOk()->assertSee('owned-audience@example.com')->assertDontSee('private-other-audience@example.com');
        $this->get(route('audience', ['search' => 'not-a-matching-person']))->assertOk()->assertDontSee('owned-audience@example.com')->assertSee('No subscribers found.');
        $this->get(route('withdrawals'))->assertOk()->assertSee('6,500')->assertSee('Workspace Test Bank')->assertSee('data-resolve-account', false)->assertSee(route('withdrawals.resolve'), false);
        $this->get(route('card.manage'))->assertOk()->assertSee('Owned workspace card')
            ->assertSee(route('profile.show', $user->profile->slug).'?tap='.$records['card']->card_uid);
        $this->get(route('published'))->assertOk()->assertSee(route('profile.show', $user->profile->slug));
    }

    public function test_collections_and_ai_destinations_keep_navigation_connected_to_the_current_tool(): void
    {
        $user = $this->creator();
        $this->actingAs($user);
        $document = $this->assertWorkspace($this->get(route('collections')));
        $current = $document->query('//*[@id="workspace-navigation"]//a[@aria-current="page"]');
        $this->assertSame(1, $current->length);
        $this->assertSame(route('commerce'), $current->item(0)->getAttribute('href'));

        foreach (['links', 'collections', 'settings'] as $route) {
            $document = $this->assertWorkspace($this->get(route($route)));
            $ai = $document->query('//*[@id="workspace-navigation"]//a[@aria-label="Ask MyGee AI"]');
            $this->assertSame(1, $ai->length);
            $this->assertSame(route('halo-ai'), $ai->item(0)->getAttribute('href'));
        }
        $document = $this->assertWorkspace($this->get(route('dashboard')));
        $this->assertSame('#dashboard-ai', $document->query('//*[@id="workspace-navigation"]//a[@aria-label="Ask MyGee AI"]')->item(0)->getAttribute('href'));
    }

    public function test_dedicated_ai_workspace_keeps_owned_history_safe_and_the_real_authenticated_composer(): void
    {
        $user = $this->creator();
        $other = $this->creator();
        $user->haloAssistantMessages()->create(['role' => 'user', 'content' => '<b>Literal user history</b>']);
        $user->haloAssistantMessages()->create(['role' => 'assistant', 'content' => '**Saved owned answer** <script>private-script-marker</script> [unsafe](javascript:alert(1))']);
        $other->haloAssistantMessages()->create(['role' => 'assistant', 'content' => 'Private assistant history from another account.']);

        $response = $this->actingAs($user)->get(route('halo-ai'));
        $document = $this->assertWorkspace($response);
        $response->assertSee('&lt;b&gt;Literal user history&lt;/b&gt;', false)
            ->assertSee('<strong>Saved owned answer</strong>', false)
            ->assertDontSee('Private assistant history from another account.')
            ->assertDontSee('<script>private-script-marker</script>', false)
            ->assertDontSee('href="javascript:', false);
        $this->assertSame(1, $document->query('//form[@data-account-ai-form]//textarea[@maxlength="3000"]')->length);
        $this->assertSame(route('halo-ai.message'), $document->query('//meta[@name="halo-ai-endpoint"]')->item(0)->getAttribute('content'));
        $this->assertSame(1, $document->query('//*[@data-ai-messages]')->length);
        $this->assertSame(1, $document->query('//*[@id="workspace-navigation"]//a[@href="'.route('halo-ai').'" and @aria-current="page"]')->length);
        Http::assertNothingSent();
    }

    public function test_restricted_plan_keeps_navigation_and_server_access_rules_in_sync(): void
    {
        $plan = Plan::create([
            'name' => 'Account workspace essentials', 'slug' => 'account-workspace-essentials',
            'price' => 0, 'billing_interval' => 'forever',
            'features' => ['link_pages' => true], 'is_active' => true,
        ]);
        $user = $this->creator(['plan' => $plan->slug, 'plan_id' => $plan->id]);
        $this->actingAs($user);
        $document = $this->assertWorkspace($this->get(route('links')));
        foreach (['analytics', 'commerce', 'withdrawals', 'card.manage', 'halo-ai'] as $route) {
            $this->assertSame(0, $document->query('//*[@id="workspace-navigation"]//a[@href="'.route($route).'"]')->length, $route);
            $this->get(route($route))->assertForbidden();
        }
        $this->get(route('collections'))->assertForbidden();
        $this->postJson(route('halo-ai.message'), ['content' => 'Show my account'])->assertForbidden();
        $this->assertSame(0, $document->query('//meta[@name="halo-ai-endpoint"]')->length);
        $this->assertSame(1, $document->query('//*[@id="workspace-navigation"]//a[@href="'.route('links').'"]')->length);
        $this->assertSame(1, $document->query('//*[@id="workspace-navigation"]//nav//a[@href="'.route('settings').'"]')->length);
        $this->assertDatabaseCount('halo_assistant_messages', 0);
        Http::assertNothingSent();
    }

    public function test_all_whatsapp_sections_share_the_workspace_and_keep_tenant_content_separate(): void
    {
        config(['sales_assistant.enabled' => true, 'sales_assistant.simulator' => true]);
        $user = $this->creator();
        $other = $this->creator();
        Knowledge::create(['user_id' => $user->id, 'kind' => 'faq', 'title' => 'Owned delivery policy', 'content' => 'Owned shipping information.']);
        Knowledge::create(['user_id' => $other->id, 'kind' => 'faq', 'title' => 'Private other merchant policy', 'content' => 'Private other merchant knowledge.']);
        $otherConnection = app(Connections::class)->mock($other);
        $otherConversation = Conversation::create(['user_id' => $other->id, 'connection_id' => $otherConnection->id, 'customer_key' => '2348000000000']);
        $this->actingAs($user);

        foreach (['overview', 'connection', 'conversations', 'settings', 'knowledge', 'analytics', 'simulator'] as $section) {
            $response = $this->get(route('sales.index', ['section' => $section]));
            $document = $this->assertWorkspace($response);
            $response->assertSee('WhatsApp AI')->assertDontSee('Private other merchant policy')->assertDontSee('Private other merchant knowledge.');
            $this->assertSame(1, $document->query('//*[@id="workspace-navigation"]//a[@href="'.route('sales.index').'" and @aria-current="page"]')->length);
            if ($section === 'knowledge') {
                $response->assertSee('Owned delivery policy')->assertSee('Owned shipping information.');
                $this->assertForm($document, route('sales.knowledge.store'), 'POST', ['kind', 'title', 'content', 'file'], true);
            }
        }
        $this->get(route('sales.index', ['section' => 'conversations', 'conversation' => $otherConversation->id]))->assertNotFound();
        Http::assertNothingSent();
    }
}
