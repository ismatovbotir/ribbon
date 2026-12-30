<?php

namespace Tests\Feature;

use App\Livewire\Admin\Categories\Show as AdminCategoryShow;
use App\Livewire\Sellers\Products\Create;
use App\Models\Category;
use App\Models\CategoryParameter;
use App\Models\City;
use App\Models\Country;
use App\Models\Region;
use App\Models\Role;
use App\Models\Seller;
use App\Models\User;
use App\Support\UzbekRibbonTerm;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\LabelRfidSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ParameterInputSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function sellerOwner(): User
    {
        $country = Country::create(['name' => array_fill_keys(config('ribbon.locales'), 'UZ')]);
        $region = Region::create(['country_id' => $country->id, 'name' => array_fill_keys(config('ribbon.locales'), 'R')]);
        $city = City::create(['region_id' => $region->id, 'name' => array_fill_keys(config('ribbon.locales'), 'C')]);
        $seller = Seller::register(
            ['name' => 'Seller', 'address' => 'A', 'country_id' => $country->id, 'region_id' => $region->id,
                'city_id' => $city->id, 'vat_number' => '200100001', 'phone' => '+998901234561'],
            ['name' => 'Owner', 'email' => 'owner@example.test', 'password' => 'password', 'locale' => 'uz'],
        );
        $seller->forceFill(['status' => 'approved'])->save();

        return $seller->users()->firstOrFail();
    }

    private function superAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->roles()->attach(Role::where('slug', 'super-admin')->firstOrFail());

        return $admin;
    }

    private function parameter(string $category, string $name): CategoryParameter
    {
        return CategoryParameter::where('name->en', $name)
            ->whereIn('category_id', Category::where('name->en', $category)->select('id'))
            ->with('options')
            ->firstOrFail();
    }

    private function optionId(CategoryParameter $parameter, string $name): int
    {
        return $parameter->options->first(fn ($option) => $option->value['en'] === $name)->id;
    }

    public function test_the_catalog_seeder_loads_the_decided_inputs_and_defaults(): void
    {
        $this->seed(CatalogSeeder::class);

        $inkSide = $this->parameter('Thermal transfer ribbons', 'Ink side');
        $this->assertSame('buttons', $inkSide->input_style);
        $this->assertSame($this->optionId($inkSide, 'OUT'), $inkSide->defaultFormValue());

        $this->assertNull($this->parameter('Thermal transfer ribbons', 'Type')->defaultFormValue());
        $this->assertSame('3', $this->parameter('TT labels', 'Gap')->defaultFormValue());
        $this->assertSame('#1D1F22', $this->parameter('Thermal transfer ribbons', 'Colour')->options->first()->swatch);

        // Removed from the label form, kept in the database.
        $labels = Category::where('name->en', 'TT labels')->firstOrFail();
        $this->assertFalse($labels->parameters->contains(fn ($parameter) => $parameter->name['en'] === 'Print'));
        $this->assertTrue($labels->allParameters->contains(fn ($parameter) => $parameter->name['en'] === 'Print'));

        $rfid = $this->parameter('Label printers', 'RFID');
        $this->assertSame(['Yes', 'No'], $rfid->options->sortBy('sort_order')->map(fn ($option) => $option->value['en'])->values()->all());

        $this->assertSame('Termotransfer ribbonlar', Category::where('name->en', 'Thermal transfer ribbons')->value('name')['uz']);
    }

    public function test_a_new_product_starts_with_the_defaults(): void
    {
        $this->seed(CatalogSeeder::class);
        $seller = $this->sellerOwner();
        $category = Category::where('name->en', 'Barcode scanners')->firstOrFail();
        $symbologies = $this->parameter('Barcode scanners', 'Symbologies');
        $interfaces = $this->parameter('Barcode scanners', 'Interfaces');

        Livewire::actingAs($seller)->test(Create::class)
            ->set('categoryId', $category->id)
            ->assertSet("parameterValues.{$symbologies->id}", $this->optionId($symbologies, '2D'))
            ->assertSet("parameterValues.{$interfaces->id}", [(string) $this->optionId($interfaces, 'USB')])
            ->assertSee('peer sr-only', false);
    }

    public function test_the_gap_between_labels_in_a_row_starts_at_zero_and_stops_at_five(): void
    {
        $this->seed(CatalogSeeder::class);
        $seller = $this->sellerOwner();
        $category = Category::where('name->en', 'TT labels')->firstOrFail();
        $rowGap = $this->parameter('TT labels', 'Gap between labels in a row');

        $this->assertSame([0.0, 0.0, 5.0, 'mm', false], [$rowGap->default_number, $rowGap->min_value, $rowGap->max_value, $rowGap->unit, $rowGap->is_required]);
        $this->assertSame(
            $this->parameter('TT labels', 'Labels across')->sort_order + 1,
            $rowGap->sort_order,
        );

        $component = Livewire::actingAs($seller)->test(Create::class)
            ->set('categoryId', $category->id)
            ->assertSet("parameterValues.{$rowGap->id}", '0')
            ->set('step', 2)
            ->set("parameterValues.{$rowGap->id}", '6')
            ->call('nextStep')
            ->assertHasErrors(["parameterValues.{$rowGap->id}"]);

        $component->set("parameterValues.{$rowGap->id}", '-1')->call('nextStep')->assertHasErrors(["parameterValues.{$rowGap->id}"]);
        $component->set("parameterValues.{$rowGap->id}", '5')->call('nextStep')->assertHasNoErrors(["parameterValues.{$rowGap->id}"]);
    }

    public function test_labels_and_textile_labels_ask_rfid_yes_or_no_with_no_by_default(): void
    {
        $this->seed(CatalogSeeder::class);
        // Running it again adds nothing.
        LabelRfidSeeder::apply();

        $seller = $this->sellerOwner();

        foreach (['TT labels', 'Textile labels', 'Barcode scanners', 'PDA / mobile computers'] as $name) {
            $rfid = $this->parameter($name, 'RFID');
            $this->assertSame(['select_single', 'buttons', false, true], [$rfid->type, $rfid->input_style, $rfid->is_required, $rfid->is_filterable], $name);
            $this->assertSame(['Yes', 'No'], $rfid->options()->orderBy('sort_order')->get()->map(fn ($o) => $o->value['en'])->all(), $name);

            Livewire::actingAs($seller)->test(Create::class)
                ->set('categoryId', Category::where('name->en', $name)->firstOrFail()->id)
                ->assertSet("parameterValues.{$rfid->id}", $this->optionId($rfid, 'No'));
        }

        // One RFID question per category, the printers' own included.
        $this->assertSame(5, CategoryParameter::where('name->en', 'RFID')->count());
        $this->assertSame(5, CategoryParameter::where('name->en', 'RFID')->distinct()->count('category_id'));
    }

    public function test_a_number_below_the_minimum_is_refused_and_a_hidden_field_is_not_required_or_stored(): void
    {
        $this->seed(CatalogSeeder::class);
        $seller = $this->sellerOwner();
        $category = Category::where('name->en', 'Accessories')->firstOrFail();
        $width = $this->parameter('Accessories', 'Max media width');
        $fits = $this->parameter('Accessories', 'Fits');
        $models = $this->parameter('Accessories', 'Fits printer models');
        $type = $this->parameter('Accessories', 'Accessory type');

        $component = Livewire::actingAs($seller)->test(Create::class)
            ->set('categoryId', $category->id)
            ->set('step', 2)
            ->set("parameterValues.{$type->id}", $this->optionId($type, 'Cable'))
            ->set("parameterValues.{$width->id}", '5')
            // "Universal" is the default, so the models field is hidden: what a tampered request sends is dropped.
            ->set("parameterValues.{$models->id}", 'Zebra ZT411')
            ->call('nextStep')
            ->assertHasErrors(["parameterValues.{$width->id}"])
            ->assertSet("parameterValues.{$models->id}", null);

        $component->set("parameterValues.{$width->id}", '110')
            ->set("parameterValues.{$fits->id}", $this->optionId($fits, 'Specific printer models'))
            ->set("parameterValues.{$models->id}", 'Zebra ZT411')
            ->call('nextStep')
            ->assertHasNoErrors()
            ->assertSet("parameterValues.{$models->id}", 'Zebra ZT411');
    }

    public function test_an_admin_sets_the_input_default_and_colour_of_a_parameter(): void
    {
        $this->seed(CatalogSeeder::class);
        $admin = $this->superAdmin();
        $category = Category::where('name->en', 'Barcode scanners')->firstOrFail();
        $formFactor = $this->parameter('Barcode scanners', 'Form factor');

        Livewire::actingAs($admin)->test(AdminCategoryShow::class, ['category' => $category])
            ->call('openEditDrawer', $formFactor->id)
            ->assertSet('paramInputStyle', 'buttons')
            ->set('paramInputStyle', 'dropdown')
            ->set('options.0.is_default', true)
            ->set('options.1.is_default', true)
            ->set('options.0.swatch', 'red')
            ->call('saveParameter')
            ->assertHasErrors(['options.0.swatch'])
            ->set('options.0.swatch', '#c62828')
            ->set('paramActive', false)
            ->call('saveParameter')
            ->assertHasNoErrors();

        $formFactor->refresh()->load('options');
        $this->assertSame('dropdown', $formFactor->input_style);
        $this->assertFalse($formFactor->is_active);
        // One choice only: the first ticked default wins.
        $this->assertSame([true, false, false], $formFactor->options->sortBy('sort_order')->pluck('is_default')->all());
        $this->assertSame('#C62828', $formFactor->options->sortBy('sort_order')->first()->swatch);
    }

    public function test_uzbek_texts_say_ribbon_and_addresses_stay(): void
    {
        $this->assertSame('Termotransfer ribbonlar', UzbekRibbonTerm::fix('Termotransfer lentalar'));
        $this->assertSame('Ribbonning eni, ribboningizga mos', UzbekRibbonTerm::fix('Lentaning eni, lentangizga mos'));
        $this->assertSame('/catalog/termotransfer-lentalar', UzbekRibbonTerm::fix('/catalog/termotransfer-lentalar'));
        $this->assertSame(
            ['uz' => 'ribbon', 'ru' => 'lenta', 'en' => 'lenta'],
            UzbekRibbonTerm::fixTranslations(['uz' => 'lenta', 'ru' => 'lenta', 'en' => 'lenta']),
        );
    }
}
