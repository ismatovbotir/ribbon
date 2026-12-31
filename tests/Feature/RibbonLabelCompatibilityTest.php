<?php

namespace Tests\Feature;

use App\Livewire\Admin\Compatibility\Show as CompatibilityShow;
use App\Models\Brand;
use App\Models\Category;
use App\Models\CategoryParameter;
use App\Models\CategoryParameterOption;
use App\Models\City;
use App\Models\Country;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductParameterValue;
use App\Models\ProductParameterValueOption;
use App\Models\Region;
use App\Models\Role;
use App\Models\Seller;
use App\Models\User;
use App\Services\RibbonLabelCompatibilityService;
use Database\Seeders\RecommendedCompatibilitySeeder;
use Database\Seeders\TextileCompatibilitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class RibbonLabelCompatibilityTest extends TestCase
{
    use RefreshDatabase;

    private Category $ribbons;

    private Category $labels;

    private CategoryParameter $type;

    private CategoryParameter $ribbonWidth;

    private CategoryParameter $material;

    private CategoryParameter $labelWidth;

    /** @var array<string, CategoryParameterOption> */
    private array $opt = [];

    private Seller $seller;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ribbons = $this->category('ribbons', false);
        $this->labels = $this->category('labels', true);

        $this->type = $this->parameter($this->ribbons, CategoryParameter::CODE_RIBBON_TYPE, 'select_single', ['Wax', 'Resin']);
        $this->ribbonWidth = $this->parameter($this->ribbons, CategoryParameter::CODE_RIBBON_WIDTH, 'number');
        $this->material = $this->parameter($this->labels, CategoryParameter::CODE_LABEL_MATERIAL, 'select_single', ['Vellum', 'PET']);
        $this->labelWidth = $this->parameter($this->labels, CategoryParameter::CODE_LABEL_WIDTH, 'number');

        $this->seller = $this->makeSeller();
    }

    private function category(string $key, bool $paid): Category
    {
        return Category::create([
            'name' => array_fill_keys(config('ribbon.locales'), ucfirst($key)),
            'slug' => array_fill_keys(config('ribbon.locales'), $key),
            'is_active' => true,
            'requires_subscription' => $paid,
        ]);
    }

    private function parameter(Category $category, string $code, string $type, array $options = []): CategoryParameter
    {
        $parameter = CategoryParameter::create([
            'category_id' => $category->id,
            'code' => $code,
            'name' => array_fill_keys(config('ribbon.locales'), $code),
            'type' => $type,
            'unit' => $type === 'number' ? 'mm' : null,
            'is_required' => true,
            'is_filterable' => true,
            'sort_order' => 1,
        ]);

        foreach ($options as $i => $value) {
            $this->opt[$value] = CategoryParameterOption::create([
                'category_parameter_id' => $parameter->id,
                'value' => array_fill_keys(config('ribbon.locales'), $value),
                'sort_order' => $i,
            ]);
        }

        return $parameter;
    }

    private function makeSeller(): Seller
    {
        $names = array_fill_keys(config('ribbon.locales'), 'X');
        $country = Country::create(['name' => $names]);
        $region = Region::create(['country_id' => $country->id, 'name' => $names]);
        $city = City::create(['region_id' => $region->id, 'name' => $names]);

        $seller = Seller::register(
            ['name' => 'Fit Seller', 'address' => 'A', 'country_id' => $country->id, 'region_id' => $region->id,
                'city_id' => $city->id, 'vat_number' => '300100', 'phone' => '+998901234567'],
            ['name' => 'Owner', 'email' => 'fit-owner@example.test', 'password' => 'password', 'locale' => 'uz'],
        );
        $seller->forceFill(['status' => 'approved', 'subscription_paid_until' => now()->addMonth()])->save();

        return $seller;
    }

    private function product(Category $category, string $key, CategoryParameter $select, string $option, CategoryParameter $width, int $mm, string $status = 'approved'): Product
    {
        $product = Product::create([
            'seller_id' => $this->seller->id,
            'category_id' => $category->id,
            'brand_id' => (Brand::first() ?? Brand::create(['name' => 'No Brand']))->id,
            'name' => $key,
            'slug' => array_fill_keys(config('ribbon.locales'), $key),
            'status' => 'pending',
        ]);
        $product->forceFill(['status' => $status])->save();

        $value = ProductParameterValue::create(['product_id' => $product->id, 'category_parameter_id' => $select->id]);
        ProductParameterValueOption::create(['product_parameter_value_id' => $value->id, 'category_parameter_option_id' => $this->opt[$option]->id]);
        ProductParameterValue::create(['product_id' => $product->id, 'category_parameter_id' => $width->id, 'value_number' => $mm]);

        return $product;
    }

    private function allow(string $type, string $material): void
    {
        RibbonLabelCompatibilityService::sync([$this->opt[$type]->id.':'.$this->opt[$material]->id]);
    }

    private function superAdmin(): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('slug', 'super-admin')->firstOrFail());

        return $user;
    }

    public function test_ribbon_lists_only_labels_allowed_by_matrix_and_not_wider(): void
    {
        $this->allow('Wax', 'Vellum');

        $ribbon = $this->product($this->ribbons, 'wax-110', $this->type, 'Wax', $this->ribbonWidth, 110);
        $fits = $this->product($this->labels, 'vellum-58', $this->material, 'Vellum', $this->labelWidth, 58);
        $wrongMaterial = $this->product($this->labels, 'pet-58', $this->material, 'PET', $this->labelWidth, 58);
        $tooWide = $this->product($this->labels, 'vellum-150', $this->material, 'Vellum', $this->labelWidth, 150);
        $pending = $this->product($this->labels, 'vellum-40', $this->material, 'Vellum', $this->labelWidth, 40, 'pending');

        $ids = RibbonLabelCompatibilityService::labelsFor($ribbon)->pluck('id')->all();

        $this->assertSame([$fits->id], $ids);
        $this->assertNotContains($wrongMaterial->id, $ids);
        $this->assertNotContains($tooWide->id, $ids);
        $this->assertNotContains($pending->id, $ids);
    }

    public function test_textile_labels_have_their_own_materials_and_share_the_places(): void
    {
        $textile = $this->category('textile', true);
        $textileMaterial = $this->parameter($textile, CategoryParameter::CODE_TEXTILE_MATERIAL, 'select_single', ['Nylon', 'Satin']);
        $textileWidth = $this->parameter($textile, CategoryParameter::CODE_TEXTILE_WIDTH, 'number');

        // Starting pairs: Resin with every textile material, only while there are none.
        TextileCompatibilitySeeder::apply();
        $this->assertSame(2, DB::table('ribbon_label_compatibility')->count());
        TextileCompatibilitySeeder::apply();
        $this->assertSame(2, DB::table('ribbon_label_compatibility')->count());

        RibbonLabelCompatibilityService::sync([
            $this->opt['Resin']->id.':'.$this->opt['Nylon']->id,
            $this->opt['Resin']->id.':'.$this->opt['PET']->id,
            // A material is never a ribbon type.
            $this->opt['Nylon']->id.':'.$this->opt['Satin']->id,
        ]);
        $this->assertSame(2, DB::table('ribbon_label_compatibility')->count());

        $resin = $this->product($this->ribbons, 'resin-60', $this->type, 'Resin', $this->ribbonWidth, 60);
        $wax = $this->product($this->ribbons, 'wax-60', $this->type, 'Wax', $this->ribbonWidth, 60);
        $narrow = $this->product($this->ribbons, 'resin-20', $this->type, 'Resin', $this->ribbonWidth, 20);
        $nylon = $this->product($textile, 'nylon-30', $textileMaterial, 'Nylon', $textileWidth, 30);
        $satin = $this->product($textile, 'satin-30', $textileMaterial, 'Satin', $textileWidth, 30);
        $wideNylon = $this->product($textile, 'nylon-80', $textileMaterial, 'Nylon', $textileWidth, 80);
        $pet = $this->product($this->labels, 'pet-58', $this->material, 'PET', $this->labelWidth, 58);

        // The ribbon page lists both kinds, TT labels first.
        $this->assertSame([$pet->id, $nylon->id], RibbonLabelCompatibilityService::labelsFor($resin)->pluck('id')->all());
        $this->assertSame([], RibbonLabelCompatibilityService::labelsFor($wax)->pluck('id')->all());

        // The textile label page lists ribbons of an allowed type that are wide enough.
        $ids = RibbonLabelCompatibilityService::ribbonsFor($nylon)->pluck('id')->all();
        $this->assertContains($resin->id, $ids);
        $this->assertNotContains($wax->id, $ids);
        $this->assertNotContains($narrow->id, $ids);
        $this->assertSame([], RibbonLabelCompatibilityService::ribbonsFor($satin)->pluck('id')->all());
        $this->assertSame([], RibbonLabelCompatibilityService::ribbonsFor($wideNylon)->pluck('id')->all());

        // With many of both, each kind gets half of the six places.
        foreach (range(1, 5) as $n) {
            $this->product($textile, "nylon-x$n", $textileMaterial, 'Nylon', $textileWidth, 25);
            $this->product($this->labels, "pet-x$n", $this->material, 'PET', $this->labelWidth, 25);
        }
        $shown = RibbonLabelCompatibilityService::labelsFor($resin);
        $this->assertSame([3, 3], [$shown->where('category_id', $this->labels->id)->count(), $shown->where('category_id', $textile->id)->count()]);

        // The admin page has one table per label category.
        Livewire::actingAs($this->superAdmin())->test(CompatibilityShow::class)
            ->assertSee('Nylon')->assertSee('PET')
            ->assertSee(__('admin.compatibility.matrix_heading_for', ['category' => $textile->name[app()->getLocale()]]));
    }

    public function test_recommended_pairs_are_added_without_removing_existing_ones(): void
    {
        // Wax + PET is not a recommended pair, but the Super Admin ticked it.
        $this->allow('Wax', 'PET');

        RecommendedCompatibilitySeeder::apply();
        RecommendedCompatibilitySeeder::apply();

        $pairs = DB::table('ribbon_label_compatibility')->get()
            ->map(fn ($row) => $row->ribbon_type_option_id.':'.$row->label_material_option_id)->sort()->values()->all();

        // This test's options: types Wax, Resin; materials Vellum, PET.
        $expected = collect([['Wax', 'PET'], ['Wax', 'Vellum'], ['Resin', 'PET']])
            ->map(fn ($pair) => $this->opt[$pair[0]]->id.':'.$this->opt[$pair[1]]->id)->sort()->values()->all();

        $this->assertSame($expected, $pairs);
    }

    public function test_label_lists_fitting_ribbons_as_inverse(): void
    {
        $this->allow('Resin', 'PET');

        $label = $this->product($this->labels, 'pet-100', $this->material, 'PET', $this->labelWidth, 100);
        $fits = $this->product($this->ribbons, 'resin-110', $this->type, 'Resin', $this->ribbonWidth, 110);
        $this->product($this->ribbons, 'resin-60', $this->type, 'Resin', $this->ribbonWidth, 60);
        $this->product($this->ribbons, 'wax-110', $this->type, 'Wax', $this->ribbonWidth, 110);

        $this->assertSame([$fits->id], RibbonLabelCompatibilityService::ribbonsFor($label)->pluck('id')->all());
    }

    public function test_paid_labels_hidden_when_subscription_lapsed(): void
    {
        $this->allow('Wax', 'Vellum');
        $ribbon = $this->product($this->ribbons, 'wax-110', $this->type, 'Wax', $this->ribbonWidth, 110);
        $this->product($this->labels, 'vellum-58', $this->material, 'Vellum', $this->labelWidth, 58);

        $this->seller->forceFill(['subscription_paid_until' => now()->subYear()])->save();

        $this->assertTrue(RibbonLabelCompatibilityService::labelsFor($ribbon->fresh())->isEmpty());
    }

    public function test_empty_matrix_shows_nothing(): void
    {
        $ribbon = $this->product($this->ribbons, 'wax-110', $this->type, 'Wax', $this->ribbonWidth, 110);
        $this->product($this->labels, 'vellum-58', $this->material, 'Vellum', $this->labelWidth, 58);

        $this->assertTrue(RibbonLabelCompatibilityService::labelsFor($ribbon)->isEmpty());
    }

    public function test_sync_drops_pairs_outside_the_coded_parameters(): void
    {
        $foreign = CategoryParameterOption::create([
            'category_parameter_id' => $this->ribbonWidth->id,
            'value' => array_fill_keys(config('ribbon.locales'), 'x'),
            'sort_order' => 9,
        ]);

        RibbonLabelCompatibilityService::sync([
            $this->opt['Wax']->id.':'.$this->opt['Vellum']->id,
            $foreign->id.':'.$this->opt['PET']->id,
            $this->opt['PET']->id.':'.$this->opt['Wax']->id,
            'garbage',
        ]);

        $this->assertSame([$this->opt['Wax']->id.':'.$this->opt['Vellum']->id], RibbonLabelCompatibilityService::pairKeys());
    }

    public function test_super_admin_saves_matrix(): void
    {
        $this->actingAs($this->superAdmin());

        Livewire::test(CompatibilityShow::class)
            ->assertOk()
            ->set('pairs', [$this->opt['Resin']->id.':'.$this->opt['PET']->id])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame([$this->opt['Resin']->id.':'.$this->opt['PET']->id], RibbonLabelCompatibilityService::pairKeys());
    }

    public function test_moderator_and_seller_cannot_open_or_save(): void
    {
        $role = Role::create(['type' => 'admin', 'name' => 'Mod', 'slug' => 'mod-'.uniqid(), 'is_super_admin' => false]);
        $role->permissions()->attach(Permission::firstOrCreate(['slug' => 'catalog.manage'], ['name' => 'catalog.manage']));
        $moderator = User::factory()->create();
        $moderator->roles()->attach($role);

        $this->actingAs($moderator);
        Livewire::test(CompatibilityShow::class)->assertForbidden();
        $this->get(route('admin.compatibility.show'))->assertForbidden();

        $this->actingAs($this->seller->users()->firstOrFail());
        Livewire::test(CompatibilityShow::class)->assertForbidden();
    }

    public function test_ribbon_product_page_shows_fitting_labels(): void
    {
        $this->allow('Wax', 'Vellum');
        $this->product($this->ribbons, 'wax-110', $this->type, 'Wax', $this->ribbonWidth, 110);
        $this->product($this->labels, 'vellum-58', $this->material, 'Vellum', $this->labelWidth, 58);

        $this->get(route('storefront.products.show', ['productSlug' => 'wax-110']))
            ->assertOk()
            ->assertSee(__('storefront.product_detail.fits_labels_heading'))
            ->assertSee('vellum-58');
    }
}
