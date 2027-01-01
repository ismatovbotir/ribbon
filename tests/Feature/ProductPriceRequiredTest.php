<?php

namespace Tests\Feature;

use App\Livewire\Admin\Products\Show as AdminProductShow;
use App\Livewire\Sellers\Products\Create;
use App\Livewire\Sellers\Products\Edit;
use App\Models\Brand;
use App\Models\Category;
use App\Models\City;
use App\Models\Country;
use App\Models\Product;
use App\Models\Region;
use App\Models\Role;
use App\Models\Seller;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** A product can't reach the storefront at 0 UZS (QA N4-02). */
class ProductPriceRequiredTest extends TestCase
{
    use RefreshDatabase;

    private Seller $seller;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $names = array_fill_keys(config('ribbon.locales'), 'X');
        $country = Country::create(['name' => $names]);
        $region = Region::create(['country_id' => $country->id, 'name' => $names]);
        $city = City::create(['region_id' => $region->id, 'name' => $names]);

        $this->seller = Seller::register(
            ['name' => 'Seller', 'address' => 'A', 'country_id' => $country->id, 'region_id' => $region->id,
                'city_id' => $city->id, 'vat_number' => '2001', 'phone' => '+998901234567'],
            ['name' => 'Owner', 'email' => 'owner@example.test', 'password' => 'password', 'locale' => 'uz'],
        );
        $this->seller->forceFill(['status' => 'approved'])->save();

        Brand::first() ?? Brand::create(['name' => 'No Brand']);

        $this->category = Category::create([
            'name' => $names,
            'slug' => array_fill_keys(config('ribbon.locales'), 'ribbons'),
            'is_active' => true,
            'requires_subscription' => false,
        ]);
    }

    private function createForm()
    {
        return Livewire::actingAs($this->seller->users()->firstOrFail())
            ->test(Create::class)
            ->set('categoryId', $this->category->id);
    }

    #[DataProvider('invalidPrices')]
    public function test_create_form_rejects_a_missing_or_non_positive_price(?string $price): void
    {
        $this->createForm()
            ->set('pcsPrice', $price)
            ->call('save')
            ->assertHasErrors(['pcsPrice']);

        $this->assertSame(0, Product::count());
    }

    public function test_the_create_form_goes_step_by_step_and_stops_on_a_step_with_a_mistake(): void
    {
        $form = $this->createForm()->set('nameExtra', 'Test Roll')->assertSet('step', 1);

        // Forward only through Next: a step number sent by the client is ignored.
        $form->call('goToStep', 5)->assertSet('step', 1);

        $form->call('submit')->assertHasNoErrors()->assertSet('step', 2)
            ->call('submit')->assertHasErrors(['pcsPrice'])->assertSet('step', 2);
        $this->assertSame(0, Product::count());

        $form->set('pcsPrice', '1500')->call('submit')->assertHasNoErrors()->assertSet('step', 3)
            ->call('goToStep', 2)->assertSet('step', 2);

        // Create called early still checks everything and shows the step with the mistake.
        $form->set('pcsPrice', '')->call('save')->assertHasErrors(['pcsPrice'])->assertSet('step', 2);
        $this->assertSame(0, Product::count());

        // Last step: the address the system made is only shown; Create stores the one it composes itself.
        $form->set('pcsPrice', '1500')->call('submit')->assertSet('step', 3)
            ->call('submit')->assertSet('step', 4)->assertSee('/products/test-roll')
            ->assertSee(__('sellers.products.create.address_intro'));
        $this->assertSame(0, Product::count());

        $form->call('submit')->assertHasNoErrors();
        $this->assertSame(1, Product::count());
        $form->assertDontSeeHtml('wire:model="slug');
    }

    public function test_a_box_can_be_added_while_creating_and_an_empty_box_price_is_the_multiple(): void
    {
        // A box price without the quantity makes no sense.
        $this->createForm()->set('pcsPrice', '1500')->set('unitRows', [['unit' => 'box', 'qty' => null, 'price' => '30000']])->call('save')->assertHasErrors(['unitRows.0.qty']);
        $this->assertSame(0, Product::count());

        $this->createForm()->set('pcsPrice', '1500')->set('unitRows', [['unit' => 'box', 'qty' => '24', 'price' => null]])->call('save')->assertHasNoErrors();
        $product = Product::sole();
        $box = $product->prices()->where('unit', 'box')->sole();
        $this->assertSame(24, (int) $box->qty_in_pcs);
        $this->assertEquals(36000, $box->price);
        $this->assertFalse($box->is_vitrin);
        $this->assertTrue($product->prices()->where('unit', 'pcs')->sole()->is_vitrin);

        // Two rows for the same unit, or a unit outside pack and box, are refused.
        $this->createForm()->set('pcsPrice', '1500')
            ->set('unitRows', [['unit' => 'box', 'qty' => '10', 'price' => null], ['unit' => 'box', 'qty' => '20', 'price' => null]])
            ->call('save')->assertHasErrors(['unitRows.0.unit']);
        $this->createForm()->set('pcsPrice', '1500')->set('unitRows', [['unit' => 'pallet', 'qty' => '10', 'price' => null]])
            ->call('save')->assertHasErrors(['unitRows.0.unit']);
        $this->assertSame(1, Product::count());

        // The edit page does the same when a unit is added with the price left empty.
        Livewire::actingAs($this->seller->users()->firstOrFail())->test(Edit::class, ['product' => $product])
            ->call('startEnable', 'pack')
            ->set('newRowForm.pack.qty_in_pcs', 6)
            ->call('saveEnable', 'pack')
            ->assertHasNoErrors();
        $this->assertEquals(9000, $product->prices()->where('unit', 'pack')->sole()->price);
    }

    public function test_a_box_price_typed_by_the_seller_is_kept(): void
    {
        $this->createForm()->set('pcsPrice', '1500')->call('addUnitRow')->set('unitRows.0.unit', 'box')->set('unitRows.0.qty', '24')->set('unitRows.0.price', '33000')->call('save')->assertHasNoErrors();

        $this->assertEquals(33000, Product::sole()->prices()->where('unit', 'box')->sole()->price);
    }

    public function test_the_roll_unit_exists_only_where_the_category_sells_in_rolls(): void
    {
        // An ordinary category: pcs, pack, box.
        $this->createForm()->set('pcsPrice', '15')->set('unitRows', [['unit' => 'roll', 'qty' => '1000', 'price' => null]])->call('save')->assertHasErrors(['unitRows.0.unit']);
        $this->assertSame(0, Product::count());

        // Labels: pcs, roll, pack, box.
        $this->category->update(['sells_in_rolls' => true]);
        $this->createForm()->set('pcsPrice', '15')
            ->set('unitRows', [['unit' => 'roll', 'qty' => '1000', 'price' => null], ['unit' => 'box', 'qty' => '20000', 'price' => null]])
            ->set('moqPcs', 2)->set('moqUnit', 'roll')
            ->call('save')->assertHasNoErrors();

        $product = Product::sole();
        $this->assertEquals(15000, $product->prices()->where('unit', 'roll')->sole()->price);
        $this->assertSame([2, 'roll'], $product->moqInUnit());

        $edit = Livewire::actingAs($this->seller->users()->firstOrFail())->test(Edit::class, ['product' => $product])
            ->assertSee(__('sellers.products.unit.roll'))
            ->set('priceForm.roll.price', '14000');
        $this->assertEquals(14000, $product->prices()->where('unit', 'roll')->sole()->price);

        // Where one piece is a roll, the forms say so and there is no separate roll unit.
        $this->category->update(['sells_in_rolls' => false, 'pcs_is_roll' => true]);
        $this->assertSame(['pack', 'box'], $this->category->fresh()->extraUnits());
        $this->assertSame(__('sellers.products.unit.pcs').' ('.__('sellers.products.unit.roll').')', $this->category->fresh()->pcsUnitName());
        Livewire::actingAs($this->seller->users()->firstOrFail())->test(Edit::class, ['product' => $product->fresh()])->assertSee($this->category->fresh()->pcsUnitName());
    }

    public function test_the_minimum_order_is_stated_in_one_of_the_products_own_units(): void
    {
        // A box that doesn't exist can't be the unit.
        $this->createForm()->set('pcsPrice', '1500')->set('moqPcs', 2)->set('moqUnit', 'box')->call('save')->assertHasErrors(['moqUnit']);

        $this->createForm()->set('pcsPrice', '1500')->set('unitRows', [['unit' => 'box', 'qty' => '24', 'price' => null]])->set('moqPcs', 2)->set('moqUnit', 'box')->call('save')->assertHasNoErrors();
        $product = Product::sole();
        $this->assertSame(48, $product->moqInPcs());
        $this->assertSame([2, 'box'], $product->moqInUnit());
        $this->assertStringContainsString('48', $product->moqLabel());

        $edit = Livewire::actingAs($this->seller->users()->firstOrFail())->test(Edit::class, ['product' => $product])
            ->assertSet('moqPcs', 2)->assertSet('moqUnit', 'box');

        // The box now holds 20: still 2 boxes.
        $edit->set('priceForm.box.qty_in_pcs', 20);
        $this->assertSame(40, $product->fresh()->moqInPcs());

        // A unit the product doesn't have is refused.
        $edit->set('moqUnit', 'pack')->call('saveMoq')->assertHasErrors(['moqUnit']);

        // Removing the box keeps the amount, in pcs.
        $edit->call('confirmRemove', 'box')->call('removeUnit')->assertSet('moqUnit', 'pcs')->assertSet('moqPcs', 40);
        $this->assertSame([40, 'pcs'], $product->fresh()->moqInUnit());
    }

    public static function invalidPrices(): array
    {
        return [[null], ['0'], ['-5'], ['abc']];
    }

    public function test_create_form_saves_the_price_on_the_pcs_row(): void
    {
        $this->createForm()
            ->set('pcsPrice', '12500')
            ->call('save')
            ->assertHasNoErrors();

        $product = Product::sole();
        $price = $product->prices()->sole();

        // Live at once: no staff approval (see ProductPublishedWithoutApprovalTest).
        $this->assertSame('approved', $product->status);
        $this->assertSame('pcs', $price->unit);
        $this->assertTrue($price->is_vitrin);
        $this->assertEquals(12500, $price->price);
    }

    private function pendingProduct(): Product
    {
        return Product::create([
            'seller_id' => $this->seller->id,
            'category_id' => $this->category->id,
            'brand_id' => Brand::first()->id,
            'name' => 'Ribbon',
            'slug' => ['uz' => 'p-uz', 'ru' => 'p-ru', 'en' => 'p-en'],
            'status' => 'pending',
        ]);
    }

    private function superAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->roles()->attach(Role::where('slug', 'super-admin')->firstOrFail());

        return $admin;
    }

    public function test_moderation_refuses_to_approve_an_unpriced_product(): void
    {
        $product = $this->pendingProduct();

        Livewire::actingAs($this->superAdmin())
            ->test(AdminProductShow::class, ['product' => $product])
            ->call('approve')
            ->assertHasErrors(['approve'])
            ->assertSee(__('admin.products.price_required_to_approve'));

        $this->assertSame('pending', $product->fresh()->status);
        $this->assertSame(0, Product::visibleOnStorefront()->count());
    }

    public function test_moderation_refuses_when_any_enabled_unit_has_no_price(): void
    {
        $product = $this->pendingProduct();
        $product->prices()->where('unit', 'pcs')->firstOrFail()->update(['price' => 1000]);
        $product->prices()->create(['unit' => 'box', 'qty_in_pcs' => 10, 'price' => 0, 'is_vitrin' => false]);

        $this->assertFalse($product->hasCompletePricing());
    }

    public function test_moderation_approves_a_priced_product(): void
    {
        $product = $this->pendingProduct();
        $product->prices()->where('unit', 'pcs')->firstOrFail()->update(['price' => 1000]);

        Livewire::actingAs($this->superAdmin())
            ->test(AdminProductShow::class, ['product' => $product])
            ->call('approve')
            ->assertHasNoErrors();

        $this->assertSame('approved', $product->fresh()->status);
    }

    public function test_the_model_itself_refuses_to_approve_an_unpriced_product(): void
    {
        $product = $this->pendingProduct();

        $this->expectException(LogicException::class);

        $product->approve($this->superAdmin());
    }
}
