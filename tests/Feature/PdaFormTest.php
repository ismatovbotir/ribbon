<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\CategoryParameter;
use App\Models\City;
use App\Models\Country;
use App\Models\Product;
use App\Models\Region;
use App\Models\Seller;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\PdaFormSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The PDA form: device type, Android version, RAM, storage; scanner 2D or 2D AI. */
class PdaFormTest extends TestCase
{
    use RefreshDatabase;

    private Category $pda;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CatalogSeeder::class);
        $this->pda = Category::where('name->en', PdaFormSeeder::CATEGORY)->sole();
    }

    private function field(string $name): CategoryParameter
    {
        return $this->pda->parameters()->with('options')->where('name->en', $name)->sole();
    }

    /** @return list<string> */
    private function answers(string $name): array
    {
        return $this->field($name)->options->sortBy('sort_order')->pluck('value.en')->values()->all();
    }

    public function test_one_section_in_the_agreed_order(): void
    {
        $inForm = $this->pda->formGroups()->map(fn ($fields) => $fields->map(fn ($field) => $field->name['en'])->values()->all())->all();

        $this->assertSame(PdaFormSeeder::LAYOUT, $inForm);
        $this->assertTrue((bool) $this->pda->requires_model);
    }

    public function test_the_operating_system_is_not_asked(): void
    {
        $this->assertSame(0, $this->pda->parameters()->where('name->en', 'Operating system')->count());
        $this->assertSame(1, $this->pda->allParameters()->where('name->en', 'Operating system')->count());
    }

    public function test_the_new_fields_are_required_lists(): void
    {
        $expected = [
            'Form factor' => ['Touch screen + keypad', 'Full touch', 'Gun-grip (industrial)'],
            'Android version' => ['Android 8', 'Android 9', 'Android 10', 'Android 11', 'Android 12', 'Android 13', 'Android 14', 'Android 15', 'Android 16'],
            'RAM' => ['2 GB', '3 GB', '4 GB', '6 GB', '8 GB', '12 GB', '16 GB'],
            'Storage' => ['16 GB', '32 GB', '64 GB', '128 GB', '256 GB', '512 GB'],
        ];

        foreach ($expected as $name => $answers) {
            $field = $this->field($name);

            $this->assertSame('select_single', $field->type, $name);
            $this->assertSame(CategoryParameter::INPUT_DROPDOWN, $field->input_style, $name);
            $this->assertTrue((bool) $field->is_required, $name);
            $this->assertTrue((bool) $field->is_filterable, $name);
            $this->assertSame($answers, $this->answers($name), $name);
        }

        $this->assertSame("To'liq sensorli", $this->field('Form factor')->options->firstWhere('value.en', 'Full touch')->value['uz']);
    }

    public function test_the_scanner_reads_2d_or_2d_ai(): void
    {
        $this->assertSame(CategoryParameter::INPUT_DROPDOWN, $this->field('Scanner')->input_style);
        $this->assertSame(['2D', '2D AI'], $this->answers('Scanner'));
        $this->assertSame('2D', $this->field('Scanner')->options->firstWhere('is_default', true)->value['en']);
    }

    public function test_an_old_scanner_answer_stays_while_a_product_has_it_and_running_again_adds_nothing(): void
    {
        $scanner = $this->field('Scanner');
        $oneD = DB::table('category_parameter_options')->insertGetId([
            'category_parameter_id' => $scanner->id, 'value' => json_encode(array_fill_keys(config('ribbon.locales'), '1D')), 'sort_order' => 9,
        ]);
        $none = DB::table('category_parameter_options')->insertGetId([
            'category_parameter_id' => $scanner->id, 'value' => json_encode(array_fill_keys(config('ribbon.locales'), 'None')), 'sort_order' => 10,
        ]);
        $valueId = DB::table('product_parameter_values')->insertGetId(['product_id' => $this->product()->id, 'category_parameter_id' => $scanner->id]);
        DB::table('product_parameter_value_options')->insert(['product_parameter_value_id' => $valueId, 'category_parameter_option_id' => $oneD]);

        $fields = $this->pda->allParameters()->count();

        PdaFormSeeder::apply();
        PdaFormSeeder::apply();

        $this->assertNotNull(DB::table('category_parameter_options')->find($oneD));
        $this->assertNull(DB::table('category_parameter_options')->find($none));
        $this->assertSame($fields, $this->pda->allParameters()->count());
        $this->assertSame(9, $this->field('Android version')->options->count());
    }

    public function test_the_title_reads_brand_model_then_the_specifications(): void
    {
        $parameters = $this->pda->parameters()->with('options')->get();
        $pick = fn (string $name, string $answer) => [$this->field($name)->id => $this->field($name)->options->firstWhere('value.en', $answer)->id];

        $title = Product::composeLabel(null, $parameters, [
            $this->field('Screen size')->id => '5',
        ] + $pick('Form factor', 'Full touch') + $pick('Android version', 'Android 11') + $pick('RAM', '4 GB') + $pick('Storage', '64 GB') + $pick('Scanner', '2D')
            + $pick('Rugged', 'Yes'), null, 'en', 'TC21');

        foreach (['TC21', 'Full touch', 'Android 11', '5in', '4 GB', '64 GB', '2D'] as $part) {
            $this->assertStringContainsString($part, $title);
        }
        $this->assertStringStartsWith('TC21 ', $title);
        $this->assertStringNotContainsString('Yes', $title);
    }

    private function product(): Product
    {
        $names = array_fill_keys(config('ribbon.locales'), 'X');
        $country = Country::create(['name' => $names]);
        $region = Region::create(['country_id' => $country->id, 'name' => $names]);
        $city = City::create(['region_id' => $region->id, 'name' => $names]);

        $seller = Seller::register(
            ['name' => 'PDA Co', 'address' => 'A', 'country_id' => $country->id, 'region_id' => $region->id, 'city_id' => $city->id, 'vat_number' => '300123456', 'phone' => '+998711234567'],
            ['name' => 'Owner', 'email' => 'pda@example.test', 'password' => 'password', 'locale' => 'en'],
        );

        return Product::create([
            'seller_id' => $seller->id, 'category_id' => $this->pda->id, 'brand_id' => (Brand::first() ?? Brand::create(['name' => 'No Brand']))->id,
            'name' => 'Old PDA', 'slug' => array_fill_keys(config('ribbon.locales'), 'old-pda'), 'status' => 'approved',
        ]);
    }
}
