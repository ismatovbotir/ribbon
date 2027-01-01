<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\CategoryParameter;
use App\Models\City;
use App\Models\Country;
use App\Models\Product;
use App\Models\Region;
use App\Models\Seller;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\PrinterFormSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The label printer form: lists, a print method, ribbon fields only for ribbon printers. */
class PrinterFormTest extends TestCase
{
    use RefreshDatabase;

    private Category $printers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CatalogSeeder::class);
        $this->printers = Category::where('name->en', PrinterFormSeeder::CATEGORY)->sole();
    }

    private function field(string $name): CategoryParameter
    {
        return $this->printers->parameters()->with('options')->where('name->en', $name)->sole();
    }

    public function test_class_and_resolution_are_lists(): void
    {
        $this->assertSame(CategoryParameter::INPUT_DROPDOWN, $this->field('Class')->input_style);
        $this->assertSame(CategoryParameter::INPUT_DROPDOWN, $this->field('Resolution')->input_style);
    }

    public function test_resolution_is_tiniqlik_in_uzbek(): void
    {
        $this->assertSame('Tiniqlik', $this->field('Resolution')->name['uz']);

        DB::table('category_parameters')->where('name->en', 'Resolution')
            ->update(['name' => json_encode(['uz' => 'Rezolyutsiya', 'ru' => 'Разрешение', 'en' => 'Resolution'], JSON_UNESCAPED_UNICODE)]);

        PrinterFormSeeder::apply();

        $this->assertSame(['Tiniqlik'], DB::table('category_parameters')->where('name->en', 'Resolution')->pluck('name')->map(fn ($name) => json_decode($name, true)['uz'])->unique()->all());
        $this->assertSame('Разрешение', $this->field('Resolution')->name['ru']);
    }

    public function test_print_method_is_required_and_starts_on_thermal_transfer(): void
    {
        $method = $this->field(PrinterFormSeeder::PRINT_METHOD);

        $this->assertSame('select_single', $method->type);
        $this->assertSame(CategoryParameter::INPUT_DROPDOWN, $method->input_style);
        $this->assertTrue((bool) $method->is_required);
        $this->assertTrue((bool) $method->is_filterable);
        $this->assertSame(['Thermal transfer', 'Direct thermal'], $method->options->sortBy('sort_order')->pluck('value.en')->all());
        $this->assertSame(['Thermal transfer'], $method->options->where('is_default', true)->pluck('value.en')->all());
    }

    public function test_ribbon_fields_show_only_for_a_printer_that_takes_a_ribbon(): void
    {
        $method = $this->field(PrinterFormSeeder::PRINT_METHOD);
        $transfer = (string) $method->options->firstWhere('value.en', 'Thermal transfer')->id;
        $direct = (string) $method->options->firstWhere('value.en', 'Direct thermal')->id;
        $siblings = $this->printers->parameters()->with('options')->get();

        foreach (PrinterFormSeeder::RIBBON_FIELDS as $name) {
            $field = $this->field($name);

            $this->assertTrue($field->appliesTo($siblings, [$method->id => $transfer]), $name);
            $this->assertFalse($field->appliesTo($siblings, [$method->id => $direct]), $name);
        }

        $this->assertTrue($this->field('Max media roll OD')->appliesTo($siblings, [$method->id => $direct]));
    }

    public function test_the_ribbon_ink_side_is_not_asked(): void
    {
        $this->assertFalse((bool) $this->printers->allParameters()->where('name->en', PrinterFormSeeder::INK_SIDE)->sole()->is_active);
        $this->assertSame(0, $this->printers->parameters()->where('name->en', PrinterFormSeeder::INK_SIDE)->count());
    }

    public function test_the_form_order(): void
    {
        $inForm = $this->printers->parameters()->reorder('form_order')->get()->groupBy('group_code')
            ->map(fn ($fields) => $fields->pluck('name.en')->all())->all();

        $this->assertSame(PrinterFormSeeder::LAYOUT, $inForm);
    }

    public function test_running_again_changes_nothing_and_old_printers_become_thermal_transfer(): void
    {
        $method = $this->field(PrinterFormSeeder::PRINT_METHOD);
        $productId = $this->product();

        PrinterFormSeeder::apply();
        PrinterFormSeeder::apply();

        $this->assertSame(1, $this->printers->parameters()->where('name->en', PrinterFormSeeder::PRINT_METHOD)->count());
        $this->assertSame(2, $method->options()->count());

        $valueIds = DB::table('product_parameter_values')->where('product_id', $productId)->where('category_parameter_id', $method->id)->pluck('id');
        $this->assertCount(1, $valueIds);
        $this->assertSame(
            [$method->options->firstWhere('value.en', 'Thermal transfer')->id],
            DB::table('product_parameter_value_options')->whereIn('product_parameter_value_id', $valueIds)->pluck('category_parameter_option_id')->all(),
        );
    }

    public function test_tick_boxes_from_the_first_version_become_one_answer(): void
    {
        $method = $this->field(PrinterFormSeeder::PRINT_METHOD);
        $productId = $this->product();
        PrinterFormSeeder::apply();

        // As the first version left it: tick boxes, this printer with both ticked.
        DB::table('category_parameters')->where('id', $method->id)->update(['type' => 'select_multiple', 'input_style' => null]);
        $valueId = DB::table('product_parameter_values')->where('product_id', $productId)->where('category_parameter_id', $method->id)->value('id');
        DB::table('product_parameter_value_options')->insert([
            'product_parameter_value_id' => $valueId,
            'category_parameter_option_id' => $method->options->firstWhere('value.en', 'Direct thermal')->id,
        ]);

        PrinterFormSeeder::apply();

        $this->assertSame('select_single', $method->fresh()->type);
        $this->assertSame(
            [$method->options->firstWhere('value.en', 'Thermal transfer')->id],
            DB::table('product_parameter_value_options')->where('product_parameter_value_id', $valueId)->pluck('category_parameter_option_id')->all(),
        );
    }

    private function product(): string
    {
        $names = array_fill_keys(config('ribbon.locales'), 'X');
        $country = Country::create(['name' => $names]);
        $region = Region::create(['country_id' => $country->id, 'name' => $names]);
        $city = City::create(['region_id' => $region->id, 'name' => $names]);

        $seller = Seller::register(
            ['name' => 'Printer Co', 'address' => 'A', 'country_id' => $country->id, 'region_id' => $region->id, 'city_id' => $city->id, 'vat_number' => '300123456', 'phone' => '+998711234567'],
            ['name' => 'Owner', 'email' => 'printers@example.test', 'password' => 'password', 'locale' => 'en'],
        );

        return Product::create([
            'seller_id' => $seller->id, 'category_id' => $this->printers->id,
            'name' => 'Old printer', 'slug' => ['uz' => 'old-uz', 'ru' => 'old-ru', 'en' => 'old-en'], 'status' => 'approved',
        ])->id;
    }
}
