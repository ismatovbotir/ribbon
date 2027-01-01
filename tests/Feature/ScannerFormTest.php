<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\CategoryParameter;
use App\Models\Product;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\ScannerFormSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The barcode scanner form: lists, a connection, cordless details, reading abilities, durability. */
class ScannerFormTest extends TestCase
{
    use RefreshDatabase;

    private Category $scanners;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CatalogSeeder::class);
        $this->scanners = Category::where('name->en', ScannerFormSeeder::CATEGORY)->sole();
    }

    private function field(string $name): CategoryParameter
    {
        return $this->scanners->parameters()->with('options')->where('name->en', $name)->sole();
    }

    /** @return list<string> */
    private function answers(string $name): array
    {
        return $this->field($name)->options->sortBy('sort_order')->pluck('value.en')->all();
    }

    public function test_the_form_order_and_sections(): void
    {
        $inForm = $this->scanners->formGroups()->map(fn ($fields) => $fields->map(fn ($field) => $field->name['en'])->values()->all())->all();

        $this->assertSame(ScannerFormSeeder::LAYOUT, $inForm);
    }

    public function test_lists_and_their_new_answers(): void
    {
        $this->assertSame(CategoryParameter::INPUT_DROPDOWN, $this->field('Form factor')->input_style);
        $this->assertSame(['Handheld', 'Presentation', 'Wearable', 'Industrial'], $this->answers('Form factor'));
        $this->assertSame(['uz' => 'Sanoat', 'ru' => 'Промышленный', 'en' => 'Industrial'], $this->field('Form factor')->options->firstWhere('value.en', 'Industrial')->value);
        $this->assertSame(CategoryParameter::INPUT_DROPDOWN, $this->field('Symbologies')->input_style);
        $this->assertSame(['1D', '2D', '2D AI'], $this->answers('Symbologies'));
        $this->assertSame(['USB', 'RS-232', 'LAN (Ethernet)', 'Bluetooth', '2.4 GHz radio'], $this->answers('Interfaces'));
        $this->assertSame(['USB'], $this->field('Interfaces')->options->where('is_default', true)->pluck('value.en')->all());
    }

    public function test_fields_dropped_the_same_day_are_not_asked(): void
    {
        $this->assertSame(0, $this->scanners->allParameters()->whereIn('name->en', ScannerFormSeeder::DROPPED)->count());

        // Where an earlier version added them: switched off, and nothing depends on them.
        foreach (ScannerFormSeeder::DROPPED as $index => $name) {
            $ids[] = DB::table('category_parameters')->insertGetId([
                'category_id' => $this->scanners->id, 'name' => json_encode(array_fill_keys(config('ribbon.locales'), $name)),
                'type' => $index ? 'number' : 'select_single', 'is_required' => ! $index, 'is_active' => true, 'group_code' => 'reading', 'sort_order' => 90 + $index,
            ]);
        }
        $cordlessId = DB::table('category_parameter_options')->insertGetId([
            'category_parameter_id' => $ids[0], 'value' => json_encode(array_fill_keys(config('ribbon.locales'), 'Cordless')), 'sort_order' => 1,
        ]);
        DB::table('category_parameters')->where('id', $ids[3])->update(['show_when_option_id' => $cordlessId]);

        ScannerFormSeeder::apply();

        $this->assertSame(0, $this->scanners->parameters()->whereIn('name->en', ScannerFormSeeder::DROPPED)->count());
        $this->assertSame(9, $this->scanners->allParameters()->whereIn('name->en', ScannerFormSeeder::DROPPED)->count());
        $this->assertNull(DB::table('category_parameters')->where('id', $ids[3])->value('show_when_option_id'));
    }

    public function test_yes_no_fields_are_tick_boxes_left_out_of_the_title(): void
    {
        foreach (['RFID', 'Rugged'] as $name) {
            $this->assertTrue($this->field($name)->isTickBox(), $name);
            $this->assertFalse((bool) $this->field($name)->is_required, $name);
        }

        $screens = $this->field('Rugged');
        $type = $this->field('Form factor');
        $parameters = $this->scanners->parameters()->with('options')->get();

        $title = Product::composeLabel(null, $parameters, [
            $type->id => $type->options->firstWhere('value.en', 'Handheld')->id,
            $screens->id => $screens->options->firstWhere('value.en', 'Yes')->id,
        ], null, 'en', 'DS2208');

        $this->assertSame('DS2208 Handheld', $title);
    }

    public function test_scanners_and_mobile_computers_have_a_rugged_tick_box_not_ticked(): void
    {
        $pda = Category::where('name->en', ScannerFormSeeder::PDA_CATEGORY)->sole();

        foreach ([$this->scanners, $pda] as $category) {
            $rugged = $category->parameters()->with('options')->where('name->en', ScannerFormSeeder::RUGGED)->sole();

            $this->assertTrue($rugged->isTickBox());
            $this->assertFalse((bool) $rugged->is_required);
            $this->assertTrue((bool) $rugged->is_filterable);
            $this->assertSame('No', $rugged->options->firstWhere('id', $rugged->defaultFormValue())->value['en']);
        }
    }
}
