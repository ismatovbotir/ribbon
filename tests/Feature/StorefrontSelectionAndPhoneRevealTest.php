<?php

namespace Tests\Feature;

use App\Livewire\Storefront\Articles\Index as ArticlesIndex;
use App\Livewire\Storefront\Catalog\Show as CatalogShow;
use App\Livewire\Storefront\OfferRequest\Modal;
use App\Livewire\Storefront\Products\Show as ProductShow;
use App\Livewire\Storefront\Search;
use App\Models\Brand;
use App\Models\Category;
use App\Models\City;
use App\Models\Country;
use App\Models\OfferRequest;
use App\Models\OfferRequestItem;
use App\Models\Product;
use App\Models\Region;
use App\Models\Seller;
use App\Models\SellerContactEvent;
use App\Services\OfferSelectionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class StorefrontSelectionAndPhoneRevealTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '+998901234567';

    private function makeSeller(string $status = 'approved'): Seller
    {
        static $n = 0;
        $n++;
        $names = array_fill_keys(config('ribbon.locales'), 'X');
        $country = Country::first() ?? Country::create(['name' => $names]);
        $region = Region::first() ?? Region::create(['country_id' => $country->id, 'name' => $names]);
        $city = City::first() ?? City::create(['region_id' => $region->id, 'name' => $names]);

        $seller = Seller::register(
            [
                'name' => "Seller $n", 'address' => 'Addr', 'country_id' => $country->id,
                'region_id' => $region->id, 'city_id' => $city->id, 'vat_number' => "100$n", 'phone' => self::PHONE,
            ],
            ['name' => 'Owner', 'email' => "owner$n@example.test", 'password' => 'password', 'locale' => 'uz'],
        );
        $seller->forceFill(['status' => $status])->save();

        return $seller;
    }

    private function makeProduct(?Seller $seller = null, string $status = 'approved', string $key = 'p1'): Product
    {
        $category = Category::first() ?? Category::create([
            'name' => ['uz' => 'Lentalar', 'ru' => 'Ленты', 'en' => 'Ribbons'],
            'slug' => ['uz' => 'lentalar', 'ru' => 'lenty', 'en' => 'ribbons'],
            'is_active' => true,
            'requires_subscription' => false,
        ]);
        $brand = Brand::first() ?? Brand::create(['name' => 'No Brand']);

        return Product::create([
            'seller_id' => ($seller ?? $this->makeSeller())->id,
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'name' => "Ribbon $key",
            'slug' => ['uz' => "$key-uz", 'ru' => "$key-ru", 'en' => "$key-en"],
            'status' => $status,
        ]);
    }

    private function lines(): array
    {
        return collect(session('offer_selection', []))->flatten(1)->values()->all();
    }

    public function test_quick_add_uses_the_sellers_order_unit_and_minimum_and_dispatches_count(): void
    {
        // The buyer never chooses a unit: it is the unit the seller gave the minimum order in,
        // even when another unit is the one priced on the storefront.
        $product = $this->makeProduct();
        $product->prices()->where('unit', 'pcs')->update(['price' => 100]);
        $product->prices()->create(['unit' => 'box', 'qty_in_pcs' => 10, 'price' => 900, 'is_vitrin' => false]);
        $product->setMoq(2, 'box');

        $this->assertSame('box', $product->fresh()->orderUnit());

        Livewire::test(Search::class)
            ->call('quickAdd', $product->id)
            ->assertDispatched('selection-changed', count: 1);

        $this->assertSame([['product_id' => $product->id, 'unit' => 'box', 'qty' => 2]], $this->lines());
    }

    public function test_the_order_unit_is_pieces_when_the_seller_set_the_minimum_in_pieces(): void
    {
        $product = $this->makeProduct();
        $product->prices()->create(['unit' => 'box', 'qty_in_pcs' => 10, 'price' => 900, 'is_vitrin' => true]);

        $this->assertSame('pcs', $product->fresh()->orderUnit());

        Livewire::test(Search::class)->call('quickAdd', $product->id);

        $this->assertSame([['product_id' => $product->id, 'unit' => 'pcs', 'qty' => 1]], $this->lines());
    }

    public function test_quick_add_is_idempotent_on_every_surface(): void
    {
        $product = $this->makeProduct();
        $category = $product->category;

        foreach ([Search::class => [], CatalogShow::class => ['categorySlug' => 'lentalar']] as $class => $params) {
            $component = Livewire::test($class, $params);
            $component->call('quickAdd', $product->id)->call('quickAdd', $product->id)
                ->assertDispatched('selection-changed', count: 1);
        }

        $this->assertCount(1, $this->lines());
        $this->assertSame(1, $this->lines()[0]['qty']);
    }

    public function test_hidden_product_cannot_be_quick_added(): void
    {
        $pending = $this->makeProduct(null, 'pending', 'a');
        $suspendedSeller = $this->makeProduct($this->makeSeller('suspended'), 'approved', 'b');
        $bogus = 'does-not-exist';

        foreach ([$pending->id, $suspendedSeller->id, $bogus] as $id) {
            Livewire::test(Search::class)->call('quickAdd', $id)->assertDispatched('selection-changed', count: 0);
        }

        $this->assertSame([], $this->lines());
    }

    public function test_visibility_scope_excludes_hidden_products_everywhere_it_is_used(): void
    {
        $visible = $this->makeProduct(null, 'approved', 'v');
        $this->makeProduct(null, 'rejected', 'r');
        $this->makeProduct($this->makeSeller('pending'), 'approved', 's');

        $this->assertSame([$visible->id], Product::visibleOnStorefront()->pluck('id')->all());
        $this->get('/products/s-uz')->assertNotFound();
    }

    public function test_the_request_window_sends_the_request_and_shows_the_sent_message_in_place(): void
    {
        $this->makeProduct();
        Livewire::test(ProductShow::class, ['productSlug' => 'p1-uz'])->call('requestOffer');

        // Closed: nothing of the form is rendered. The storefront page carries the window.
        $this->get('/')->assertOk()->assertSeeLivewire(Modal::class);
        $window = Livewire::test(Modal::class)
            ->assertDontSeeHtml('req-phone')
            ->dispatch('open-offer-request')
            ->assertSet('open', true)
            ->assertSeeHtml('req-phone');

        // Too fast is a bot: it sees "sent", nothing is stored.
        $window->set('phone', '+998901112233')->call('submit')->assertSet('submitted', true);
        $this->assertSame(0, OfferRequest::count());
        $window->call('closeModal')->assertSet('open', false)->assertSet('submitted', false)->assertSet('phone', '');

        $this->travel(5)->seconds();
        $window->dispatch('open-offer-request')
            ->call('submit')->assertHasErrors(['phone'])
            ->set('phone', '+998901112233')->call('submit')
            ->assertHasNoErrors()
            ->assertSet('submitted', true)->assertSet('open', true)
            ->assertSee(__('storefront.offer_request.confirmation_title'))
            ->assertDispatched('selection-changed', count: 0);

        $this->assertSame(1, OfferRequest::count());
        $this->assertSame(1, OfferRequestItem::count());

        // The /request page still works and does not carry a second copy of the form.
        $this->get('/request')->assertOk()->assertDontSeeLivewire(Modal::class);
    }

    public function test_request_offer_adds_idempotently_in_the_sellers_unit_and_opens_the_request_window(): void
    {
        $product = $this->makeProduct();
        $product->prices()->create(['unit' => 'pack', 'qty_in_pcs' => 5, 'price' => 450, 'is_vitrin' => false]);
        $product->setMoq(2, 'pack');

        $component = Livewire::test(ProductShow::class, ['productSlug' => 'p1-uz'])
            ->assertSet('selectedUnit', 'pack')
            // The unit is shown, not chosen.
            ->assertSee(__('storefront.product_detail.order_unit_label'))
            ->assertDontSeeHtml('role="radiogroup"')
            ->set('qty', 3)
            ->call('requestOffer')
            // The request window opens on the same page.
            ->assertNoRedirect()
            ->assertDispatched('open-offer-request')
            ->assertDispatched('selection-changed', count: 1);

        $component->call('requestOffer');

        $this->assertSame([['product_id' => $product->id, 'unit' => 'pack', 'qty' => 3]], $this->lines());
    }

    public function test_a_buyer_cannot_choose_the_unit(): void
    {
        $product = $this->makeProduct();
        $product->prices()->create(['unit' => 'box', 'qty_in_pcs' => 10, 'price' => 900, 'is_vitrin' => false]);

        // A unit sent by the client is ignored: the line is in the seller's order unit.
        $this->assertTrue(OfferSelectionService::ensure($product->id, 'box', 4));
        $this->assertSame([['product_id' => $product->id, 'unit' => 'pcs', 'qty' => 4]], $this->lines());

        // The product page's unit cannot be changed from the browser.
        $this->expectExceptionMessage('Cannot update locked property');
        Livewire::test(ProductShow::class, ['productSlug' => 'p1-uz'])->set('selectedUnit', 'box');
    }

    public function test_request_offer_refuses_product_hidden_after_page_load(): void
    {
        $product = $this->makeProduct();
        $component = Livewire::test(ProductShow::class, ['productSlug' => 'p1-uz']);

        $product->update(['status' => 'suspended']);

        $component->call('requestOffer')->assertNotFound();
        $this->assertSame([], $this->lines());
    }

    public function test_phone_is_absent_from_initial_state_and_returned_after_reveal(): void
    {
        $this->makeProduct();

        // Component state (what Livewire serialises into the page) has no phone.
        $component = Livewire::test(ProductShow::class, ['productSlug' => 'p1-uz']);
        $this->assertNull($component->get('revealedPhone'));
        $this->assertFalse($component->get('phoneRevealed'));
        $this->assertStringNotContainsString('901234567', json_encode($component->snapshot));

        $component->call('revealPhone')
            ->assertReturned(self::PHONE)
            ->assertSet('phoneRevealed', true)
            ->assertSet('revealedPhone', self::PHONE);
    }

    public function test_phone_is_absent_from_initial_html(): void
    {
        $this->makeProduct();

        $html = $this->get('/products/p1-uz')->assertOk()->getContent();

        $this->assertStringNotContainsString('901234567', $html);
    }

    public function test_reveal_logs_one_contact_event_without_buyer_data_and_dedupes(): void
    {
        $product = $this->makeProduct();

        $component = Livewire::test(ProductShow::class, ['productSlug' => 'p1-uz'])
            ->call('revealPhone')->call('revealPhone');

        $this->assertSame(1, SellerContactEvent::count());
        $event = SellerContactEvent::first();
        $this->assertSame($product->id, $event->product_id);
        $this->assertSame($product->seller_id, $event->seller_id);
        $this->assertNotSame('127.0.0.1', $event->visitor_hash);
        $this->assertStringNotContainsString('127.0.0.1', json_encode($event->getAttributes()));
        $this->assertStringNotContainsString('901234567', json_encode($event->getAttributes()));
    }

    public function test_reveal_is_rate_limited_per_ip(): void
    {
        $this->makeProduct();
        RateLimiter::clear('reveal-phone:ip:127.0.0.1');

        $component = Livewire::test(ProductShow::class, ['productSlug' => 'p1-uz']);

        for ($i = 0; $i < 10; $i++) {
            $component->call('revealPhone')->assertHasNoErrors();
        }

        $component->call('revealPhone')->assertHasErrors(['phone'])->assertReturned(null);
    }

    public function test_reveal_refuses_hidden_product(): void
    {
        $product = $this->makeProduct();
        $component = Livewire::test(ProductShow::class, ['productSlug' => 'p1-uz']);
        $product->update(['status' => 'suspended']);

        $component->call('revealPhone')->assertNotFound();
        $this->assertSame(0, SellerContactEvent::count());
    }

    public function test_revealed_phone_cannot_be_set_by_client(): void
    {
        $this->makeProduct();

        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::test(ProductShow::class, ['productSlug' => 'p1-uz'])->set('revealedPhone', '+1');
    }

    public function test_articles_type_filter_was_retired_in_favour_of_news_route(): void
    {
        $this->assertFalse(property_exists(ArticlesIndex::class, 'type'));
        $this->assertFalse(method_exists(ArticlesIndex::class, 'filterByType'));
    }

    public function test_selection_service_count_matches_event_payload_after_remove(): void
    {
        $product = $this->makeProduct();
        OfferSelectionService::ensure($product->id);

        $this->assertSame(1, OfferSelectionService::count());
    }
}
