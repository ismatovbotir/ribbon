<?php

namespace Tests\Feature;

use App\Livewire\Sellers\Products\Create as ProductsCreate;
use App\Livewire\Sellers\Products\Index as ProductsIndex;
use App\Livewire\Sellers\Profile\Index;
use App\Models\Brand;
use App\Models\Category;
use App\Models\City;
use App\Models\Country;
use App\Models\Product;
use App\Models\Region;
use App\Models\Seller;
use App\Services\SubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Seller Products page grouped by category, with paid categories locked for
 * new products when the subscription has lapsed (existing ones stay editable).
 */
class SellerProductsByCategoryTest extends TestCase
{
    use RefreshDatabase;

    private Category $free;

    private Category $paid;

    protected function setUp(): void
    {
        parent::setUp();

        $this->free = $this->category('Ribbons', false, 1);
        $this->paid = $this->category('Printers', true, 2);
    }

    private function category(string $name, bool $paid, int $sort): Category
    {
        $slug = strtolower($name);

        return Category::create([
            'name' => ['uz' => $name, 'ru' => $name, 'en' => $name],
            'slug' => ['uz' => "$slug-uz", 'ru' => "$slug-ru", 'en' => "$slug-en"],
            'is_active' => true,
            'requires_subscription' => $paid,
            'sort_order' => $sort,
        ]);
    }

    private function seller(?string $paidUntil = null): Seller
    {
        static $n = 0;
        $n++;
        $names = array_fill_keys(config('ribbon.locales'), 'X');
        $country = Country::first() ?? Country::create(['name' => $names]);
        $region = Region::first() ?? Region::create(['country_id' => $country->id, 'name' => $names]);
        $city = City::first() ?? City::create(['region_id' => $region->id, 'name' => $names]);

        $seller = Seller::register(
            ['name' => "CatSeller $n", 'address' => 'A', 'country_id' => $country->id, 'region_id' => $region->id, 'city_id' => $city->id, 'vat_number' => "77$n", 'phone' => '+998901234567'],
            ['name' => 'Owner', 'email' => "cat$n@example.test", 'password' => 'password', 'locale' => 'en'],
        );
        // Not eligible for the one-time free period: "never paid" here means locked.
        $seller->forceFill(['status' => 'approved', 'subscription_paid_until' => $paidUntil, 'free_period_eligible' => false])->save();

        return $seller->fresh();
    }

    private function product(Seller $seller, Category $category, string $status = 'approved'): Product
    {
        static $n = 0;
        $n++;

        return Product::create([
            'seller_id' => $seller->id,
            'category_id' => $category->id,
            'brand_id' => (Brand::first() ?? Brand::create(['name' => 'B']))->id,
            'name' => "CatP$n",
            'slug' => ['uz' => "catp$n-uz", 'ru' => "catp$n-ru", 'en' => "catp$n-en"],
            'status' => $status,
        ]);
    }

    private function actAs(Seller $seller): void
    {
        Auth::login($seller->users()->first());
    }

    // ---- rule ----

    public function test_can_list_in_follows_subscription_and_grace(): void
    {
        $service = app(SubscriptionService::class);

        $never = $this->seller();
        $active = $this->seller(today()->addMonth()->toDateString());
        $grace = $this->seller(today()->subDays(2)->toDateString());
        $lapsed = $this->seller(today()->subDays(60)->toDateString());

        foreach ([$never, $active, $grace, $lapsed] as $seller) {
            $this->assertTrue($service->canListIn($seller, $this->free), 'free categories are always open');
        }

        $this->assertFalse($service->canListIn($never, $this->paid));
        $this->assertTrue($service->canListIn($active, $this->paid));
        $this->assertTrue($service->canListIn($grace, $this->paid));
        $this->assertFalse($service->canListIn($lapsed, $this->paid));
    }

    // ---- index ----

    public function test_a_paid_category_is_locked_for_an_unpaid_seller_and_a_free_one_is_open(): void
    {
        $seller = $this->seller();
        $this->actAs($seller);

        $paid = Livewire::test(ProductsIndex::class, ['open' => $this->paid->id])
            ->assertSee('Printers')
            ->assertSee(__('sellers.products.index.locked_badge'))
            ->html();
        $this->assertStringNotContainsString($this->paid->sellerCreateUrl(), $paid);

        $free = Livewire::test(ProductsIndex::class, ['open' => $this->free->id])->assertSee('Ribbons')->html();
        $this->assertStringContainsString($this->free->sellerCreateUrl(), $free);
    }

    public function test_paying_seller_gets_add_in_every_category(): void
    {
        $this->actAs($this->seller(today()->addMonth()->toDateString()));

        $html = Livewire::test(ProductsIndex::class, ['open' => $this->paid->id])
            ->assertDontSee(__('sellers.products.index.locked_badge'))
            ->html();

        $this->assertStringContainsString($this->paid->sellerCreateUrl(), $html);
    }

    public function test_without_a_category_all_products_are_listed_with_search_and_sort_and_no_create(): void
    {
        $seller = $this->seller(today()->addMonth()->toDateString());
        $printer = $this->product($seller, $this->paid);
        $ribbon = $this->product($seller, $this->free);
        $foreign = $this->product($this->seller(), $this->free);
        $this->actAs($seller);

        // No category, 0 or an unknown one: all of this seller's products, and nothing to create from here.
        foreach ([null, 0, 999999] as $asked) {
            $html = Livewire::test(ProductsIndex::class, ['open' => $asked])
                ->assertSee(__('sellers.products.index.all_title'))
                ->assertSee($printer->name)
                ->assertSee($ribbon->name)
                ->assertDontSee($foreign->name)
                ->html();
            $this->assertStringNotContainsString('/create', $html);
            $this->assertStringContainsString(route('seller.products.edit', $printer), $html);
        }

        Livewire::test(ProductsIndex::class)
            ->set('search', $ribbon->name)
            ->assertSee(route('seller.products.edit', $ribbon), false)
            ->assertDontSee(route('seller.products.edit', $printer), false)
            ->set('search', '')
            ->call('sortBy', 'name')->assertSet('sortField', 'name')->assertSet('sortDirection', 'asc')
            ->assertSeeInOrder([$printer->name, $ribbon->name])
            ->call('sortBy', 'name')->assertSet('sortDirection', 'desc')
            ->assertSeeInOrder([$ribbon->name, $printer->name])
            // A column outside the list is ignored.
            ->call('sortBy', 'seller_id')->assertSet('sortField', 'name');

        Livewire::test(ProductsIndex::class, ['open' => $this->free->id])
            ->assertDontSee($printer->name)
            ->assertSee($ribbon->name);
    }

    public function test_the_side_menu_lists_categories_and_a_product_is_created_only_from_one(): void
    {
        $seller = $this->seller();
        $mine = $this->product($seller, $this->free);
        $this->actAs($seller);

        // The menu links each category; the page then shows only that category with its Create button.
        $this->get($this->free->sellerProductsUrl())
            ->assertOk()
            ->assertSee($this->paid->sellerProductsUrl(), false)
            ->assertSee($this->free->sellerCreateUrl(), false)
            ->assertSee($mine->name);

        // No Create button for a category the seller can't list in.
        $this->get($this->paid->sellerProductsUrl())
            ->assertOk()
            ->assertDontSee($this->paid->sellerCreateUrl(), false);

        // The address is /seller/category/{uuid}; the old slug and id addresses are gone.
        $this->assertTrue(Str::isUuid($this->free->uuid));
        $this->assertStringEndsWith('/seller/category/'.$this->free->uuid, $this->free->sellerProductsUrl());
        $this->get('/seller/category/'.Str::uuid())->assertNotFound();
        $this->get('/seller/category/'.$this->free->id)->assertNotFound();
        $this->get('/seller/category/'.$this->free->slug[app()->getLocale()])->assertNotFound();
        $this->get('/seller/products/'.$this->free->slug[app()->getLocale()])->assertNotFound();
        $this->get('/seller/products/'.$this->free->id)->assertNotFound();
        // "All products" lists every category's products.
        $this->get('/seller/products')->assertOk()->assertSee($mine->name);
        // A product's own address still opens the product.
        $this->get(route('seller.products.edit', $mine))->assertOk();

        // A product is created from its category: /seller/category/{uuid}/create.
        $this->assertStringEndsWith('/seller/category/'.$this->free->uuid.'/create', $this->free->sellerCreateUrl());
        $this->get($this->free->sellerCreateUrl())->assertOk();
        $this->get('/seller/category/'.Str::uuid().'/create')->assertNotFound();
        $this->get('/seller/products/create')->assertNotFound();
        $this->get('/seller/products/'.$this->free->slug[app()->getLocale()].'/create')->assertNotFound();
    }

    public function test_locked_category_still_shows_existing_products(): void
    {
        $seller = $this->seller(today()->subDays(60)->toDateString());
        $old = $this->product($seller, $this->paid);
        $this->actAs($seller);

        Livewire::test(ProductsIndex::class, ['open' => $this->paid->id])
            ->assertSee($old->name)
            ->assertSee(__('sellers.products.index.locked_title'));
    }

    public function test_counts_ignore_other_sellers_and_show_attention_badges(): void
    {
        $seller = $this->seller();
        $this->product($seller, $this->free, 'pending');
        $this->product($seller, $this->free, 'rejected');
        $this->product($this->seller(), $this->free, 'rejected');
        $this->actAs($seller);

        Livewire::test(ProductsIndex::class)
            ->assertSee(__('sellers.products.index.pending_count', ['count' => 1]))
            ->assertSee(__('sellers.products.index.rejected_count', ['count' => 1]))
            ->assertDontSee(__('sellers.products.index.rejected_count', ['count' => 2]));
    }

    // ---- create ----

    public function test_create_from_category_fixes_the_category(): void
    {
        $this->actAs($this->seller());

        Livewire::test(ProductsCreate::class, ['category' => $this->free->uuid])
            ->assertSet('categoryId', $this->free->id)
            ->assertSet('categoryFixed', true)
            ->assertDontSeeHtml('for="field-categoryId"');
    }

    public function test_fixed_category_cannot_be_swapped_from_client(): void
    {
        $this->actAs($this->seller(today()->addMonth()->toDateString()));

        Livewire::test(ProductsCreate::class, ['category' => $this->free->uuid])
            ->set('categoryId', $this->paid->id)
            ->assertForbidden();
    }

    public function test_locked_category_link_falls_back_to_picker_with_error(): void
    {
        $this->actAs($this->seller());

        Livewire::test(ProductsCreate::class, ['category' => $this->paid->uuid])
            ->assertSet('categoryFixed', false)
            ->assertSet('categoryId', null)
            ->assertHasErrors(['categoryId']);
    }

    public function test_saving_in_paid_category_without_subscription_is_rejected(): void
    {
        $seller = $this->seller();
        $this->actAs($seller);

        Livewire::test(ProductsCreate::class)
            ->set('categoryId', $this->paid->id)
            ->call('save')
            ->assertHasErrors(['categoryId']);

        $this->assertSame(0, $seller->products()->count());
    }

    public function test_picker_disables_locked_categories(): void
    {
        $this->actAs($this->seller());

        $component = Livewire::test(ProductsCreate::class);

        $this->assertSame([$this->paid->id], $component->instance()->lockedCategoryIds);
        $component->assertSee(__('sellers.products.create.category_locked_suffix'));
    }

    public function test_no_brand_is_first_and_selected_by_default_even_when_it_is_not_id_1(): void
    {
        $category = $this->category('Rolls', false, 9);
        $armor = Brand::create(['name' => 'Armor']);
        $noBrand = Brand::firstOrCreate(['name' => Brand::NO_BRAND]);
        $zebra = Brand::create(['name' => 'Zebra']);
        $armor->categories()->sync([$category->id]);
        $zebra->categories()->sync([$category->id]);
        Brand::create(['name' => 'Unmatched Brand']); // matched to no category: offered nowhere
        $this->assertNotSame(1, $noBrand->id);
        $this->actAs($this->seller());

        Livewire::test(ProductsCreate::class)
            ->assertSet('brandId', $noBrand->id)
            ->set('categoryId', $category->id)
            ->assertSeeInOrder([__('sellers.products.no_brand'), 'Armor', 'Zebra'])
            ->assertDontSee('Unmatched Brand');
    }

    public function test_ribbons_and_labels_can_be_sold_under_the_sellers_own_brand(): void
    {
        $ribbons = $this->category('Tapes', false, 8);
        $ribbons->forceFill(['allows_seller_brand' => true])->save();
        $scanners = $this->category('Readers', false, 9);
        Brand::firstOrCreate(['name' => Brand::NO_BRAND]);
        $zebra = Brand::create(['name' => 'Zebra']);

        $seller = $this->seller();
        $other = $this->seller();
        $this->actAs($seller);

        // With no brand name entered, the company name is the brand, and it is preselected for ribbons.
        $form = Livewire::test(ProductsCreate::class, ['category' => $ribbons->uuid]);
        $own = Brand::where('seller_id', $seller->id)->sole();
        $this->assertSame($seller->name, $own->name);
        $form->assertSet('brandId', $own->id)->assertSee(__('sellers.brand.own_option', ['name' => $seller->name]));

        // Other categories have no own brand, and another company never sees it.
        Livewire::test(ProductsCreate::class, ['category' => $scanners->uuid])->assertSet('brandId', Brand::noBrandId())->assertDontSee($seller->name.' (');
        $this->assertNotContains($own->id, Brand::forCategory($ribbons->id, null, $other->ownBrandIdFor($ribbons))->modelKeys());
        $this->assertNull($seller->ownBrandIdFor($scanners));

        // The owner names the brand: the same row is renamed, a known brand's name is refused.
        Livewire::test(Index::class)
            ->set('brandName', 'zebra')->call('saveBrandName')->assertHasErrors(['brandName'])
            ->set('brandName', ' LabelStock ')->call('saveBrandName')->assertHasNoErrors();
        $this->assertSame('LabelStock', $own->fresh()->name);
        $this->assertSame(1, Brand::where('seller_id', $seller->id)->count());
        $this->assertSame('Zebra', $zebra->fresh()->name);

        // Another company cannot take that name either.
        $this->actAs($other);
        Livewire::test(Index::class)->set('brandName', 'LabelStock')->call('saveBrandName')->assertHasErrors(['brandName']);
        // And cannot save a product under the first company's brand.
        Livewire::test(ProductsCreate::class, ['category' => $ribbons->uuid])->assertDontSee('LabelStock');
        $this->assertNotContains($own->id, Brand::forCategory($ribbons->id, null, $other->fresh()->ownBrandIdFor($ribbons))->modelKeys());
    }

    public function test_a_category_made_without_a_uuid_gets_one_for_its_address(): void
    {
        $category = Category::withoutEvents(fn () => $this->category('Scanners', true, 5));
        $this->assertNull($category->fresh()->uuid);

        $url = $category->fresh()->sellerProductsUrl();

        $uuid = $category->fresh()->uuid;
        $this->assertTrue(Str::isUuid($uuid));
        $this->assertStringEndsWith('/seller/category/'.$uuid, $url);
        $this->assertSame($url, $category->fresh()->sellerProductsUrl());
    }
}
