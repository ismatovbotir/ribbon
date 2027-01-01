<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\City;
use App\Models\Country;
use App\Models\Product;
use App\Models\Region;
use App\Models\Seller;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\SoftwareRemovalSeeder;
use Database\Seeders\SparePartsRemovalSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Ribbon no longer lists printheads or spare parts. */
class SparePartsRemovalTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_fresh_catalog_has_no_spare_parts_category(): void
    {
        $this->seed(CatalogSeeder::class);

        $this->assertSame(0, Category::where('name->en', SparePartsRemovalSeeder::CATEGORY)->count());
        $this->assertSame(7, Category::count());
    }

    public function test_the_category_goes_with_its_fields_products_and_pictures(): void
    {
        Storage::fake('public');
        $this->seed(CatalogSeeder::class);

        $names = array_fill_keys(config('ribbon.locales'), SparePartsRemovalSeeder::CATEGORY);
        $spare = Category::create(['name' => $names, 'slug' => array_fill_keys(config('ribbon.locales'), 'spare'), 'is_active' => true, 'requires_subscription' => true]);
        $field = $spare->parameters()->create(['name' => $names, 'type' => 'text', 'sort_order' => 1]);
        $brand = Brand::first() ?? Brand::create(['name' => 'No Brand']);
        DB::table('brand_category')->insert(['brand_id' => $brand->id, 'category_id' => $spare->id]);

        $seller = $this->seller();
        $gone = $this->product($seller, $spare, 'Printhead');
        $gone->parameterValues()->create(['category_parameter_id' => $field->id, 'value_text' => 'ZT411']);
        Storage::disk('public')->put('products/head.jpg', 'x');
        DB::table('product_images')->insert(['product_id' => $gone->id, 'path' => 'products/head.jpg', 'sort_order' => 1]);

        $kept = $this->product($seller, Category::where('name->en', 'Accessories')->sole(), 'Rewinder');

        SparePartsRemovalSeeder::apply();
        SparePartsRemovalSeeder::apply();

        $this->assertNull(Category::find($spare->id));
        $this->assertNull(Product::find($gone->id));
        $this->assertSame(0, DB::table('category_parameters')->where('category_id', $spare->id)->count());
        $this->assertSame(0, DB::table('brand_category')->where('category_id', $spare->id)->count());
        $this->assertSame(0, DB::table('product_parameter_values')->where('product_id', $gone->id)->count());
        $this->assertSame(0, DB::table('product_prices')->where('product_id', $gone->id)->count());
        Storage::disk('public')->assertMissing('products/head.jpg');
        // Nothing else is touched.
        $this->assertNotNull(Product::find($kept->id));
        $this->assertSame(7, Category::count());

        $this->get('/catalog/spare')->assertNotFound();
    }

    public function test_the_software_category_is_gone_too(): void
    {
        $this->seed(CatalogSeeder::class);
        $this->assertSame(0, Category::where('name->en', SoftwareRemovalSeeder::CATEGORY)->count());

        $names = array_fill_keys(config('ribbon.locales'), SoftwareRemovalSeeder::CATEGORY);
        $software = Category::create(['name' => $names, 'slug' => array_fill_keys(config('ribbon.locales'), 'software'), 'is_active' => true, 'requires_subscription' => true]);
        $gone = $this->product($this->seller(), $software, 'BarTender');
        $brands = Brand::count();

        SoftwareRemovalSeeder::apply();
        SoftwareRemovalSeeder::apply();

        $this->assertNull(Category::find($software->id));
        $this->assertNull(Product::find($gone->id));
        $this->assertSame($brands, Brand::count());
        $this->assertSame(7, Category::count());
        $this->get('/catalog/software')->assertNotFound();
    }

    private function product(Seller $seller, Category $category, string $name): Product
    {
        return Product::create([
            'seller_id' => $seller->id, 'category_id' => $category->id, 'brand_id' => Brand::first()->id,
            'name' => $name, 'slug' => array_fill_keys(config('ribbon.locales'), strtolower($name)), 'status' => 'approved',
        ]);
    }

    private function seller(): Seller
    {
        $names = array_fill_keys(config('ribbon.locales'), 'X');
        $country = Country::create(['name' => $names]);
        $region = Region::create(['country_id' => $country->id, 'name' => $names]);
        $city = City::create(['region_id' => $region->id, 'name' => $names]);

        return Seller::register(
            ['name' => 'Parts Co', 'address' => 'A', 'country_id' => $country->id, 'region_id' => $region->id, 'city_id' => $city->id, 'vat_number' => '300123456', 'phone' => '+998711234567'],
            ['name' => 'Owner', 'email' => 'parts@example.test', 'password' => 'password', 'locale' => 'en'],
        );
    }
}
