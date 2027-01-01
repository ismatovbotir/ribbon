<?php

namespace Tests\Feature;

use App\Livewire\Admin\Products\Index as AdminProductIndex;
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
use App\Models\TelegramOutboxMessage;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * A seller's new product is live at once (owner, 2026-12-31). The Super
 * Admin is told on Telegram and ticks "I saw it" on a "not seen" list.
 */
class ProductPublishedWithoutApprovalTest extends TestCase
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
            ['name' => 'Acme <Labels>', 'address' => 'A', 'country_id' => $country->id, 'region_id' => $region->id,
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

        $this->seed(PermissionSeeder::class);
        TelegramOutboxMessage::query()->delete();
    }

    private function staff(bool $superAdmin): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(
            Role::where('type', 'admin')->where($superAdmin ? ['is_super_admin' => true] : ['slug' => 'moderator'])->firstOrFail()
        );

        return $user;
    }

    private function newProduct(): Product
    {
        Livewire::actingAs($this->seller->users()->firstOrFail())
            ->test(Create::class)
            ->set('categoryId', $this->category->id)
            ->set('nameExtra', 'Test Roll')
            ->set('pcsPrice', '1500')
            ->call('save')
            ->assertHasNoErrors();

        return Product::firstOrFail();
    }

    public function test_a_new_product_is_live_at_once_and_not_seen(): void
    {
        $product = $this->newProduct();

        $this->assertSame('approved', $product->status);
        $this->assertNull($product->moderated_by);
        $this->assertTrue($product->isNotSeen());
        $this->assertSame(1, Product::query()->visibleOnStorefront()->count());
        $this->assertSame(1, Product::query()->notSeen()->count());
    }

    public function test_the_super_admin_is_told_on_telegram_without_any_buyer_data(): void
    {
        config(['services.telegram.bot_token' => 'TEST', 'services.telegram.super_admin_chat_id' => '42']);

        $product = $this->newProduct();

        $message = TelegramOutboxMessage::firstOrFail();
        $this->assertSame(1, TelegramOutboxMessage::count());
        $this->assertSame('42', (string) $message->chat_id);
        $this->assertStringContainsString('New product', $message->text);
        $this->assertStringContainsString('Acme &lt;Labels&gt;', $message->text); // escaped, so Telegram accepts it
        $this->assertStringContainsString('1 500 UZS', $message->text);
        $this->assertStringContainsString('/admin/products/'.$product->id, $message->text);
    }

    public function test_the_super_admin_ticks_i_saw_it_and_a_moderator_cannot(): void
    {
        $product = $this->newProduct();

        Livewire::actingAs($this->staff(false))->test(AdminProductIndex::class)
            ->call('markSeen', $product->id)->assertForbidden();
        Livewire::actingAs($this->staff(false))->test(AdminProductShow::class, ['product' => $product])
            ->call('markSeen')->assertForbidden();
        $this->assertTrue($product->fresh()->isNotSeen());

        $admin = $this->staff(true);
        Livewire::actingAs($admin)->test(AdminProductIndex::class)
            ->set('status', 'not_seen')->assertSee($product->name)
            ->call('markSeen', $product->id)
            ->assertDontSee($product->name);

        $product->refresh();
        $this->assertFalse($product->isNotSeen());
        $this->assertSame($admin->id, (int) $product->seen_by);
        $this->assertSame('approved', $product->status); // still live
    }

    public function test_a_seller_edit_keeps_the_product_live_and_puts_it_back_on_the_list(): void
    {
        $product = $this->newProduct();
        $product->markSeen($this->staff(true));

        Livewire::actingAs($this->seller->users()->firstOrFail())
            ->test(Edit::class, ['product' => $product])
            ->set('priceForm.pcs.price', '1700');

        $product->refresh();
        $this->assertSame('approved', $product->status);
        $this->assertTrue($product->isNotSeen());
        $this->assertSame(0, TelegramOutboxMessage::count()); // only a new product is announced
    }

    public function test_a_blocked_product_is_not_republished_or_listed_as_not_seen(): void
    {
        $product = $this->newProduct();
        $product->suspend($this->staff(true), 'Wrong category');

        $product->publish();
        $product->changedBySeller();

        $product->refresh();
        $this->assertSame('suspended', $product->status);
        $this->assertFalse($product->isNotSeen());
        $this->assertSame(0, Product::query()->notSeen()->count());
        $this->assertSame(0, Product::query()->visibleOnStorefront()->count());
    }

    public function test_the_first_live_product_in_a_paid_category_starts_the_free_period(): void
    {
        $this->category->forceFill(['requires_subscription' => true])->save();

        $this->newProduct();

        $this->seller->refresh();
        $this->assertNotNull($this->seller->free_period_starts_on);
        $this->assertNotNull($this->seller->subscription_paid_until);
    }
}
