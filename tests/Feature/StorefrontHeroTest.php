<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductCollection;
use App\Models\Profile;
use App\Models\User;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class StorefrontHeroTest extends TestCase
{
    use RefreshDatabase;

    public function test_custom_campaign_copy_banner_and_destination_are_preserved_and_escaped(): void
    {
        $profile = $this->store([
            'store_banner_title' => 'The <script>alert("campaign")</script> edit',
            'store_banner_subtitle' => 'Objects <strong>made for you</strong> & yours.',
            'store_banner_cta' => 'Explore <the edit>',
            'store_banner_url' => 'https://example.com/releases?edit=summer&source=mygee',
            'store_banner_image' => 'storefront-banners/custom-campaign.jpg',
        ]);

        $response = $this->get(route('shop', $profile))->assertOk();
        [$xpath, $hero] = $this->hero($response);

        $this->assertStringContainsString($profile->store_banner_title, $hero->textContent);
        $this->assertStringContainsString($profile->store_banner_subtitle, $hero->textContent);
        $this->assertSame(0, $xpath->query('.//script | .//strong[contains(., "made for you")]', $hero)->length);
        $response->assertSee(e($profile->store_banner_title), false)
            ->assertSee(e($profile->store_banner_subtitle), false)
            ->assertSee('/storage/storefront-banners/custom-campaign.jpg', false);

        $campaignLinks = $xpath->query('.//a', $hero);
        $matchingLinks = [];
        foreach ($campaignLinks as $link) {
            if ($link->getAttribute('href') === $profile->store_banner_url) {
                $matchingLinks[] = $link;
            }
        }
        $this->assertCount(1, $matchingLinks);
        $this->assertStringContainsString($profile->store_banner_cta, $matchingLinks[0]->textContent);
    }

    public function test_hero_features_at_most_three_active_products_owned_by_the_store(): void
    {
        $profile = $this->store();
        for ($index = 1; $index <= 6; $index++) {
            $this->product($profile, 'Release '.$index, ['price' => 1000 * $index + 500]);
        }
        $this->product($profile, 'Hidden private release', ['is_active' => false]);
        $this->product($profile, 'Unpublished draft release', ['status' => 'draft']);
        $otherProfile = $this->store(['slug' => 'other-creator']);
        $this->product($otherProfile, 'Another creators release');

        $response = $this->get(route('shop', $profile))->assertOk()
            ->assertDontSee('Hidden private release')
            ->assertDontSee('Unpublished draft release')
            ->assertDontSee('Another creators release');

        [$xpath, $hero] = $this->hero($response);
        $expectedProducts = $response->viewData('products')->getCollection()->take(3);
        $cards = $xpath->query('.//*[@data-storefront-product]', $hero);
        $this->assertSame(3, $cards->length);
        $this->assertSame($expectedProducts->pluck('id')->map(fn ($id) => (string) $id)->all(), $this->cardIds($cards));
        foreach ($expectedProducts->values() as $index => $product) {
            $card = $cards->item($index);
            $this->assertStringContainsString($product->name, $card->textContent);
            $this->assertStringContainsString('₦'.number_format($product->price), $card->textContent);
            $this->assertSame(route('shop.product', [$profile, $product]), $xpath->query('.//a', $card)->item(0)->getAttribute('href'));
        }
        $featured = $xpath->query('.//a[@data-storefront-featured]', $hero);
        $this->assertSame(1, $featured->length);
        $this->assertSame(route('shop.product', [$profile, $expectedProducts->first()]), $featured->item(0)->getAttribute('href'));
    }

    public function test_hero_uses_the_selected_collection_and_current_product_page(): void
    {
        $profile = $this->store();
        $this->product($profile, 'Outside the selected collection');
        $collection = ProductCollection::create([
            'user_id' => $profile->user_id,
            'name' => 'Studio editions',
            'slug' => 'studio-editions',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        for ($index = 1; $index <= 15; $index++) {
            $product = $this->product($profile, 'Studio edition '.$index);
            $collection->products()->attach($product, ['sort_order' => $index]);
        }

        $response = $this->get(route('shop', [$profile, 'collection' => $collection->slug, 'page' => 2]))
            ->assertOk()->assertDontSee('Outside the selected collection');
        $products = $response->viewData('products');
        $this->assertSame(2, $products->currentPage());
        $this->assertSame(15, $products->total());
        [$xpath, $hero] = $this->hero($response);
        $this->assertSame(
            $products->getCollection()->take(3)->pluck('id')->map(fn ($id) => (string) $id)->all(),
            $this->cardIds($xpath->query('.//*[@data-storefront-product]', $hero))
        );
        $featured = $xpath->query('.//a[@data-storefront-featured]', $hero)->item(0);
        $this->assertSame(route('shop.product', [$profile, $products->first()]), $featured->getAttribute('href'));
    }

    public function test_sold_out_feature_is_viewable_without_offering_an_immediate_checkout(): void
    {
        $profile = $this->store();
        $product = $this->product($profile, 'Limited studio print', ['type' => 'physical', 'stock' => 0]);
        $response = $this->get(route('shop', $profile))->assertOk();
        [$xpath, $hero] = $this->hero($response);

        $this->assertStringContainsString('Sold out', $hero->textContent);
        $featured = $xpath->query('.//a[@data-storefront-featured]', $hero);
        $this->assertSame(1, $featured->length);
        $this->assertSame(route('shop.product', [$profile, $product]), $featured->item(0)->getAttribute('href'));
        foreach ($xpath->query('.//a', $hero) as $link) {
            $this->assertNotSame(route('shop.checkout', [$profile, $product]), $link->getAttribute('href'));
        }
        $this->assertSame(0, $xpath->query('.//*[@data-add-cart or @data-buy-now]', $hero)->length);
    }

    public function test_empty_store_has_no_featured_product_or_purchase_controls(): void
    {
        $profile = $this->store();
        $response = $this->get(route('shop', $profile))->assertOk()
            ->assertSee('The collection is being prepared.');
        [$xpath, $hero] = $this->hero($response);

        $this->assertSame(0, $xpath->query('.//*[@data-storefront-product or @data-storefront-featured]', $hero)->length);
        $this->assertSame(0, $xpath->query('.//form | .//*[@data-add-cart or @data-buy-now]', $hero)->length);
        $this->assertSame(1, $xpath->query('.//h1', $hero)->length);
    }

    public function test_existing_store_theme_banner_choices_remain_available(): void
    {
        $profile = $this->store();
        foreach (['future-market', 'warm-goods'] as $theme) {
            $profile->update(['store_theme' => $theme]);
            $this->get(route('shop', $profile))->assertOk()
                ->assertSee('store-theme-'.$theme, false)
                ->assertSee('/assets/templates/storefront/'.$theme.'.jpg', false);
        }
    }

    private function store(array $attributes = []): Profile
    {
        $user = User::factory()->create();

        return Profile::create(array_merge([
            'user_id' => $user->id,
            'display_name' => 'Ada Studio',
            'slug' => 'ada-studio',
            'is_published' => true,
            'store_theme' => 'atelier-shop',
        ], $attributes));
    }

    private function product(Profile $profile, string $name, array $attributes = []): Product
    {
        return Product::create(array_merge([
            'user_id' => $profile->user_id,
            'name' => $name,
            'slug' => \Illuminate\Support\Str::slug($name),
            'type' => 'digital',
            'price' => 12500,
            'currency' => 'NGN',
            'is_active' => true,
            'status' => 'active',
        ], $attributes));
    }

    private function hero(TestResponse $response): array
    {
        $document = new DOMDocument();
        $document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $heroes = $xpath->query('//section[contains(concat(" ", normalize-space(@class), " "), " commerce-hero ")]');
        $this->assertSame(1, $heroes->length);
        $hero = $heroes->item(0);
        $this->assertInstanceOf(DOMElement::class, $hero);

        return [$xpath, $hero];
    }

    private function cardIds(\DOMNodeList $cards): array
    {
        $ids = [];
        foreach ($cards as $card) {
            $ids[] = $card->getAttribute('data-storefront-product');
        }

        return $ids;
    }
}
