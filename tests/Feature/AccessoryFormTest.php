<?php

namespace Tests\Feature;

use App\Livewire\Sellers\Products\Create;
use App\Livewire\Sellers\Products\Edit;
use App\Livewire\Storefront\Products\Show;
use App\Models\Brand;
use App\Models\Category;
use App\Models\City;
use App\Models\Country;
use App\Models\Product;
use App\Models\Region;
use App\Models\Role;
use App\Models\Seller;
use App\Models\User;
use App\Services\AccessoryMatchService;
use Database\Seeders\AccessoryFormSeeder;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\ProductAddressSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/** Accessories: brand, model (optional), type, description and photos. */
class AccessoryFormTest extends TestCase
{
    use RefreshDatabase;

    private Category $accessories;

    private User $owner;

    private Brand $brand;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CatalogSeeder::class);
        $this->accessories = Category::where('name->en', AccessoryFormSeeder::CATEGORY)->sole();
        $this->owner = $this->owner('one');
        $this->brand = Brand::forCategory($this->accessories->id)->where('name', '!=', Brand::NO_BRAND)->firstOrFail();
    }

    private function owner(string $tag): User
    {
        $names = array_fill_keys(config('ribbon.locales'), 'X');
        $country = Country::firstOrCreate(['id' => 1], ['name' => $names]);
        $region = Region::firstOrCreate(['id' => 1], ['country_id' => $country->id, 'name' => $names]);
        $city = City::firstOrCreate(['id' => 1], ['region_id' => $region->id, 'name' => $names]);

        $seller = Seller::register(
            ['name' => "Co {$tag}", 'address' => 'A', 'country_id' => $country->id, 'region_id' => $region->id, 'city_id' => $city->id, 'vat_number' => '30012345'.strlen($tag), 'phone' => '+998711234567'],
            ['name' => 'Owner', 'email' => "{$tag}@example.test", 'password' => 'password', 'locale' => 'en'],
        );
        $seller->update(['status' => 'approved', 'subscription_paid_until' => now()->addMonth()]);

        return $seller->users()->firstOrFail();
    }

    private function typeId(string $answer): int
    {
        return $this->accessories->parameters()->where('name->en', AccessoryFormSeeder::TYPE)->sole()
            ->options->firstWhere('value.en', $answer)->id;
    }

    private function form(?User $user = null)
    {
        $type = $this->accessories->parameters()->where('name->en', AccessoryFormSeeder::TYPE)->sole();

        return Livewire::actingAs($user ?? $this->owner)->test(Create::class, ['category' => $this->accessories->sellerUuid()])
            ->set('brandId', $this->brand->id)
            ->set("parameterValues.{$type->id}", $this->typeId('Cable'))
            ->set('pcsPrice', '50000');
    }

    public function test_the_form_asks_only_the_type(): void
    {
        $inForm = $this->accessories->formGroups()->map(fn ($fields) => $fields->map(fn ($field) => $field->name['en'])->values()->all())->all();

        $this->assertSame(AccessoryFormSeeder::LAYOUT, $inForm);
        $this->assertSame(0, $this->accessories->parameters()->whereIn('name->en', AccessoryFormSeeder::DROPPED)->count());
        $this->assertSame(5, $this->accessories->allParameters()->whereIn('name->en', AccessoryFormSeeder::DROPPED)->count());
        $this->assertTrue($this->accessories->asksModel());
        $this->assertFalse((bool) $this->accessories->requires_model);
        $this->assertTrue((bool) $this->accessories->asks_description);

        AccessoryFormSeeder::apply();
        $this->assertSame(6, $this->accessories->allParameters()->count());
    }

    public function test_battery_and_printhead_are_types_and_other_stays_last(): void
    {
        AccessoryFormSeeder::apply();

        $answers = $this->accessories->parameters()->where('name->en', AccessoryFormSeeder::TYPE)->sole()
            ->options()->orderBy('sort_order')->get();

        $this->assertSame(12, $answers->count());
        $this->assertSame(['Cable', 'Stand', 'Battery', 'Thermal printhead', 'Cutter', 'Peeler', 'Other'], $answers->pluck('value.en')->slice(5)->values()->all());
        $this->assertSame('Batareya', $answers->firstWhere('value.en', 'Battery')->value['uz']);
    }

    public function test_the_form_shows_model_and_description_and_saves_without_them(): void
    {
        $this->form()->assertSee('field-model', false)->assertSee('field-description', false)
            ->call('save')->assertHasNoErrors();

        $product = Product::sole();
        $this->assertNull($product->model);
        $this->assertNull($product->description);
    }

    public function test_model_and_description_are_saved_as_plain_text_and_the_model_is_in_the_title(): void
    {
        $this->form()->set('model', ' RW-120 ')->set('description', " For 4-inch printers.\n<b>Metal</b> body. ")
            ->call('save')->assertHasNoErrors();

        $product = Product::sole();
        $this->assertSame('RW-120', $product->model);
        $this->assertSame("For 4-inch printers.\nMetal body.", $product->description);
        $this->assertStringContainsString('RW-120', $product->name);
    }

    public function test_a_description_longer_than_the_limit_is_refused(): void
    {
        $this->form()->set('description', str_repeat('a', Product::DESCRIPTION_MAX + 1))
            ->call('save')->assertHasErrors('description');
    }

    public function test_the_same_model_twice_is_refused_but_two_without_a_model_are_not(): void
    {
        $this->form()->call('save')->assertHasNoErrors();
        $this->form()->call('save')->assertHasNoErrors();

        $this->form()->set('model', 'RW-120')->call('save')->assertHasNoErrors();
        $this->form()->set('model', 'RW-120')->call('save')->assertHasErrors('model');
        $this->form($this->owner('two'))->set('model', 'RW-120')->call('save')->assertHasNoErrors();
    }

    public function test_a_category_that_does_not_ask_ignores_a_description(): void
    {
        $this->accessories->update(['asks_description' => false]);
        Category::whereKey($this->accessories->id)->update(['asks_description' => false]);

        $this->form()->set('description', 'hidden')->call('save')->assertHasNoErrors();

        $this->assertNull(Product::sole()->description);
    }

    public function test_the_owner_edits_the_description_and_another_seller_cannot(): void
    {
        $this->form()->set('model', 'RW-120')->call('save')->assertHasNoErrors();
        $product = Product::sole();

        Livewire::actingAs($this->owner)->test(Edit::class, ['product' => $product])
            ->set('description', 'New text')->call('saveSpecifications')->assertHasNoErrors();
        $this->assertSame('New text', $product->fresh()->description);

        Livewire::actingAs($this->owner('two'))->test(Edit::class, ['product' => $product])->assertStatus(404);
    }

    public function test_the_product_page_shows_the_description_escaped(): void
    {
        $this->form()->set('model', 'RW-120')->set('description', 'Fits 4" & 6" printers')->call('save')->assertHasNoErrors();
        $product = Product::sole();

        Livewire::test(Show::class, ['productSlug' => $product->slug[config('ribbon.locales')[0]]])
            ->assertSee('product-description-heading', false)
            ->assertSee('Fits 4&quot; &amp; 6&quot; printers', false);
    }

    public function test_a_long_enough_description_feeds_the_meta_description_and_json_ld_escaped(): void
    {
        $text = 'Spare cutter blade for "4-inch" label printers & kiosks';
        $this->form()->set('model', 'RW-120')->set('description', $text)->call('save')->assertHasNoErrors();

        $this->get('/products/'.Product::sole()->slug[config('ribbon.locales')[0]])->assertOk()
            ->assertSee('"description":"Spare cutter blade for \u00224-inch\u0022 label printers \u0026 kiosks"', false)
            ->assertSee('Spare cutter blade for &quot;4-inch&quot; label printers &amp; kiosks', false)
            ->assertDontSee($text, false);
    }

    // ---- Accessory type × device category (Super Admin's table)

    private function device(string $category, int $brandId): Product
    {
        static $n = 0;
        $n++;
        $device = Product::create([
            'seller_id' => $this->owner->sellers()->firstOrFail()->id, 'category_id' => Category::where('name->en', $category)->sole()->id,
            'brand_id' => $brandId, 'name' => "Device $n", 'slug' => array_fill_keys(config('ribbon.locales'), "device-$n"), 'status' => 'approved',
        ]);
        $device->prices()->updateOrCreate(['unit' => 'pcs'], ['qty_in_pcs' => 1, 'price' => 1000, 'is_vitrin' => true]);

        return $device;
    }

    public function test_a_device_page_shows_matched_accessories_of_its_brand_or_unbranded(): void
    {
        $printers = Category::where('name->en', 'Label printers')->sole();
        $other = Brand::forCategory($this->accessories->id)->where('name', '!=', Brand::NO_BRAND)->where('id', '!=', $this->brand->id)->firstOrFail();

        $this->form()->set('model', 'C-1')->call('save')->assertHasNoErrors();
        $this->form()->set('brandId', Brand::noBrandId())->set('model', 'C-2')->call('save')->assertHasNoErrors();
        $this->form()->set('brandId', $other->id)->set('model', 'C-3')->call('save')->assertHasNoErrors();
        $printer = $this->device('Label printers', $this->brand->id);

        // Nothing is ticked yet.
        $this->assertCount(0, AccessoryMatchService::accessoriesFor($printer));

        // A tampered pair (a ribbon category, an unknown option) is dropped.
        $ribbons = Category::where('requires_model', false)->whereKeyNot($this->accessories->id)->firstOrFail();
        AccessoryMatchService::sync([$this->typeId('Cable').':'.$printers->id, $this->typeId('Cable').':'.$ribbons->id, '999999:'.$printers->id, 'x']);
        $this->assertSame([$this->typeId('Cable').':'.$printers->id], AccessoryMatchService::pairKeys());

        $shown = AccessoryMatchService::accessoriesFor($printer);
        $this->assertSame(['C-1', 'C-2'], $shown->pluck('model')->all());

        // A scanner is not matched; an accessory says what it is for.
        $this->assertCount(0, AccessoryMatchService::accessoriesFor($this->device('Barcode scanners', $this->brand->id)));
        $this->assertSame(['Label printers'], AccessoryMatchService::categoriesFor($shown->first())->pluck('name.en')->all());
        $this->assertCount(0, AccessoryMatchService::categoriesFor($printer));

        Livewire::test(Show::class, ['productSlug' => $printer->slug[config('ribbon.locales')[0]]])
            ->assertSee('product-accessories-heading', false)->assertSee('C-1')->assertDontSee('C-3');
        Livewire::test(Show::class, ['productSlug' => $shown->first()->slug[config('ribbon.locales')[0]]])
            ->assertSee('product-used-with-heading', false);
    }

    public function test_only_the_super_admin_saves_the_accessory_table(): void
    {
        $printers = Category::where('name->en', 'Label printers')->sole();
        $admin = User::factory()->create();
        $admin->roles()->attach(Role::where('slug', 'super-admin')->firstOrFail());

        Livewire::actingAs($admin)->test(\App\Livewire\Admin\Compatibility\Show::class)
            ->assertSee(__('admin.compatibility.accessory_heading'))
            ->set('accessoryPairs', [$this->typeId('Battery').':'.$printers->id])
            ->call('save')->assertHasNoErrors();
        $this->assertSame([$this->typeId('Battery').':'.$printers->id], AccessoryMatchService::pairKeys());

        Livewire::actingAs($this->owner)->test(\App\Livewire\Admin\Compatibility\Show::class)->assertForbidden();
    }

    // ---- Short addresses (2027-01-01)

    public function test_the_address_keeps_brand_model_and_type_only_and_a_second_one_gets_a_number(): void
    {
        $this->form()->set('model', 'RW-120')->set('nameExtra', 'with a long extra text')->call('save')->assertHasNoErrors();
        $this->form($this->owner('two'))->set('model', 'RW-120')->call('save')->assertHasNoErrors();

        $base = Str::slug($this->brand->name.' RW-120 Cable');
        $this->assertSame([$base, $base.'-2'], Product::orderBy('created_at')->orderBy('id')->get()->map(fn ($product) => $product->slug['en'])->all());
        // The title still carries everything.
        $this->assertStringContainsString('with a long extra text', Product::orderBy('id')->first()->name);
    }

    public function test_an_old_address_forwards_for_good_and_is_not_given_to_another_product(): void
    {
        $this->form()->set('model', 'RW-120')->call('save')->assertHasNoErrors();
        $product = Product::sole();
        $first = $product->slug['uz'];

        Livewire::actingAs($this->owner)->test(Edit::class, ['product' => $product])
            ->set('model', 'RW-200')->call('saveSpecifications')->assertHasNoErrors();

        $product->refresh();
        $this->assertNotSame($first, $product->slug['uz']);
        $this->assertContains($first, $product->old_slugs);

        $this->get('/products/'.$first)->assertStatus(301)->assertRedirect(route('storefront.products.show', ['productSlug' => $product->slug['uz']]));
        $this->get('/products/'.$product->slug['uz'])->assertOk();
        $this->get('/products/never-existed')->assertNotFound();

        // The freed address still belongs to the first product.
        $this->form($this->owner('two'))->set('model', 'RW-120')->call('save')->assertHasNoErrors();
        $this->assertSame($first.'-2', Product::where('model', 'RW-120')->sole()->slug['uz']);
    }

    public function test_an_old_address_forward_keeps_the_language_and_the_campaign_tags(): void
    {
        $this->form()->set('model', 'RW-120')->call('save')->assertHasNoErrors();
        $product = Product::sole();
        $first = $product->slug['ru'];

        Livewire::actingAs($this->owner)->test(Edit::class, ['product' => $product])
            ->set('model', 'RW-200')->call('saveSpecifications')->assertHasNoErrors();

        $this->get('/products/'.$first.'?lang=ru&utm_source=telegram')->assertStatus(301)->assertRedirect(
            route('storefront.products.show', ['productSlug' => $product->fresh()->slug['ru'], 'lang' => 'ru', 'utm_source' => 'telegram'])
        );
    }

    public function test_listed_products_get_their_short_address_and_keep_the_long_one_forwarding(): void
    {
        $this->form()->set('model', 'RW-120')->call('save')->assertHasNoErrors();
        $product = Product::sole();
        $short = $product->slug;
        $long = array_map(fn ($slug) => $slug.'-every-field-in-the-address', $short);
        DB::table('products')->where('id', $product->id)->update(['slug' => json_encode($long), 'old_slugs' => null]);

        ProductAddressSeeder::apply();
        ProductAddressSeeder::apply();

        $product->refresh();
        $this->assertSame($short, $product->slug);
        $this->assertEqualsCanonicalizing(array_values(array_unique($long)), $product->old_slugs);
    }
}
