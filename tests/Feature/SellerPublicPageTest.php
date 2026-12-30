<?php

namespace Tests\Feature;

use App\Livewire\Admin\Sellers\Show as AdminSellerShow;
use App\Livewire\Sellers\Profile\Index as Profile;
use App\Livewire\Storefront\Sellers\Show as SellerPage;
use App\Models\Brand;
use App\Models\Category;
use App\Models\City;
use App\Models\Country;
use App\Models\Product;
use App\Models\Region;
use App\Models\Role;
use App\Models\Seller;
use App\Models\SellerContactEvent;
use App\Models\User;
use App\Services\SitemapGeneratorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** The public company page: /sellers/{slug}. */
class SellerPublicPageTest extends TestCase
{
    use RefreshDatabase;

    private Seller $seller;

    private Category $free;

    private Category $paid;

    protected function setUp(): void
    {
        parent::setUp();

        $names = array_fill_keys(config('ribbon.locales'), 'Tashkent');
        $country = Country::create(['name' => $names]);
        $region = Region::create(['country_id' => $country->id, 'name' => $names]);
        $city = City::create(['region_id' => $region->id, 'name' => $names]);

        $this->seller = Seller::register(
            ['name' => 'Label <Pro> LLC', 'address' => 'A', 'country_id' => $country->id, 'region_id' => $region->id, 'city_id' => $city->id, 'vat_number' => '300123456', 'phone' => '+998711234567'],
            ['name' => 'Owner', 'email' => 'owner@example.test', 'password' => 'password', 'locale' => 'en'],
        );
        $this->seller->forceFill(['status' => 'approved', 'free_period_eligible' => false])->save();

        $this->free = $this->category('Ribbons', false);
        $this->paid = $this->category('Printers', true);
    }

    private function category(string $name, bool $paid): Category
    {
        return Category::create([
            'name' => ['uz' => $name, 'ru' => $name, 'en' => $name],
            'slug' => ['uz' => strtolower($name).'-uz', 'ru' => strtolower($name).'-ru', 'en' => strtolower($name).'-en'],
            'is_active' => true, 'requires_subscription' => $paid,
        ]);
    }

    private function product(Category $category, string $name, string $status = 'approved'): Product
    {
        static $n = 0;
        $n++;

        return Product::create([
            'seller_id' => $this->seller->id, 'category_id' => $category->id,
            'brand_id' => (Brand::first() ?? Brand::create(['name' => 'No Brand']))->id,
            'name' => $name, 'slug' => ['uz' => "sp$n-uz", 'ru' => "sp$n-ru", 'en' => "sp$n-en"], 'status' => $status,
        ]);
    }

    private function superAdmin(): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('slug', 'super-admin')->firstOrFail());

        return $user;
    }

    public function test_the_page_shows_the_company_and_only_products_buyers_can_see(): void
    {
        $ribbon = $this->product($this->free, 'Visible ribbon');
        $this->product($this->free, 'Pending ribbon', 'pending');
        $this->product($this->paid, 'Unpaid printer'); // no subscription

        $this->assertSame('label-pro-llc', $this->seller->slug);

        $this->get('/sellers/label-pro-llc')->assertOk()
            ->assertSee('Label <Pro> LLC')           // escaped by Blade
            ->assertDontSee('Label <Pro> LLC', false)
            ->assertSee('Visible ribbon')
            ->assertDontSee('Pending ribbon')
            ->assertDontSee('Unpaid printer')
            // Never in the first HTML: the phone and the tax number.
            ->assertDontSee('+998711234567')
            ->assertDontSee('300123456');

        // Product rows link back to this page.
        $this->get(route('storefront.catalog.show', ['categorySlug' => 'ribbons-uz']))->assertOk()->assertSee('/sellers/label-pro-llc')
            // Plain facts for answer engines: how many companies sell here.
            ->assertSee(__('storefront.catalog.intro_sellers', ['count' => 1]))
            ->assertSee(__('storefront.catalog.intro_order'));

        // The price data says what the price buys: a box of 12, at least 24 pieces.
        $ribbon->prices()->update(['is_vitrin' => false]);
        $ribbon->prices()->create(['unit' => 'box', 'qty_in_pcs' => 12, 'price' => 11000, 'is_vitrin' => true]);
        $ribbon->update(['moq_pcs' => 24]);

        $html = $this->get(route('storefront.products.show', ['productSlug' => 'sp1-uz']))->assertOk()->getContent();
        $this->assertStringContainsString('"unitText":"box"', $html);
        $this->assertMatchesRegularExpression('/"referenceQuantity":\{[^}]*"value":12/', $html);
        $this->assertMatchesRegularExpression('/"eligibleQuantity":\{[^}]*"minValue":24/', $html);
        $this->assertMatchesRegularExpression('/"seller":\{[^}]*label-pro-llc/', $html);
    }

    public function test_only_an_approved_company_has_a_page(): void
    {
        $this->get('/sellers/no-such-company')->assertNotFound();

        foreach (['pending', 'suspended', 'rejected'] as $status) {
            $this->seller->forceFill(['status' => $status])->save();
            $this->get('/sellers/label-pro-llc')->assertNotFound();
            $this->assertNull($this->seller->fresh()->publicUrl());
        }
    }

    public function test_the_slug_is_unique_and_never_a_reserved_word(): void
    {
        $this->assertSame('label-pro-llc-2', Seller::uniqueSlug('Label Pro LLC'));
        $this->assertSame('register-2', Seller::uniqueSlug('Register'));
        $this->get('/sellers/register')->assertOk(); // still the sign-up page
    }

    public function test_show_phone_reveals_it_logs_one_lead_and_is_limited(): void
    {
        $page = Livewire::test(SellerPage::class, ['sellerSlug' => 'label-pro-llc'])
            ->assertDontSee('+998711234567')
            ->call('revealPhone')
            ->assertSee('+998711234567');

        $page->call('revealPhone');
        $event = SellerContactEvent::sole(); // the same visitor counts once a day
        $this->assertSame([$this->seller->id, null, 'phone_reveal'], [$event->seller_id, $event->product_id, $event->type]);

        for ($i = 0; $i < 10; $i++) {
            $page->call('revealPhone');
        }
        $page->assertHasErrors('phone');
    }

    public function test_the_about_text_is_public_only_after_staff_approve_it(): void
    {
        $owner = $this->seller->users()->first();
        $employee = $this->seller->addEmployee(['name' => 'Emp', 'email' => 'emp@example.test', 'password' => 'password']);
        $admin = $this->superAdmin();

        Livewire::actingAs($employee)->test(Profile::class)->set('about', 'Hacked')->call('saveAbout')->assertForbidden();

        Livewire::actingAs($owner)->test(Profile::class)
            ->set('about', "Zebra partner since 2015.\n<script>alert(1)</script>")
            ->call('saveAbout')
            ->assertHasNoErrors()
            ->assertSee(__('sellers.about.waiting'));

        $this->get('/sellers/label-pro-llc')->assertOk()->assertDontSee('Zebra partner since 2015.');

        // Rejected: nothing public, the seller sees why.
        Livewire::actingAs($admin)->test(AdminSellerShow::class, ['seller' => $this->seller->fresh()])
            ->assertSee('Zebra partner since 2015.')
            ->call('rejectAbout')->assertHasErrors('aboutRejectReason')
            ->set('aboutRejectReason', 'No scripts, please')
            ->call('rejectAbout')->assertHasNoErrors();
        $this->assertNull($this->seller->fresh()->about);
        Livewire::actingAs($owner)->test(Profile::class)->assertSee('No scripts, please');

        // Approved: public, and escaped.
        Livewire::actingAs($owner)->test(Profile::class)->set('about', 'Zebra partner <b>since</b> 2015.')->call('saveAbout');
        Livewire::actingAs($admin)->test(AdminSellerShow::class, ['seller' => $this->seller->fresh()])->call('approveAbout');

        $this->get('/sellers/label-pro-llc')->assertOk()
            ->assertSee('Zebra partner <b>since</b> 2015.')
            ->assertDontSee('<b>since</b>', false);
        $this->assertSame($admin->id, $this->seller->fresh()->about_moderated_by);

        // A new version waits while the approved one stays public.
        Livewire::actingAs($owner)->test(Profile::class)->set('about', 'New text')->call('saveAbout');
        $this->get('/sellers/label-pro-llc')->assertSee('Zebra partner')->assertDontSee('New text');

        // Too long is refused.
        Livewire::actingAs($owner)->test(Profile::class)->set('about', str_repeat('a', Seller::ABOUT_MAX + 1))->call('saveAbout')->assertHasErrors('about');
    }

    public function test_approved_companies_are_in_the_sitemap(): void
    {
        // Nothing on the storefront yet: the page is noindex and not in the sitemap.
        $this->get('/sellers/label-pro-llc')->assertOk()->assertSee('noindex', false);
        $this->assertStringNotContainsString('/sellers/label-pro-llc', app(SitemapGeneratorService::class)->generate());

        $this->product($this->free, 'Visible ribbon');
        $xml = app(SitemapGeneratorService::class)->generate();

        $this->assertStringContainsString('/sellers/label-pro-llc', $xml);

        // Indexable, each language with its own canonical, and no private data in the markup.
        $this->get('/sellers/label-pro-llc')->assertOk()->assertDontSee('noindex', false)
            ->assertSee('<link rel="canonical" href="'.url('/sellers/label-pro-llc').'"', false)
            ->assertSee('BreadcrumbList', false)->assertSee('ItemList', false)
            ->assertDontSee('+998711234567')->assertDontSee('300123456');
        $this->get('/sellers/label-pro-llc?lang=ru')->assertOk()->assertSee('<link rel="canonical" href="'.url('/sellers/label-pro-llc').'?lang=ru"', false);

        $this->seller->forceFill(['status' => 'suspended'])->save();
        $this->assertStringNotContainsString('/sellers/label-pro-llc', app(SitemapGeneratorService::class)->generate());
    }
}
