<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\CategoryParameter;
use App\Models\CategoryParameterOption;
use App\Models\City;
use App\Models\Country;
use App\Models\Product;
use App\Models\ProductParameterValue;
use App\Models\Region;
use App\Models\Seller;
use App\Support\RibbonPicture;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Ribbons without a photo get a drawing made from their own parameters. */
class RibbonPictureTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    private Seller $seller;

    /** @var array<string, CategoryParameter> */
    private array $parameters = [];

    protected function setUp(): void
    {
        parent::setUp();

        $t = fn (string $v) => array_fill_keys(config('ribbon.locales'), $v);
        $this->category = Category::create(['name' => $t('Ribbons'), 'slug' => $t('ribbons'), 'is_active' => true, 'requires_subscription' => false]);
        $country = Country::create(['name' => $t('UZ')]);
        $region = Region::create(['country_id' => $country->id, 'name' => $t('R')]);
        $city = City::create(['region_id' => $region->id, 'name' => $t('C')]);
        $this->seller = Seller::create(['name' => 'S', 'address' => 'A', 'country_id' => $country->id, 'region_id' => $region->id, 'city_id' => $city->id, 'vat_number' => '123456789', 'phone' => '+998901234567', 'status' => 'approved']);
        Brand::firstOrCreate(['name' => Brand::NO_BRAND]);

        $sort = 0;
        foreach ([
            CategoryParameter::CODE_RIBBON_WIDTH => ['Width', 'number', 'mm'],
            CategoryParameter::CODE_RIBBON_LENGTH => ['Length', 'number', 'm'],
            CategoryParameter::CODE_RIBBON_CORE_WIDTH => ['Core width', 'number', 'mm'],
            CategoryParameter::CODE_RIBBON_CORE => ['Core', 'select_single', null],
            CategoryParameter::CODE_RIBBON_NOTCH => ['Notch', 'select_single', null],
            CategoryParameter::CODE_RIBBON_INK_SIDE => ['Ink side', 'select_single', null],
            CategoryParameter::CODE_RIBBON_COLOUR => ['Colour', 'select_single', null],
            CategoryParameter::CODE_RIBBON_POSITION => ['Position on core', 'select_single', null],
        ] as $code => [$name, $type, $unit]) {
            $this->parameters[$code] = CategoryParameter::create(['category_id' => $this->category->id, 'code' => $code, 'name' => $t($name), 'type' => $type, 'unit' => $unit, 'sort_order' => $sort++]);
        }
    }

    /**
     * @param  array<string, int|string>  $values  by parameter code: a number, or an option's English value
     */
    private function ribbon(array $values): Product
    {
        static $n = 0;
        $n++;
        $product = Product::create([
            'seller_id' => $this->seller->id, 'category_id' => $this->category->id, 'brand_id' => Brand::noBrandId(),
            'name' => "Ribbon $n", 'slug' => ['uz' => "r$n-uz", 'ru' => "r$n-ru", 'en' => "r$n-en"], 'status' => 'approved',
        ]);
        $product->prices()->updateOrCreate(['unit' => 'pcs'], ['qty_in_pcs' => 1, 'price' => 1000, 'is_vitrin' => true]);

        foreach ($values as $code => $value) {
            $parameter = $this->parameters[$code];
            $row = ProductParameterValue::create(['product_id' => $product->id, 'category_parameter_id' => $parameter->id, 'value_number' => is_int($value) ? $value : null]);

            if (is_string($value)) {
                $option = CategoryParameterOption::create(['category_parameter_id' => $parameter->id, 'value' => ['uz' => $value, 'ru' => $value.' (ru)', 'en' => $value]]);
                $row->options()->create(['category_parameter_option_id' => $option->id]);
            }
        }

        return $product->load(['images', 'parameterValues.categoryParameter', 'parameterValues.options.categoryParameterOption']);
    }

    public function test_the_drawing_uses_width_length_core_notch_ink_side_and_colour(): void
    {
        $picture = RibbonPicture::for($this->ribbon([
            CategoryParameter::CODE_RIBBON_WIDTH => 110, CategoryParameter::CODE_RIBBON_LENGTH => 300, CategoryParameter::CODE_RIBBON_CORE_WIDTH => 120,
            CategoryParameter::CODE_RIBBON_CORE => '1"', CategoryParameter::CODE_RIBBON_NOTCH => 'Notched',
            CategoryParameter::CODE_RIBBON_INK_SIDE => 'OUT', CategoryParameter::CODE_RIBBON_COLOUR => 'Red',
        ]));

        $this->assertStringContainsString('110 mm × 300 m', $picture->thumb());

        $detail = $picture->detail('Title <b>');
        foreach (['Width 110 mm', 'Core width 120 mm', 'Length 300 m', 'Core ⌀ 1&quot;', 'Notched', 'Ink side: OUT', '#C62828', 'aria-label="Title &lt;b&gt;"'] as $expected) {
            $this->assertStringContainsString($expected, $detail);
        }

        $plain = RibbonPicture::for($this->ribbon([CategoryParameter::CODE_RIBBON_WIDTH => 60, CategoryParameter::CODE_RIBBON_NOTCH => 'No notch']));
        $this->assertStringContainsString('#1D1F22', $plain->detail('x')); // black when no colour is given
        $this->assertSame(2, substr_count($picture->thumb(), 'data-notch')); // the two notches
        $this->assertStringNotContainsString('data-notch', $plain->thumb());
    }

    public function test_the_ribbon_is_drawn_left_centre_or_right_on_a_wider_core_and_the_title_leaves_it_out(): void
    {
        $draw = fn (?string $position, int $core = 150) => RibbonPicture::for($this->ribbon(array_filter([
            CategoryParameter::CODE_RIBBON_WIDTH => 110, CategoryParameter::CODE_RIBBON_LENGTH => 300,
            CategoryParameter::CODE_RIBBON_CORE_WIDTH => $core, CategoryParameter::CODE_RIBBON_POSITION => $position,
        ])))->detail('x');

        // Three different drawings; no answer is the centre.
        $this->assertNotSame($draw('Left'), $draw('Right'));
        $this->assertNotSame($draw('Left'), $draw('Centre'));
        $this->assertSame(preg_replace('/rp[0-9a-f]{8}/', 'id', $draw(null)), preg_replace('/rp[0-9a-f]{8}/', 'id', $draw('Centre')));
        // A core no wider than the ribbon has nowhere to move it.
        $this->assertSame(preg_replace('/rp[0-9a-f]{8}/', 'id', $draw('Left', 110)), preg_replace('/rp[0-9a-f]{8}/', 'id', $draw('Centre', 110)));

        // Saved as Centre when the core is not wider than the ribbon.
        $parameters = CategoryParameter::where('category_id', $this->category->id)->with('options')->get();
        $positionParameter = $parameters->firstWhere('code', CategoryParameter::CODE_RIBBON_POSITION);
        $id = fn (string $name) => $positionParameter->options->first(fn ($option) => $option->value['en'] === $name)->id;
        [$widthId, $coreId] = [$this->parameters[CategoryParameter::CODE_RIBBON_WIDTH]->id, $this->parameters[CategoryParameter::CODE_RIBBON_CORE_WIDTH]->id];
        $this->assertSame($id('Centre'), Product::withCoreWidth($parameters, [$widthId => 110, $coreId => '', $positionParameter->id => $id('Left')])[$positionParameter->id]);
        $this->assertSame($id('Left'), Product::withCoreWidth($parameters, [$widthId => 110, $coreId => 150, $positionParameter->id => $id('Left')])[$positionParameter->id]);

        // Never in the generated title.
        $position = $this->parameters[CategoryParameter::CODE_RIBBON_POSITION]->load('options');
        $left = $position->options->first(fn ($option) => $option->value['en'] === 'Left');
        $title = Product::composeLabel(null, CategoryParameter::where('category_id', $this->category->id)->with('options')->get(), [
            $this->parameters[CategoryParameter::CODE_RIBBON_WIDTH]->id => 110, $position->id => $left->id,
        ], null, 'en');
        $this->assertStringContainsString('110mm', $title);
        $this->assertStringNotContainsString('Left', $title);
    }

    public function test_no_drawing_with_a_photo_without_a_width_or_for_other_products(): void
    {
        $withPhoto = $this->ribbon([CategoryParameter::CODE_RIBBON_WIDTH => 110]);
        $withPhoto->images()->create(['path' => 'items/x.jpg', 'sort_order' => 0]);
        $this->assertNull(RibbonPicture::for($withPhoto->load('images')));

        $this->assertNull(RibbonPicture::for($this->ribbon([CategoryParameter::CODE_RIBBON_LENGTH => 300])));

        $uncoded = CategoryParameter::create(['category_id' => $this->category->id, 'name' => array_fill_keys(config('ribbon.locales'), 'Width'), 'type' => 'number', 'unit' => 'mm']);
        $printer = $this->ribbon([]);
        ProductParameterValue::create(['product_id' => $printer->id, 'category_parameter_id' => $uncoded->id, 'value_number' => 108]);
        $this->assertNull(RibbonPicture::for($printer->load('parameterValues.categoryParameter')));
    }

    public function test_buyers_see_the_drawing_in_lists_and_on_the_product_page(): void
    {
        $product = $this->ribbon([CategoryParameter::CODE_RIBBON_WIDTH => 110, CategoryParameter::CODE_RIBBON_LENGTH => 300]);

        $this->get('/')->assertOk()->assertSee('viewBox="0 0 96 96"', false)->assertSee('110 mm × 300 m');

        $this->get('/products/'.$product->slug['uz'])->assertOk()
            ->assertSee('viewBox="0 0 480 480"', false)
            ->assertSee(__('storefront.ribbon_picture.caption'))
            ->assertDontSee(__('storefront.product_detail.gallery_no_image'));
    }
}
