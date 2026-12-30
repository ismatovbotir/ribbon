<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\CategoryParameter;
use App\Models\City;
use App\Models\Country;
use App\Models\Product;
use App\Models\ProductParameterValue;
use App\Models\Region;
use App\Models\Seller;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\PrinterCategoryMergeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Desktop and industrial printers become one category with a "Class" choice. */
class PrinterCategoryMergeTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_fresh_catalog_has_one_printer_category_with_a_required_class(): void
    {
        $this->seed(CatalogSeeder::class);

        $this->assertSame(0, Category::whereIn('name->en', ['Desktop TT printers', 'Industrial TT printers'])->count());

        $printers = Category::where('name->en', 'Label printers')->sole();
        $class = $printers->parameters()->with('options')->get()->first();

        $this->assertSame('Class', $class->name['en']);
        $this->assertTrue((bool) $class->is_required);
        $this->assertSame(['Desktop', 'Industrial', 'Mobile'], $class->options->sortBy('sort_order')->pluck('value.en')->all());
        // The decisions made for printer fields still apply.
        $this->assertSame(1, $printers->parameters()->where('name->en', 'RFID')->count());
    }

    public function test_products_of_both_old_categories_move_with_their_values_and_class(): void
    {
        [$desktop, $industrial] = $this->oldCategories();
        $brand = Brand::create(['name' => 'Zebra']);
        DB::table('brand_category')->insert([
            ['brand_id' => $brand->id, 'category_id' => $desktop->id],
            ['brand_id' => $brand->id, 'category_id' => $industrial->id],
        ]);

        $small = $this->product($desktop, $brand, '203 dpi');
        $big = $this->product($industrial, $brand, '300 dpi');

        PrinterCategoryMergeSeeder::apply();
        PrinterCategoryMergeSeeder::apply(); // safe to run twice

        $printers = Category::where('name->en', 'Label printers')->sole();
        $this->assertSame($desktop->id, $printers->id);
        $this->assertNull(Category::find($industrial->id));
        $this->assertSame([$printers->id], Product::pluck('category_id')->unique()->values()->all());
        $this->assertSame(1, DB::table('brand_category')->where('brand_id', $brand->id)->count());

        $this->assertSame(['Class' => 'Desktop', 'Resolution' => '203 dpi'], $this->valuesOf($small));
        $this->assertSame(['Class' => 'Industrial', 'Resolution' => '300 dpi'], $this->valuesOf($big));

        // Old storefront addresses lead to the merged category.
        $this->assertContains('industrial-en', $printers->old_slugs);
        $this->get('/catalog/industrial-en')->assertRedirect();
    }

    /** @return array{0: Category, 1: Category} */
    private function oldCategories(): array
    {
        $made = [];

        foreach (['Desktop TT printers' => 'desktop', 'Industrial TT printers' => 'industrial'] as $name => $slug) {
            $category = Category::create([
                'name' => ['uz' => $name, 'ru' => $name, 'en' => $name],
                'slug' => ['uz' => "$slug-uz", 'ru' => "$slug-ru", 'en' => "$slug-en"],
                'is_active' => true, 'requires_subscription' => true, 'sort_order' => count($made) + 1,
            ]);
            $resolution = CategoryParameter::create([
                'category_id' => $category->id, 'name' => ['uz' => 'Resolution', 'ru' => 'Resolution', 'en' => 'Resolution'],
                'type' => 'select_single', 'is_required' => true, 'is_filterable' => true, 'sort_order' => 1,
            ]);

            foreach (['203 dpi', '300 dpi'] as $index => $dpi) {
                $resolution->options()->create(['value' => ['uz' => $dpi, 'ru' => $dpi, 'en' => $dpi], 'sort_order' => $index]);
            }

            $made[] = $category;
        }

        return $made;
    }

    private function product(Category $category, Brand $brand, string $dpi): Product
    {
        static $n = 0;
        $n++;

        $seller = Seller::first() ?? $this->seller();
        $product = Product::create([
            'seller_id' => $seller->id, 'category_id' => $category->id, 'brand_id' => $brand->id,
            'name' => "Printer $n", 'slug' => ['uz' => "pr$n-uz", 'ru' => "pr$n-ru", 'en' => "pr$n-en"], 'status' => 'approved',
        ]);

        $parameter = $category->parameters()->where('name->en', 'Resolution')->sole();
        $value = ProductParameterValue::create(['product_id' => $product->id, 'category_parameter_id' => $parameter->id]);
        $value->options()->create(['category_parameter_option_id' => $parameter->options()->where('value->en', $dpi)->value('id')]);

        return $product;
    }

    private function seller(): Seller
    {
        $names = array_fill_keys(config('ribbon.locales'), 'X');
        $country = Country::create(['name' => $names]);
        $region = Region::create(['country_id' => $country->id, 'name' => $names]);
        $city = City::create(['region_id' => $region->id, 'name' => $names]);

        return Seller::register(
            ['name' => 'Printer Co', 'address' => 'A', 'country_id' => $country->id, 'region_id' => $region->id, 'city_id' => $city->id, 'vat_number' => '300123456', 'phone' => '+998711234567'],
            ['name' => 'Owner', 'email' => 'printers@example.test', 'password' => 'password', 'locale' => 'en'],
        );
    }

    /** @return array<string, string> */
    private function valuesOf(Product $product): array
    {
        return ProductParameterValue::where('product_id', $product->id)
            ->with(['categoryParameter', 'options.categoryParameterOption'])
            ->get()
            ->sortBy(fn (ProductParameterValue $value) => $value->categoryParameter->sort_order)
            ->mapWithKeys(fn (ProductParameterValue $value) => [
                $value->categoryParameter->name['en'] => $value->options->first()->categoryParameterOption->value['en'],
            ])
            ->all();
    }
}
