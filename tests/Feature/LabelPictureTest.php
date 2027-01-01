<?php

namespace Tests\Feature;

use App\Livewire\Sellers\Products\Create;
use App\Livewire\Sellers\Products\Edit;
use App\Models\Brand;
use App\Models\Category;
use App\Models\CategoryParameter;
use App\Models\City;
use App\Models\Country;
use App\Models\Product;
use App\Models\ProductParameterValue;
use App\Models\Region;
use App\Models\Seller;
use App\Models\User;
use App\Support\LabelPicture;
use App\Support\ProductPicture;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** TT labels and textile labels without a photo get a drawing; the add form asks for no photo there. */
class LabelPictureTest extends TestCase
{
    use RefreshDatabase;

    private Seller $seller;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CatalogSeeder::class);

        $t = fn (string $v) => array_fill_keys(config('ribbon.locales'), $v);
        $country = Country::create(['name' => $t('UZ')]);
        $region = Region::create(['country_id' => $country->id, 'name' => $t('R')]);
        $city = City::create(['region_id' => $region->id, 'name' => $t('C')]);
        $this->seller = Seller::register(
            ['name' => 'S', 'address' => 'A', 'country_id' => $country->id, 'region_id' => $region->id, 'city_id' => $city->id, 'vat_number' => '123456789', 'phone' => '+998901234567'],
            ['name' => 'Owner', 'email' => 'owner@example.test', 'password' => 'password', 'locale' => 'en'],
        );
        $this->seller->forceFill(['status' => 'approved', 'subscription_paid_until' => today()->addMonth()])->save();
        Brand::firstOrCreate(['name' => Brand::NO_BRAND]);
    }

    /**
     * @param  array<string, int|float|string>  $values  by parameter code: a number, or an option's English value
     */
    public function test_a_labels_edit_page_has_no_images_tab_and_takes_no_photo(): void
    {
        Storage::fake('public');
        $owner = $this->seller->users()->firstOrFail();
        $label = $this->product('TT labels', [CategoryParameter::CODE_LABEL_WIDTH => 58, CategoryParameter::CODE_LABEL_HEIGHT => 40]);

        Livewire::actingAs($owner)->test(Edit::class, ['product' => $label])
            ->assertDontSeeHtml('product-panel-images')
            ->set('newImageUpload', UploadedFile::fake()->image('a.jpg'))
            ->assertHasNoErrors();
        $this->assertSame(0, $label->images()->count());

        // Photos from before keep the tab, so they can be removed; none can be added.
        $label->images()->create(['path' => 'items/old.jpg', 'sort_order' => 0]);
        Livewire::actingAs($owner)->test(Edit::class, ['product' => $label->fresh()])
            ->assertSeeHtml('product-panel-images')
            ->assertDontSeeHtml('product-image-upload-slot');

        // A device keeps its Images tab.
        $printer = $this->product('Label printers', []);
        Livewire::actingAs($owner)->test(Edit::class, ['product' => $printer])
            ->assertSeeHtml('product-panel-images')
            ->assertSeeHtml('product-image-upload-slot');
    }

    private function product(string $category, array $values): Product
    {
        static $n = 0;
        $n++;
        $category = Category::where('name->en', $category)->firstOrFail();
        $product = Product::create([
            'seller_id' => $this->seller->id, 'category_id' => $category->id, 'brand_id' => Brand::noBrandId(),
            'name' => "Label $n", 'slug' => ['uz' => "l$n-uz", 'ru' => "l$n-ru", 'en' => "l$n-en"], 'status' => 'approved',
        ]);
        $product->prices()->updateOrCreate(['unit' => 'pcs'], ['qty_in_pcs' => 1, 'price' => 1000, 'is_vitrin' => true]);

        foreach ($values as $code => $value) {
            $parameter = CategoryParameter::where('category_id', $category->id)->where('code', $code)->firstOrFail();
            // A number field given as text ("2" labels across) is still a number.
            $asOption = is_string($value) && ! in_array($parameter->type, ['number', 'text'], true);
            $row = ProductParameterValue::create([
                'product_id' => $product->id, 'category_parameter_id' => $parameter->id,
                'value_number' => $asOption || $parameter->type === 'text' ? null : $value,
                // A picked colour is stored as its code.
                'value_text' => $parameter->type === 'text' ? $value : null,
            ]);

            if ($asOption) {
                $row->options()->create(['category_parameter_option_id' => $parameter->options()->where('value->en', $value)->firstOrFail()->id]);
            }
        }

        return $product->load(['images', 'parameterValues.categoryParameter', 'parameterValues.options.categoryParameterOption']);
    }

    public function test_a_tt_label_is_drawn_from_its_size_rows_gap_and_black_mark(): void
    {
        $label = $this->product('TT labels', [
            CategoryParameter::CODE_LABEL_WIDTH => 30, CategoryParameter::CODE_LABEL_HEIGHT => 20, CategoryParameter::CODE_LABEL_PER_ROLL => 4000,
            CategoryParameter::CODE_LABEL_GAP => 3, CategoryParameter::CODE_LABEL_CORE => '40 mm', CategoryParameter::CODE_LABEL_LINER => 'Yellow',
            CategoryParameter::CODE_LABEL_ACROSS => '2', CategoryParameter::CODE_LABEL_ROW_GAP => 3, CategoryParameter::CODE_LABEL_BLACK_MARK => 'With black mark',
        ]);

        $picture = ProductPicture::for($label);
        $this->assertInstanceOf(LabelPicture::class, $picture);
        $this->assertStringContainsString('30 × 20 mm', $picture->thumb());

        $detail = $picture->detail('Title <b>');
        foreach (['30 mm', '20 mm', '4000', '⌀ 40 mm', '#F2D64B', 'data-black-mark', 'aria-label="Title &lt;b&gt;"'] as $expected) {
            $this->assertStringContainsString($expected, $detail);
        }
        // Two labels side by side in every drawn row.
        $this->assertSame(0, substr_count($detail, 'data-label') % 2);
        $this->assertGreaterThanOrEqual(4, substr_count($detail, 'data-label'));

        // One across: the row gap is not mentioned, and there is no black mark unless the product says so.
        $single = ProductPicture::for($this->product('TT labels', [CategoryParameter::CODE_LABEL_WIDTH => 100, CategoryParameter::CODE_LABEL_HEIGHT => 150, CategoryParameter::CODE_LABEL_ROW_GAP => 0]))->detail('x');
        $this->assertStringNotContainsString('data-black-mark', $single);
        $this->assertStringNotContainsString(CategoryParameter::where('code', CategoryParameter::CODE_LABEL_ROW_GAP)->sole()->name['uz'], $single);
    }

    public function test_a_textile_label_is_drawn_as_a_roll_of_tape_in_its_colour(): void
    {
        $picture = ProductPicture::for($this->product('Textile labels', [
            CategoryParameter::CODE_TEXTILE_WIDTH => 25, CategoryParameter::CODE_TEXTILE_LENGTH => 200,
            CategoryParameter::CODE_TEXTILE_CORE => '40 mm', CategoryParameter::CODE_TEXTILE_COLOUR => '#26282B',
        ]));

        $this->assertStringContainsString('25 mm × 200 m', $picture->thumb());
        $this->assertStringContainsString('#26282B', $picture->detail('x'));
        $this->assertStringNotContainsString('data-label', $picture->detail('x'));
    }

    public function test_an_rfid_label_carries_the_rfid_sign_and_others_do_not(): void
    {
        $size = [CategoryParameter::CODE_LABEL_WIDTH => 100, CategoryParameter::CODE_LABEL_HEIGHT => 50];

        $rfid = ProductPicture::for($this->product('TT labels', $size + [CategoryParameter::CODE_LABEL_RFID => 'Yes']));
        $this->assertStringContainsString('data-rfid', $rfid->thumb());
        $this->assertStringContainsString('data-rfid', $rfid->detail('x'));
        $this->assertStringContainsString('>RFID</text>', $rfid->detail('x'));

        foreach ([$size + [CategoryParameter::CODE_LABEL_RFID => 'No'], $size] as $values) {
            $plain = ProductPicture::for($this->product('TT labels', $values));
            $this->assertStringNotContainsString('data-rfid', $plain->thumb().$plain->detail('x'));
        }

        $textile = ProductPicture::for($this->product('Textile labels', [CategoryParameter::CODE_TEXTILE_WIDTH => 40, CategoryParameter::CODE_TEXTILE_RFID => 'Yes']));
        $this->assertStringContainsString('data-rfid', $textile->detail('x'));
    }

    public function test_no_drawing_with_a_photo_without_the_size_or_in_other_categories(): void
    {
        $this->assertNull(ProductPicture::for($this->product('TT labels', [CategoryParameter::CODE_LABEL_WIDTH => 100])));
        $this->assertNull(ProductPicture::for($this->product('Barcode scanners', [])));

        $withPhoto = $this->product('TT labels', [CategoryParameter::CODE_LABEL_WIDTH => 100, CategoryParameter::CODE_LABEL_HEIGHT => 150]);
        $withPhoto->images()->create(['path' => 'products/x.jpg', 'sort_order' => 0]);
        $this->assertNull(ProductPicture::for($withPhoto->load('images')));
    }

    public function test_the_storefront_shows_the_drawing_for_a_label_without_a_photo(): void
    {
        $label = $this->product('TT labels', [CategoryParameter::CODE_LABEL_WIDTH => 58, CategoryParameter::CODE_LABEL_HEIGHT => 40]);

        $this->get(route('storefront.products.show', ['productSlug' => $label->slug['uz']]))->assertOk()
            ->assertSee('data-label', false)
            ->assertSee(__('storefront.ribbon_picture.caption'));
    }

    public function test_the_add_form_has_no_photo_step_for_drawn_categories(): void
    {
        $owner = User::where('email', 'owner@example.test')->firstOrFail();

        foreach (['TT labels' => true, 'Textile labels' => true, 'Thermal transfer ribbons' => true, 'Barcode scanners' => false] as $name => $drawn) {
            $category = Category::where('name->en', $name)->firstOrFail();

            $form = Livewire::actingAs($owner)->test(Create::class)->set('categoryId', $category->id);
            $this->assertSame($drawn, $form->instance()->skipsPhotos(), $name);
            $this->assertSame($drawn, ProductPicture::drawsCategory($category->load('parameters')), $name);

            // From the price step, Next lands on the name step where photos are skipped.
            $form->set('step', 2)->set('pcsPrice', '1500')->call('nextStep')->assertSet('step', $drawn ? 4 : 3);

            if ($drawn) {
                $form->assertDontSee(__('sellers.products.images.caption'));
            }
        }
    }

    public function test_the_width_is_shared_between_the_labels_across(): void
    {
        $product = $this->product('TT labels', ['label_width' => 90, 'label_height' => 40, 'label_across' => 3, 'label_row_gap' => 3]);
        $svg = ProductPicture::for($product->load(['images', 'parameterValues.categoryParameter', 'parameterValues.options.categoryParameterOption']))->detail('L');

        // (90 - 2 gaps of 3) / 3 = 28 mm each, three in a row.
        // Six across is drawn as six, not cut to four.
        $six = ProductPicture::for($this->product('TT labels', ['label_width' => 100, 'label_height' => 25, 'label_across' => 6])->load(['images', 'parameterValues.categoryParameter', 'parameterValues.options.categoryParameterOption']))->detail('L');
        $this->assertSame(0, substr_count($six, 'data-label') % 6);
        $this->assertNotSame(0, substr_count($six, 'data-label') % 4);

        // Rectangular unless the product says round.
        $this->assertStringNotContainsString('data-round', $six);
        $round = ProductPicture::for($this->product('TT labels', ['label_width' => 50, 'label_height' => 50, 'label_shape' => 'Round'])->load(['images', 'parameterValues.categoryParameter', 'parameterValues.options.categoryParameterOption']))->detail('L');
        $this->assertStringContainsString('data-round', $round);

        // Wound face out: the roll itself shows its labels, three in each row.
        $this->assertSame(0, substr_count($svg, 'data-label') % 3);
        $this->assertGreaterThan(0, substr_count($svg, 'data-label'));
    }
}
