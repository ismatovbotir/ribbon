<?php

namespace Tests\Feature;

use App\Livewire\Sellers\Products\Create;
use App\Livewire\Sellers\Products\Edit;
use App\Models\Brand;
use App\Models\Category;
use App\Models\City;
use App\Models\Country;
use App\Models\Product;
use App\Models\Region;
use App\Models\Seller;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\ProductModelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** A device needs a model name; the same brand, model and specifications can't be listed twice. */
class ProductModelTest extends TestCase
{
    use RefreshDatabase;

    private Seller $seller;

    private Category $devices;

    private Brand $zebra;

    protected function setUp(): void
    {
        parent::setUp();

        Brand::create(['name' => 'No Brand']);
        $this->zebra = Brand::create(['name' => 'Zebra']);
        $this->seller = $this->seller('one');

        $this->devices = Category::create([
            'name' => array_fill_keys(config('ribbon.locales'), 'Devices'),
            'slug' => array_fill_keys(config('ribbon.locales'), 'devices'),
            'is_active' => true,
            'requires_subscription' => false,
        ]);
        DB::table('categories')->where('id', $this->devices->id)->update(['requires_model' => true]);
        $this->devices->refresh();
        // A brand is offered only in the categories it is matched to.
        $this->zebra->categories()->sync([$this->devices->id]);
    }

    private function seller(string $key): Seller
    {
        $names = array_fill_keys(config('ribbon.locales'), 'X');
        $country = Country::first() ?? Country::create(['name' => $names]);
        $region = Region::first() ?? Region::create(['country_id' => $country->id, 'name' => $names]);
        $city = City::first() ?? City::create(['region_id' => $region->id, 'name' => $names]);

        $seller = Seller::register(
            ['name' => "Seller $key", 'address' => 'A', 'country_id' => $country->id, 'region_id' => $region->id, 'city_id' => $city->id, 'vat_number' => '30012345'.strlen($key), 'phone' => '+998901234567'],
            ['name' => 'Owner', 'email' => "$key@example.test", 'password' => 'password', 'locale' => 'en'],
        );
        $seller->forceFill(['status' => 'approved'])->save();

        return $seller->fresh();
    }

    private function form(?Seller $seller = null, ?Category $category = null)
    {
        return Livewire::actingAs(($seller ?? $this->seller)->users()->firstOrFail())
            ->test(Create::class)
            ->set('categoryId', ($category ?? $this->devices)->id)
            ->set('brandId', $this->zebra->id)
            ->set('pcsPrice', '1500');
    }

    public function test_the_model_is_required_where_the_category_asks_for_it(): void
    {
        $this->form()->call('save')->assertHasErrors(['model' => 'required']);
        $this->assertSame(0, Product::count());

        $plain = Category::create([
            'name' => array_fill_keys(config('ribbon.locales'), 'Plain'),
            'slug' => array_fill_keys(config('ribbon.locales'), 'plain'),
            'is_active' => true,
            'requires_subscription' => false,
        ]);
        $this->zebra->categories()->syncWithoutDetaching([$plain->id]);

        $this->form(category: $plain)->set('model', 'ZT411')->call('save')->assertHasNoErrors();
        // Not asked there, so not stored and not in the title.
        $this->assertNull(Product::sole()->model);
        $this->assertSame('Zebra', Product::sole()->name);
    }

    public function test_the_model_follows_the_brand_in_the_title_and_the_form_shows_the_field(): void
    {
        $this->form()->assertSeeHtml('id="field-model"')
            ->set('model', '  ZT411 ')->set('nameExtra', 'kit')
            ->call('save')->assertHasNoErrors();

        $product = Product::sole();
        $this->assertSame('ZT411', $product->model);
        $this->assertSame('Zebra ZT411 kit', $product->name);
        $this->assertSame('zebra-zt411', $product->slug['en']);
        $this->assertSame('Zebra ZT411 kit', $product->load('brand', 'parameterValues')->localizedName('ru'));
    }

    public function test_the_same_brand_model_and_specifications_cannot_be_listed_twice(): void
    {
        $this->form()->set('model', 'ZT411')->call('save')->assertHasNoErrors();
        $first = Product::sole();

        $this->form()->set('model', 'ZT411')->call('save')
            ->assertHasErrors('model')
            ->assertSee(__('sellers.products.model.duplicate', ['name' => $first->name]));
        $this->assertSame(1, Product::count());

        // Another model, and another company with the same model, are fine.
        $this->form()->set('model', 'ZT421')->call('save')->assertHasNoErrors();
        $this->form($this->seller('two'))->set('model', 'ZT411')->call('save')->assertHasNoErrors();
        $this->assertSame(3, Product::count());
    }

    public function test_editing_keeps_the_rule_and_renames_the_product(): void
    {
        $this->form()->set('model', 'ZT411')->call('save')->assertHasNoErrors();
        $this->form()->set('model', 'ZT421')->call('save')->assertHasNoErrors();
        $second = Product::where('model', 'ZT421')->sole();

        $edit = Livewire::actingAs($this->seller->users()->firstOrFail())->test(Edit::class, ['product' => $second]);

        $edit->set('model', 'ZT411')->call('saveSpecifications')->assertHasErrors('model');
        $edit->set('model', '')->call('saveSpecifications')->assertHasErrors(['model' => 'required']);
        $edit->set('model', 'ZT231')->call('saveSpecifications')->assertHasNoErrors();

        $this->assertSame('Zebra ZT231', $second->fresh()->name);
        // Saving a product again does not collide with itself.
        $edit->call('saveSpecifications')->assertHasNoErrors();
    }

    public function test_devices_ask_for_a_model_and_old_ones_take_it_from_the_extra_text(): void
    {
        $this->seed(CatalogSeeder::class);

        $this->assertEqualsCanonicalizing(
            ProductModelSeeder::CATEGORIES,
            Category::where('requires_model', true)->where('id', '!=', $this->devices->id)->pluck('name')->map(fn ($name) => $name['en'])->all(),
        );

        $printers = Category::where('name->en', 'Label printers')->sole();
        $old = Product::create([
            'seller_id' => $this->seller->id, 'category_id' => $printers->id, 'brand_id' => $this->zebra->id,
            'name' => 'Zebra ZD421', 'name_extra' => 'ZD421', 'slug' => array_fill_keys(config('ribbon.locales'), 'zebra-zd421'),
        ]);

        ProductModelSeeder::apply();
        ProductModelSeeder::apply();

        $this->assertSame('ZD421', $old->fresh()->model);
        $this->assertNull($old->fresh()->name_extra);
        $this->assertSame('zebra-zd421', $old->fresh()->slug['en']);
    }
}
