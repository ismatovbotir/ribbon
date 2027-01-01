<?php

namespace Tests\Feature;

use App\Livewire\Admin\Brands\Index as AdminBrands;
use App\Livewire\Sellers\Products\Create;
use App\Models\Brand;
use App\Models\Category;
use App\Models\City;
use App\Models\Country;
use App\Models\Region;
use App\Models\Role;
use App\Models\Seller;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BrandCategoryMatchingTest extends TestCase
{
    use RefreshDatabase;

    private Category $ribbons;

    private Category $printers;

    protected function setUp(): void
    {
        parent::setUp();

        Brand::firstOrCreate(['name' => Brand::NO_BRAND]);
        $this->ribbons = $this->category('ribbons');
        $this->printers = $this->category('printers');
    }

    private function category(string $slug): Category
    {
        return Category::create([
            'name' => array_fill_keys(config('ribbon.locales'), ucfirst($slug)),
            'slug' => array_fill_keys(config('ribbon.locales'), $slug),
            'is_active' => true,
            'requires_subscription' => false,
        ]);
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->roles()->attach(Role::where('slug', 'super-admin')->firstOrFail());

        return $admin;
    }

    private function sellerOwner(): User
    {
        $names = array_fill_keys(config('ribbon.locales'), 'X');
        $country = Country::create(['name' => $names]);
        $region = Region::create(['country_id' => $country->id, 'name' => $names]);
        $city = City::create(['region_id' => $region->id, 'name' => $names]);
        $seller = Seller::register(
            ['name' => 'Seller', 'address' => 'A', 'country_id' => $country->id, 'region_id' => $region->id,
                'city_id' => $city->id, 'vat_number' => '200100001', 'phone' => '+998901234561'],
            ['name' => 'Owner', 'email' => 'owner@example.test', 'password' => 'password', 'locale' => 'uz'],
        );
        $seller->forceFill(['status' => 'approved'])->save();

        return $seller->users()->firstOrFail();
    }

    public function test_an_admin_matches_a_brand_with_categories(): void
    {
        Livewire::actingAs($this->admin())->test(AdminBrands::class)
            ->call('openCreate')
            ->set('name', 'Armor')
            ->set('categoryIds', [(string) $this->ribbons->id, '999999'])
            ->call('saveBrand')
            ->assertHasErrors(['categoryIds.1'])
            ->set('categoryIds', [(string) $this->ribbons->id])
            ->call('saveBrand')
            ->assertHasNoErrors();

        $armor = Brand::where('name', 'Armor')->firstOrFail();
        $this->assertSame([$this->ribbons->id], $armor->categories()->pluck('categories.id')->all());

        Livewire::actingAs($this->admin())->test(AdminBrands::class)
            ->call('startEdit', $armor->id)
            ->assertSet('categoryIds', [(string) $this->ribbons->id])
            ->set('categoryIds', [(string) $this->ribbons->id, (string) $this->printers->id])
            ->call('saveBrand')
            ->assertHasNoErrors();

        $this->assertCount(2, $armor->categories()->get());
    }

    public function test_a_seller_is_offered_only_the_brands_of_the_chosen_category(): void
    {
        $armor = Brand::create(['name' => 'Armor']);
        $armor->categories()->sync([$this->ribbons->id]);
        $zebra = Brand::create(['name' => 'Zebra']);
        $zebra->categories()->sync([$this->printers->id]);
        $generic = Brand::create(['name' => 'Generic']); // no categories: offered nowhere

        $this->assertSame([Brand::NO_BRAND, 'Armor'], Brand::forCategory($this->ribbons->id)->pluck('name')->all());
        $this->assertSame([Brand::NO_BRAND, 'Zebra'], Brand::forCategory($this->printers->id)->pluck('name')->all());
        $this->assertSame([Brand::NO_BRAND], Brand::forCategory(null)->pluck('name')->all());
        // A product keeps its brand selectable after the matching changed.
        $this->assertTrue(Brand::forCategory($this->ribbons->id, $zebra->id)->contains('id', $zebra->id));

        $form = Livewire::actingAs($this->sellerOwner())->test(Create::class)
            ->set('categoryId', $this->ribbons->id)
            ->set('brandId', $armor->id);

        // Switching the category drops a brand that isn't offered there.
        $form->set('categoryId', $this->printers->id)->assertSet('brandId', Brand::noBrandId());

        // A brand of another category sent by a tampered request is refused.
        $form->set('brandId', $armor->id)->call('nextStep')->assertHasErrors(['brandId']);
        // So is a brand matched to no category.
        $form->set('brandId', $generic->id)->call('nextStep')->assertHasErrors(['brandId']);
        $form->set('brandId', $zebra->id)->call('nextStep')->assertHasNoErrors(['brandId']);
    }

    public function test_a_sellers_own_brand_is_ticked_for_every_category(): void
    {
        $this->sellerOwner();
        $seller = Seller::query()->firstOrFail();
        $brand = Brand::create(['name' => 'Own Mark', 'seller_id' => $seller->id]);

        $this->assertEqualsCanonicalizing(Category::pluck('id')->all(), $brand->categories()->pluck('categories.id')->all());

        // A category added later is ticked too.
        $new = Category::create(['name' => array_fill_keys(config('ribbon.locales'), 'New'), 'slug' => array_fill_keys(config('ribbon.locales'), 'new-cat'), 'is_active' => true]);
        $this->assertTrue($brand->categories()->whereKey($new->id)->exists());

        // Still never offered to another company.
        $this->assertFalse(Brand::forCategory($new->id)->contains('id', $brand->id));
    }
}
