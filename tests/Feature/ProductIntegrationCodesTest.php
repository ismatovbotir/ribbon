<?php

namespace Tests\Feature;

use App\Livewire\Sellers\Products\Edit;
use App\Models\Brand;
use App\Models\Category;
use App\Models\City;
use App\Models\Country;
use App\Models\Product;
use App\Models\Region;
use App\Models\Seller;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Optional integration codes on a seller's product (Integration tab). */
class ProductIntegrationCodesTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    private int $cityId;

    protected function setUp(): void
    {
        parent::setUp();

        $names = array_fill_keys(config('ribbon.locales'), 'X');
        $country = Country::create(['name' => $names]);
        $region = Region::create(['country_id' => $country->id, 'name' => $names]);
        $this->cityId = City::create(['region_id' => $region->id, 'name' => $names])->id;
        Brand::first() ?? Brand::create(['name' => Brand::NO_BRAND]);
        $this->category = Category::create(['name' => $names, 'slug' => array_fill_keys(config('ribbon.locales'), 'ribbons'), 'is_active' => true, 'requires_subscription' => false]);
    }

    private function seller(string $tag): Seller
    {
        $city = City::with('region')->findOrFail($this->cityId);
        $seller = Seller::register(
            ['name' => "Seller $tag", 'address' => 'A', 'country_id' => $city->region->country_id, 'region_id' => $city->region_id,
                'city_id' => $city->id, 'vat_number' => '20010000'.$tag, 'phone' => '+99890123456'.$tag],
            ['name' => 'Owner', 'email' => "owner$tag@example.test", 'password' => 'password', 'locale' => 'uz'],
        );
        $seller->forceFill(['status' => 'approved'])->save();

        return $seller;
    }

    private function product(Seller $seller, string $tag): Product
    {
        return Product::create([
            'seller_id' => $seller->id, 'category_id' => $this->category->id, 'brand_id' => Brand::noBrandId(),
            'name' => "P $tag", 'slug' => array_fill_keys(config('ribbon.locales'), "p-$tag"), 'status' => 'approved',
        ]);
    }

    private function form(Product $product)
    {
        return Livewire::actingAs($product->seller->users()->firstOrFail())->test(Edit::class, ['product' => $product]);
    }

    public function test_codes_are_optional_and_saved_with_their_exact_lengths(): void
    {
        $product = $this->product($this->seller('1'), 'a');

        $this->form($product)->call('saveIntegration')->assertHasNoErrors();

        $this->form($product)
            ->set('classCode', '1234567890')->set('packageCode', '1234567')
            ->call('saveIntegration')->assertHasErrors(['classCode', 'packageCode']);

        $this->form($product)
            ->set('erpCode', ' ERP-001 ')->set('accCode', '41.01')->set('classCode', '08471001001000000')->set('packageCode', '123456789')
            ->call('saveIntegration')->assertHasNoErrors();

        $this->assertSame(['ERP-001', '41.01', '08471001001000000', '123456789'], array_values($product->fresh()->only(['erp_code', 'acc_code', 'class_code', 'package_code'])));

        // Emptied again: stored as null, not as an empty string.
        $this->form($product)->set('erpCode', '')->set('classCode', '')->call('saveIntegration')->assertHasNoErrors();
        $this->assertNull($product->fresh()->erp_code);
        $this->assertNull($product->fresh()->class_code);
    }

    public function test_an_erp_code_is_unique_inside_one_company_only(): void
    {
        $first = $this->seller('1');
        $a = $this->product($first, 'a');
        $b = $this->product($first, 'b');
        $other = $this->product($this->seller('2'), 'c');

        $this->form($a)->set('erpCode', 'ERP-001')->call('saveIntegration')->assertHasNoErrors();
        $this->form($a)->set('erpCode', 'ERP-001')->call('saveIntegration')->assertHasNoErrors(); // its own code
        $this->form($b)->set('erpCode', 'ERP-001')->call('saveIntegration')->assertHasErrors(['erpCode']);
        $this->form($other)->set('erpCode', 'ERP-001')->call('saveIntegration')->assertHasNoErrors();

        // Several products of one company may all have no ERP code.
        $this->form($b)->set('erpCode', '')->call('saveIntegration')->assertHasNoErrors();
        $this->form($this->product($first, 'd'))->call('saveIntegration')->assertHasNoErrors();
    }

    public function test_buyers_never_see_the_codes(): void
    {
        $product = $this->product($this->seller('1'), 'a');
        $product->prices()->updateOrCreate(['unit' => 'pcs'], ['qty_in_pcs' => 1, 'price' => 1000, 'is_vitrin' => true]);
        $product->update(['erp_code' => 'ERP-SECRET-1', 'acc_code' => 'ACC-SECRET-2', 'class_code' => '08471001001000000', 'package_code' => '987654321']);

        $this->get('/products/'.$product->slug['uz'])->assertOk()
            ->assertDontSee('ERP-SECRET-1')->assertDontSee('ACC-SECRET-2')->assertDontSee('08471001001000000')->assertDontSee('987654321');
    }
}
