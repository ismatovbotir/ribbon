<?php

namespace Tests\Feature;

use App\Livewire\Admin\Categories\Show as AdminCategoryShow;
use App\Livewire\Sellers\Products\Create;
use App\Livewire\Sellers\Products\Edit;
use App\Livewire\Sellers\Products\Index;
use App\Models\Brand;
use App\Models\Category;
use App\Models\CategoryParameter;
use App\Models\City;
use App\Models\Country;
use App\Models\Product;
use App\Models\ProductParameterValue;
use App\Models\Region;
use App\Models\Role;
use App\Models\Seller;
use App\Models\User;
use App\Services\RibbonLabelCompatibilityService;
use App\Support\LabelRoll;
use App\Support\ProductPicture;
use App\Support\UzbekRibbonTerm;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\LabelRfidSeeder;
use Database\Seeders\ParameterFormLayoutSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
        $this->assertSame('dropdown', $inkSide->input_style);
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
            ->assertSet("parameterValues.{$interfaces->id}", [(string) $this->optionId($interfaces, 'USB')]);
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
            ->set('step', 1)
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
            $this->assertSame(['select_single', 'checkbox', false, true], [$rfid->type, $rfid->input_style, $rfid->is_required, $rfid->is_filterable], $name);
            $this->assertSame(['Yes', 'No'], $rfid->options()->orderBy('sort_order')->get()->map(fn ($o) => $o->value['en'])->all(), $name);

            Livewire::actingAs($seller)->test(Create::class)
                ->set('categoryId', Category::where('name->en', $name)->firstOrFail()->id)
                ->assertSet("parameterValues.{$rfid->id}", $this->optionId($rfid, 'No'))
                // One tick box, not two buttons.
                ->assertSeeHtml('type="checkbox" id="param-'.$rfid->id.'"');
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
        // The accessories form no longer asks these (2027-01-01); switched back on, they still follow the rules.
        CategoryParameter::whereKey([$width->id, $fits->id, $models->id])->update(['is_active' => true]);
        $models->update(['show_when_option_id' => $this->optionId($fits, 'Specific printer models')]);

        $component = Livewire::actingAs($seller)->test(Create::class)
            ->set('categoryId', $category->id)
            ->set('step', 1)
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
            ->assertSet('paramInputStyle', 'dropdown')
            ->set('paramInputStyle', 'buttons')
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
        $this->assertSame('buttons', $formFactor->input_style);
        $this->assertFalse($formFactor->is_active);
        // One choice only: the first ticked default wins.
        $this->assertSame([true, false, false, false], $formFactor->options->sortBy('sort_order')->pluck('is_default')->all());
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

    public function test_the_seller_form_shows_fields_in_titled_groups_without_changing_the_title_order(): void
    {
        $this->seed(CatalogSeeder::class);
        $seller = $this->sellerOwner();
        $labels = Category::where('name->en', 'TT labels')->firstOrFail();

        $groups = $labels->formGroups();
        // The ribbon type is not asked: it comes from the compatibility table.
        $this->assertSame(['main', 'size', 'roll'], $groups->keys()->all());
        $this->assertFalse($this->parameter('Textile labels', 'Recommended ribbon type')->is_active);
        $this->assertSame(['Material', 'Label colour', 'Adhesive', 'Liner colour', 'RFID'], $groups['main']->map(fn ($p) => $p->name['en'])->values()->all());
        $this->assertSame(['Width', 'Height', 'Gap', 'Labels across', 'Gap between labels in a row', 'Black mark', 'Shape'], $groups['size']->map(fn ($p) => $p->name['en'])->values()->all());

        // A label is rectangular unless the seller says round.
        $shape = $this->parameter('TT labels', 'Shape');
        $this->assertSame(['Rectangular', 'Round'], $shape->options->sortBy('sort_order')->map(fn ($o) => $o->value['en'])->values()->all());
        $this->assertSame($this->optionId($shape, 'Rectangular'), $shape->defaultFormValue());

        // Every seeded field has a place; the title still follows sort_order (width first).
        $this->assertSame(0, CategoryParameter::whereNull('group_code')->count());
        $this->assertSame('Width', $labels->parameters->first()->name['en']);

        // "Labels across" is typed, from 1 to 10.
        $across = $this->parameter('TT labels', 'Labels across');
        $this->assertSame(['number', 1.0, 10.0, 0], [$across->type, $across->min_value, $across->max_value, $across->options->count()]);

        $width = $this->parameter('TT labels', 'Width');
        $height = $this->parameter('TT labels', 'Height');

        // The picture appears beside the fields once the size is known.
        Livewire::actingAs($seller)->test(Create::class)->set('categoryId', $labels->id)
            // The picture first, then every field beside it in group order, without group titles.
            ->assertSeeInOrder([__('sellers.products.preview.title'), ...array_map(fn ($name) => e($this->parameter('TT labels', $name)->name[app()->getLocale()]), ['Material', 'Label colour', 'Adhesive', 'Width', 'Height', 'Gap between labels in a row', 'Shape', 'Labels per roll', 'Core', 'RFID', 'Black mark'])])
            // The five sizes share one line.
            ->assertSeeHtml('lg:grid-cols-5')
            ->assertDontSee(__('sellers.products.groups.roll'))
            ->assertSee(__('sellers.products.preview.empty'))
            ->set("parameterValues.{$across->id}", '11')->call('nextStep')->assertHasErrors(["parameterValues.{$across->id}"])
            // No number may be negative, even where the admin set no minimum.
            ->set("parameterValues.{$width->id}", '-5')->call('nextStep')->assertHasErrors(["parameterValues.{$width->id}"])
            ->set("parameterValues.{$across->id}", '2')->set("parameterValues.{$width->id}", '58')->set("parameterValues.{$height->id}", '40')
            ->assertDontSee(__('sellers.products.preview.empty'))
            ->assertSeeHtml('viewBox="0 0 480 480"');

        // A category with one group shows no heading; staff can move a field to another group.
        $os = $this->parameter('PDA / mobile computers', 'Screen size');
        Livewire::actingAs($seller)->test(Create::class)->set('categoryId', $os->category_id)->assertDontSeeHtml('border-b border-border pb-1 text-sm font-semibold');
        $this->assertSame(['main'], $os->category->formGroups()->keys()->all());

        Livewire::actingAs($this->superAdmin())->test(AdminCategoryShow::class, ['category' => $os->category])
            ->call('openEditDrawer', $os->id)->assertSet('paramGroup', 'main')
            ->set('paramGroup', 'nope')->call('saveParameter')->assertHasErrors(['paramGroup'])
            ->set('paramGroup', 'connect')->set('paramFormOrder', '7')->call('saveParameter')->assertHasNoErrors();
        $this->assertSame(['connect', 7], [$os->fresh()->group_code, $os->fresh()->form_order]);
    }

    public function test_labels_across_chosen_as_an_option_becomes_a_number_on_existing_products(): void
    {
        $this->seed(CatalogSeeder::class);
        $seller = $this->sellerOwner()->sellers()->firstOrFail();
        $across = $this->parameter('TT labels', 'Labels across');

        // Back to how live data looks before the change.
        $across->forceFill(['type' => 'select_single', 'input_style' => 'buttons', 'min_value' => null, 'max_value' => null])->save();
        $three = $across->options()->create(['value' => ['uz' => '3', 'ru' => '3', 'en' => '3'], 'sort_order' => 2]);
        $product = Product::create(['seller_id' => $seller->id, 'category_id' => $across->category_id, 'brand_id' => Brand::noBrandId(), 'name' => 'L', 'slug' => ['uz' => 'l-uz', 'ru' => 'l-ru', 'en' => 'l-en']]);
        $value = ProductParameterValue::create(['product_id' => $product->id, 'category_parameter_id' => $across->id]);
        $value->options()->create(['category_parameter_option_id' => $three->id]);

        ParameterFormLayoutSeeder::apply();

        $this->assertSame('number', $across->fresh()->type);
        $this->assertSame(3.0, (float) $value->fresh()->value_number);
        $this->assertSame(0, $value->options()->count());
        $this->assertSame(0, $across->options()->count());
    }

    public function test_a_label_always_has_a_roll_unit_made_from_its_specifications(): void
    {
        $this->seed(CatalogSeeder::class);
        $owner = $this->sellerOwner();
        $labels = Category::where('name->en', 'TT labels')->with('parameters.options')->firstOrFail();
        $perRoll = $this->parameter('TT labels', 'Labels per roll');
        $across = $this->parameter('TT labels', 'Labels across');

        $form = Livewire::actingAs($owner)->test(Create::class)->set('categoryId', $labels->id)->set('article', 'LBL-1');

        foreach ($labels->parameters->where('is_required', true) as $parameter) {
            $form->set("parameterValues.{$parameter->id}", $parameter->type === 'number' ? '40' : $parameter->options->first()->id);
        }

        // 1000 rows of 3 labels: the roll holds 3000 pieces. A roll typed by hand is refused.
        $form->set("parameterValues.{$perRoll->id}", '1000')->set("parameterValues.{$across->id}", '3')
            ->assertSet('rollQty', 3000)
            ->set('pcsPrice', '10')
            ->set('unitRows', [['unit' => 'roll', 'qty' => '5', 'price' => '1']])->call('save')->assertHasErrors(['unitRows.0.unit'])
            ->set('unitRows', [])->set('moqPcs', 2)->set('moqUnit', 'roll')
            ->call('save')->assertHasNoErrors();

        $product = Product::sole();
        $roll = $product->prices()->where('unit', 'roll')->sole();
        // The empty roll price is the piece price times the quantity.
        $this->assertSame([3000, 30000.0, 6000], [$roll->qty_in_pcs, (float) $roll->price, $product->moqInPcs()]);

        // On the edit page the roll can't be removed and its quantity can't be typed.
        $edit = Livewire::actingAs($owner)->test(Edit::class, ['product' => $product])
            ->call('confirmRemove', 'roll')->assertSet('showRemoveConfirm', false)
            ->set('removingUnit', 'roll')->call('removeUnit')
            ->set('priceForm.roll.qty_in_pcs', 7);
        $this->assertSame(3000, $roll->fresh()->qty_in_pcs);

        // Fewer labels per roll: the quantity follows, and so does a price that was only calculated.
        $edit->set("parameterValues.{$perRoll->id}", '500')->call('saveSpecifications')->assertHasNoErrors();
        $this->assertSame([1500, 15000.0, 3000], [$roll->fresh()->qty_in_pcs, (float) $roll->fresh()->price, $product->fresh()->moqInPcs()]);

        // A price the seller typed is kept when the quantity changes.
        $edit->set('priceForm.roll.price', '14000')->set("parameterValues.{$across->id}", '1')->call('saveSpecifications');
        $this->assertSame([500, 14000.0], [$roll->fresh()->qty_in_pcs, (float) $roll->fresh()->price]);

        // A label from before: the seller is told, with a link, and one press adds the roll.
        $product->update(['moq_unit' => 'pcs']);
        $roll->fresh()->delete();
        Livewire::actingAs($owner)->test(Index::class)
            ->assertSee(__('sellers.products.roll_missing.title'))
            ->assertSeeHtml(route('seller.products.edit', $product).'#pricing');
        Livewire::actingAs($owner)->test(Edit::class, ['product' => $product])
            ->assertSee(__('sellers.products.roll_missing.one'))
            ->call('startEnable', 'roll')
            ->assertDontSee(__('sellers.products.roll_missing.one'));
        $this->assertSame(500, $product->prices()->where('unit', 'roll')->sole()->qty_in_pcs);
        Livewire::actingAs($owner)->test(Index::class)->assertDontSee(__('sellers.products.roll_missing.title'));

        // Other categories keep adding units by hand.
        $this->assertNull(LabelRoll::qty(Category::where('name->en', 'Barcode scanners')->firstOrFail(), []));
    }

    public function test_a_label_colour_is_picked_and_saved_as_its_code(): void
    {
        $this->seed(CatalogSeeder::class);
        $owner = $this->sellerOwner();
        $labels = Category::where('name->en', 'TT labels')->with('parameters.options')->firstOrFail();
        $colour = $this->parameter('TT labels', 'Label colour');
        $this->assertSame(['text', 'color', false, 'label_color'], [$colour->type, $colour->input_style, $colour->is_required, $colour->code]);

        $form = Livewire::actingAs($owner)->test(Create::class)->set('categoryId', $labels->id)->set('article', 'LBL-1');

        foreach ($labels->parameters->where('is_required', true) as $parameter) {
            $form->set("parameterValues.{$parameter->id}", $parameter->type === 'number' ? '40' : $parameter->options->first()->id);
        }

        // Only a colour code is taken: nothing else can reach the drawing.
        $form->assertSeeHtml('x-data="colourPicker(() => $wire.parameterValues['.$colour->id.']')
            ->set("parameterValues.{$colour->id}", 'red" onload="x')->call('nextStep')->assertHasErrors(["parameterValues.{$colour->id}"])
            ->set("parameterValues.{$colour->id}", '#FFD400')->call('nextStep')->assertHasNoErrors()
            ->assertSeeHtml('fill="#FFD400"')
            ->set('pcsPrice', '10')->call('save')->assertHasNoErrors();

        // Textile labels pick their colour the same way; it starts on white.
        $textile = $this->parameter('Textile labels', 'Colour');
        $this->assertSame(['text', 'color', true, false, 0], [$textile->type, $textile->input_style, $textile->is_required, $textile->is_filterable, $textile->options->count()]);
        Livewire::actingAs($owner)->test(Create::class)->set('categoryId', $textile->category_id)->assertSet("parameterValues.{$textile->id}", '#FFFFFF');

        $product = Product::sole();
        $this->assertSame('#FFD400', $product->parameterValues()->where('category_parameter_id', $colour->id)->value('value_text'));
        // The code is not part of the title, and the saved product is drawn in its colour.
        $this->assertStringNotContainsString('FFD400', json_encode([$product->name, $product->slug]));
        $picture = ProductPicture::for($product->load(['images', 'parameterValues.categoryParameter', 'parameterValues.options.categoryParameterOption']))->detail('L');
        $this->assertStringContainsString('fill="#FFD400"', $picture);
    }

    public function test_ribbons_and_labels_need_the_sellers_own_article_and_it_never_repeats_inside_a_company(): void
    {
        $this->seed(CatalogSeeder::class);
        $owner = $this->sellerOwner();

        $this->assertSame(
            ['TT labels', 'Textile labels', 'Thermal transfer ribbons'],
            Category::where('requires_article', true)->orderBy('name->en')->get()->map(fn ($c) => $c->name['en'])->all(),
        );

        $labels = Category::where('name->en', 'TT labels')->with('parameters.options')->firstOrFail();
        $fill = function ($form) use ($labels) {
            foreach ($labels->parameters->where('is_required', true) as $parameter) {
                $form->set("parameterValues.{$parameter->id}", $parameter->type === 'number' ? '40' : $parameter->options->first()->id);
            }

            return $form;
        };

        // Asked on the first step, and the step does not pass without it.
        $fill(Livewire::actingAs($owner)->test(Create::class)->set('categoryId', $labels->id))
            ->assertSeeHtml('id="field-article"')
            ->call('nextStep')->assertHasErrors(['article'])
            ->set('article', 'LBL-58x40')->call('nextStep')->assertHasNoErrors()
            ->set('pcsPrice', '10')->call('save')->assertHasNoErrors();

        $first = Product::sole();
        $this->assertSame('LBL-58x40', $first->article);

        // Checked the moment the field is left, before any step is taken, naming the product that has it.
        Livewire::actingAs($owner)->test(Create::class)->set('categoryId', $labels->id)
            ->set('article', 'LBL-58x40')->assertHasErrors(['article'])->assertSee(__('sellers.products.article.taken', ['name' => $first->name]))
            ->set('article', 'LBL-NEW')->assertHasNoErrors();

        // The same article again in the same company is refused, on create and on edit.
        $fill(Livewire::actingAs($owner)->test(Create::class)->set('categoryId', $labels->id))
            ->set('article', 'LBL-58x40')->call('nextStep')->assertHasErrors(['article'])
            ->set('article', 'LBL-100x150')->call('nextStep')->assertHasNoErrors()
            ->set('pcsPrice', '10')->call('save')->assertHasNoErrors();

        $second = Product::where('article', 'LBL-100x150')->sole();
        Livewire::actingAs($owner)->test(Edit::class, ['product' => $second])
            ->set('article', 'LBL-58x40')->call('saveSpecifications')->assertHasErrors(['article'])
            ->set('article', '')->call('saveSpecifications')->assertHasErrors(['article'])
            ->set('article', 'LBL-100x150-B')->call('saveSpecifications')->assertHasNoErrors();
        $this->assertSame('LBL-100x150-B', $second->fresh()->article);

        // A label from before has none: the seller is told, with a link to it.
        $second->forceFill(['article' => null])->save();
        Livewire::actingAs($owner)->test(Index::class)
            ->assertSee(__('sellers.products.article.missing_title'))
            ->assertSeeHtml(route('seller.products.edit', $second))
            // The seller finds a product by its article.
            ->set('search', 'LBL-58x40')->assertSee($first->name);

        // Categories without the flag do not ask for it.
        $scanners = Category::where('name->en', 'Barcode scanners')->firstOrFail();
        Livewire::actingAs($owner)->test(Create::class)->set('categoryId', $scanners->id)->assertDontSeeHtml('id="field-article"');
        $this->assertContains('nullable', Product::articleRules($scanners, $first->seller_id));
    }

    public function test_the_ribbon_form_has_lists_and_tick_boxes_and_a_wash_care_type(): void
    {
        $this->seed(CatalogSeeder::class);

        $type = $this->parameter('Thermal transfer ribbons', 'Type');
        $this->assertSame(['Wax', 'Wax-resin', 'Resin', 'Wash care (resin)'], $type->options->sortBy('sort_order')->map(fn ($o) => $o->value['en'])->values()->all());

        foreach (['Ink side' => 'dropdown', 'Core' => 'dropdown', 'Printhead type' => 'dropdown', 'Notch' => 'checkbox', 'TTO' => 'checkbox'] as $name => $input) {
            $this->assertSame($input, $this->parameter('Thermal transfer ribbons', $name)->input_style, $name);
        }

        // A tick means the first answer; the defaults are unchanged.
        $notch = $this->parameter('Thermal transfer ribbons', 'Notch');
        $this->assertTrue($notch->isTickBox());
        $this->assertSame('Notched', $notch->options->sortBy('sort_order')->first()->value['en']);
        $this->assertSame($this->optionId($notch, 'No notch'), $notch->defaultFormValue());

        // The wash care ribbon goes with every textile material.
        $washCare = $this->optionId($type, 'Wash care (resin)');
        $materials = $this->parameter('Textile labels', 'Material')->options->pluck('id');
        $this->assertSame($materials->count(), DB::table(RibbonLabelCompatibilityService::TABLE)
            ->where('ribbon_type_option_id', $washCare)->whereIn('label_material_option_id', $materials)->count());

        // No buttons are left on the ribbon form.
        $ribbons = Category::where('name->en', 'Thermal transfer ribbons')->firstOrFail();
        Livewire::actingAs($this->sellerOwner())->test(Create::class)->set('categoryId', $ribbons->id)->assertDontSeeHtml('role="radiogroup"');
    }
}
