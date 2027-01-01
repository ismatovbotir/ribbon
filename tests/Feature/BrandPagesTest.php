<?php

namespace Tests\Feature;

use App\Livewire\Admin\Brands\Index;
use App\Livewire\Admin\Brands\Index as Brands;
use App\Models\Brand;
use App\Models\Category;
use App\Models\City;
use App\Models\ContentTask;
use App\Models\Country;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Region;
use App\Models\Role;
use App\Models\Seller;
use App\Models\Setting;
use App\Models\User;
use App\Services\Bot\Ai\ClaudeClient;
use App\Services\Bot\Ai\FakeClaudeClient;
use App\Services\Content\ContentWriter;
use App\Services\SitemapGeneratorService;
use Database\Seeders\BrandInfoSeeder;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class BrandPagesTest extends TestCase
{
    use RefreshDatabase;

    private FakeClaudeClient $claude;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
        config(['services.anthropic.key' => 'key']);
        Setting::current()->update(['content_ai_enabled' => true, 'content_ai_monthly_usd' => 5]);

        $this->claude = new FakeClaudeClient;
        $this->app->when(ContentWriter::class)->needs(ClaudeClient::class)->give(fn () => $this->claude);
    }

    private function admin(string $role = 'super-admin'): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('slug', $role)->firstOrFail());

        return $user;
    }

    private function adminWith(string ...$permissions): User
    {
        $role = Role::create(['type' => 'admin', 'name' => implode(' ', $permissions), 'slug' => 'r-'.uniqid(), 'is_super_admin' => false]);
        $role->permissions()->attach(Permission::whereIn('slug', $permissions)->pluck('id'));
        $user = User::factory()->create();
        $user->roles()->attach($role);

        return $user;
    }

    private function texts(string $text = 'Maker of printers.'): array
    {
        return array_fill_keys(config('ribbon.locales'), $text);
    }

    private function brand(array $attributes = []): Brand
    {
        return Brand::create($attributes + ['name' => 'Zebra', 'description' => $this->texts()]);
    }

    private function seller(): Seller
    {
        $country = Country::create(['name' => $this->texts('UZ')]);
        $region = $country->regions()->create(['name' => $this->texts('Region')]);
        $city = $region->cities()->create(['name' => $this->texts('City')]);

        return Seller::register(
            ['name' => 'Own Co', 'address' => 'A', 'country_id' => $country->id, 'region_id' => $region->id,
                'city_id' => $city->id, 'vat_number' => '200100001', 'phone' => '+998901234561'],
            ['name' => 'Owner', 'email' => 'owner@example.test', 'password' => 'password', 'locale' => 'uz'],
        );
    }

    private function work(): void
    {
        $this->artisan('content:write')->assertSuccessful();
    }

    public function test_only_a_shared_brand_described_in_every_language_has_a_page(): void
    {
        $full = $this->brand();
        $partial = $this->brand(['name' => 'TSC', 'description' => ['uz' => 'Bor', 'ru' => '', 'en' => 'Yes']]);
        $empty = $this->brand(['name' => 'Godex', 'description' => null]);
        $none = $this->brand(['name' => Brand::NO_BRAND]);
        $seller = $this->seller();
        $own = $this->brand(['name' => 'OwnMark', 'seller_id' => $seller->id]);

        $this->assertSame([$full->id], Brand::query()->withPage()->pluck('id')->all());
        $this->assertTrue($full->hasPage());
        $this->assertSame(route('storefront.brands.show', ['brandSlug' => 'zebra']), $full->pageUrl());

        $list = $this->get('/brands')->assertOk()->assertSee('Zebra');

        foreach ([$partial, $empty, $none, $own] as $brand) {
            $this->assertFalse($brand->hasPage(), $brand->name);
            $this->assertNull($brand->pageUrl());
            $this->get('/brands/'.$brand->slug)->assertNotFound();
            $list->assertDontSee('/brands/'.$brand->slug, false);
        }

        $this->get('/brands/nothing')->assertNotFound();
    }

    public function test_slugs_are_unique_and_kept_on_rename(): void
    {
        $first = Brand::create(['name' => 'Point Mobile']);
        $second = Brand::create(['name' => 'Point-Mobile']);
        $first->update(['name' => 'Renamed']);

        $this->assertSame(['point-mobile', 'point-mobile-2'], [$first->slug, $second->slug]);

        $quiet = Brand::withoutEvents(fn () => Brand::create(['name' => 'Quiet']));
        Brand::fillMissingSlugs();
        $this->assertSame('quiet', $quiet->fresh()->slug);
    }

    public function test_the_page_shows_escaped_paragraphs_and_a_safe_external_link(): void
    {
        $brand = $this->brand([
            'website' => 'https://www.zebra.com/uz',
            'description' => $this->texts("First <script>alert(1)</script><b>bold</b>.\r\n\r\n\r\nSecond \"quoted\" & more."),
        ]);

        $this->assertSame("First alert(1)bold.\n\nSecond \"quoted\" & more.", $brand->fresh()->description['en']);

        $this->get($brand->pageUrl())->assertOk()
            ->assertSee('<p>First alert(1)bold.</p>', false)
            ->assertSee('<p>Second &quot;quoted&quot; &amp; more.</p>', false)
            ->assertDontSee('<script>alert(1)', false)
            ->assertSee('rel="nofollow noopener"', false)
            ->assertSee('www.zebra.com')
            ->assertDontSee(__('storefront.brands.view_products'));

        // Not through the form: still never printed as a link.
        $brand->update(['website' => 'javascript:alert(1)']);
        $this->get($brand->pageUrl())->assertOk()->assertDontSee('javascript:alert', false);
    }

    /** @return Collection<string, array<string, mixed>> the page's JSON-LD by @type */
    private function schemas(string $url): Collection
    {
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $this->get($url)->assertOk()->getContent(), $found);

        return collect($found[1])->map(fn (string $json) => json_decode($json, true))->keyBy('@type');
    }

    public function test_the_brand_pages_have_meta_and_structured_data(): void
    {
        $brand = $this->brand(['website' => 'https://zebra.com', 'logo_path' => 'brands/zebra.png', 'description' => $this->texts(str_repeat('word ', 60))]);
        $url = $brand->pageUrl();
        $list = route('storefront.brands.index');

        $page = $this->get($url)->assertOk()
            ->assertSee('<link rel="canonical" href="'.$url.'">', false)
            ->assertSee('<link rel="alternate" hreflang="en" href="'.$url.'?lang=en">', false);
        preg_match('#<meta name="description" content="([^"]*)">#', $page->getContent(), $meta);
        $this->assertStringEndsWith('word…', $meta[1]);
        $this->assertLessThanOrEqual(161, mb_strlen($meta[1]));

        $schemas = $this->schemas($url);
        $this->assertSame('Zebra', $schemas['Brand']['name']);
        $this->assertSame($url, $schemas['Brand']['url']);
        $this->assertSame($brand->logoUrl(), $schemas['Brand']['logo']);
        $this->assertSame('https://zebra.com', $schemas['Brand']['sameAs']);
        $this->assertSame([url('/'), $list, $url], array_column($schemas['BreadcrumbList']['itemListElement'], 'item'));

        $this->get('/brands')->assertSee('<link rel="canonical" href="'.$list.'">', false)
            ->assertSee('<meta name="description" content="'.e(__('storefront.seo.brands_description')).'">', false);
        $this->assertSame($url, $this->schemas('/brands')['ItemList']['itemListElement'][0]['url']);
    }

    public function test_a_products_brand_data_links_to_the_brand_page(): void
    {
        // The placeholder comes first: product data never names brand id 1.
        $this->brand(['name' => Brand::NO_BRAND, 'description' => null]);
        $brand = $this->brand();
        $seller = $this->seller();
        $seller->forceFill(['status' => 'approved', 'approved_at' => now()])->save();
        $category = Category::create(['name' => $this->texts('Ribbons'), 'slug' => $this->texts('ribbons'), 'is_active' => true, 'requires_subscription' => false]);
        Product::create([
            'seller_id' => $seller->id, 'category_id' => $category->id, 'brand_id' => $brand->id,
            'name' => 'Item', 'slug' => $this->texts('item'), 'status' => 'approved',
        ]);

        $url = route('storefront.products.show', ['productSlug' => 'item']);
        $this->assertSame($brand->pageUrl(), $this->schemas($url)['Product']['brand']['url']);

        $brand->update(['description' => null]);
        $this->assertArrayNotHasKey('url', $this->schemas($url)['Product']['brand']);
    }

    public function test_the_sitemap_and_llms_txt_list_brands_only_when_one_has_a_page(): void
    {
        $list = route('storefront.brands.index');
        $brand = $this->brand(['description' => null]);

        $this->assertStringNotContainsString($list, app(SitemapGeneratorService::class)->generate());
        $this->get('/llms.txt')->assertDontSee('## Brands');

        $brand->update(['description' => $this->texts()]);
        $xml = app(SitemapGeneratorService::class)->generate();

        foreach ([$list, $brand->pageUrl()] as $url) {
            $this->assertStringContainsString('<loc>'.$url.'</loc>', $xml);
            $this->assertStringContainsString('<loc>'.$url.'?lang=ru</loc>', $xml);
        }

        $this->get('/llms.txt')->assertSee('['.$brand->name.']('.$brand->pageUrl().'?lang=en): Maker of printers.', false);
    }

    public function test_the_menu_places_brands_right_after_sellers(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        $sellers = 'href="'.route('storefront.sellers.index').'"';
        $brands = 'href="'.route('storefront.brands.index').'"';
        $articles = 'href="'.route('storefront.articles.index').'"';

        // Strip, drawer and footer.
        $this->assertSame(3, substr_count($html, $brands));

        preg_match_all('#'.preg_quote($sellers, '#').'|'.preg_quote($brands, '#').'|'.preg_quote($articles, '#').'#', $html, $found);
        $order = implode(' ', array_map(fn (string $href) => [$sellers => 'S', $brands => 'B', $articles => 'A'][$href], $found[0]));

        // Strip and drawer go on to Articles; the footer keeps Brands under Sellers.
        $this->assertSame(3, substr_count($order, 'S B'));
        $this->assertGreaterThanOrEqual(1, substr_count($order, 'S B A'));
    }

    public function test_only_staff_who_manage_the_catalog_add_and_edit(): void
    {
        $brand = $this->brand(['description' => null]);

        $this->get(route('admin.brands.index'))->assertRedirect();
        Livewire::actingAs(User::factory()->create())->test(Brands::class)->assertForbidden();
        Livewire::actingAs($this->adminWith('content.manage'))->test(Brands::class)->assertForbidden();

        // Access lost while the modal was open: every action checks again.
        $page = Livewire::actingAs($user = $this->admin('moderator'))->test(Brands::class)
            ->call('startEdit', $brand->id)->assertSee(__('admin.brand_page.ai_button'));
        $page->set('description', $this->texts());
        $user->roles()->detach();
        $this->actingAs($user->fresh());
        $page->call('saveBrand')->assertForbidden();
        $this->assertNull($brand->fresh()->description);

        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::actingAs($this->admin())->test(Brands::class)->call('startEdit', $brand->id)->set('editingBrandId', 999);
    }

    public function test_the_modal_adds_a_brand_with_its_page_and_closes(): void
    {
        Livewire::actingAs($this->admin('moderator'))->test(Brands::class)
            ->assertDontSeeHtml('id="brand-form"')
            ->call('openCreate')->assertSeeHtml('aria-modal="true"')->assertSeeHtml('id="brand-form"')
            ->call('saveBrand')->assertHasErrors('name')->assertSet('showForm', true)
            ->set('name', 'Honeywell')->set('website', 'https://honeywell.com')->set('description', $this->texts())
            ->call('saveBrand')->assertHasNoErrors()->assertSet('showForm', false)
            ->assertSee('Honeywell')->assertSee(__('admin.brand_page.badge_live'));

        $this->assertTrue(Brand::sole()->hasPage());
    }

    public function test_a_company_brand_and_no_brand_have_no_page_fields(): void
    {
        $seller = $this->seller();

        foreach ([$this->brand(['name' => Brand::NO_BRAND, 'description' => null]), $this->brand(['name' => 'OwnMark', 'seller_id' => $seller->id, 'description' => null])] as $brand) {
            Livewire::actingAs($this->admin())->test(Brands::class)
                ->call('startEdit', $brand->id)
                ->assertDontSee(__('admin.brand_page.heading'))
                ->set('description', $this->texts())->set('website', 'https://x.com')
                ->call('saveBrand')->assertHasNoErrors();

            $this->assertNull($brand->fresh()->description);
            $this->assertNull($brand->fresh()->website);
        }
    }

    public function test_the_description_is_all_languages_or_none_and_the_website_is_http(): void
    {
        $brand = $this->brand(['description' => null]);
        $page = Livewire::actingAs($this->admin())->test(Brands::class)->call('startEdit', $brand->id);

        $page->set('description.uz', 'Faqat')->call('saveBrand')->assertHasErrors(['description.ru', 'description.en'])->assertHasNoErrors('description.uz')->assertSet('showForm', true);
        $page->set('description', $this->texts('<i></i>'))->set('description.en', 'x')->call('saveBrand')->assertHasErrors('description.ru');
        $page->set('description', $this->texts(str_repeat('a', 2001)))->call('saveBrand')->assertHasErrors('description.uz');

        foreach (['javascript:alert(1)', 'ftp://zebra.com', 'zebra.com', 'https://'.str_repeat('a', 260).'.com'] as $bad) {
            $page->set('description', $this->texts(''))->set('website', $bad)->call('saveBrand')->assertHasErrors('website');
        }

        $page->set('website', 'https://zebra.com')->call('saveBrand')->assertHasNoErrors();
        $this->assertSame(['https://zebra.com', null], [$brand->fresh()->website, $brand->fresh()->description]);

        $page->call('startEdit', $brand->id)->set('website', '')->set('description', $this->texts())->call('saveBrand')->assertHasNoErrors();
        $this->assertTrue($brand->fresh()->hasPage());
        $this->assertNull($brand->fresh()->website);
    }

    public function test_the_ai_draft_fills_the_modal_without_saving(): void
    {
        $brand = $this->brand(['description' => null]);
        $brand->categories()->attach(Category::create([
            'name' => $this->texts('Label printers'), 'slug' => $this->texts('label-printers'), 'is_active' => true,
        ]));
        $this->claude->push(FakeClaudeClient::json(['uz' => 'UZ matn', 'ru' => 'RU <b>текст</b>', 'en' => "One.\n\nTwo."]));

        $page = Livewire::actingAs($this->admin('moderator'))->test(Brands::class)
            ->call('startEdit', $brand->id)
            ->set('website', 'https://zebra.com')
            ->call('askAi')->assertHasNoErrors()->assertSee(__('admin.brand_page.ai_waiting'));

        // A second press does not queue a second task, and reopening keeps waiting.
        $page->call('askAi')->call('closeForm')->call('startEdit', $brand->id)
            ->assertSet('aiTaskId', ContentTask::sole()->id)
            ->set('website', 'https://zebra.com');

        $this->work();
        $page->call('checkAi')
            ->assertSet('description.uz', 'UZ matn')
            ->assertSet('description.ru', 'RU текст')
            ->assertSet('description.en', "One.\n\nTwo.")
            ->assertSee(__('admin.brand_page.ai_filled'));

        $this->assertNull($brand->fresh()->description);
        $this->assertNull($brand->fresh()->website);
        $sent = $this->claude->sentText();
        $this->assertStringContainsString('https://zebra.com', $sent);
        $this->assertStringContainsString('Label printers', $sent);
        $this->assertGreaterThan(0, ContentTask::sole()->cost_micros);

        $page->call('saveBrand')->assertHasNoErrors();
        $this->assertTrue($brand->fresh()->hasPage());
    }

    public function test_an_unusable_ai_answer_or_a_blocked_writer_changes_nothing(): void
    {
        $brand = $this->brand(['description' => null]);
        $this->actingAs($this->admin());
        $open = fn () => Livewire::test(Brands::class)->call('startEdit', $brand->id);

        foreach (['not json', '{"uz":"a","ru":"","en":"c"}'] as $answer) {
            $this->claude->push(FakeClaudeClient::text($answer));
            $page = $open()->call('askAi');
            $this->work();
            $page->call('checkAi')->assertSee(__('admin.writer.error.invalid'))->assertSet('description.uz', '');
        }

        $count = ContentTask::count();

        Setting::current()->update(['content_ai_monthly_usd' => 0]);
        $open()->assertSee(__('admin.writer.error.limit'))->call('askAi')->assertHasErrors('ai');

        config(['services.anthropic.key' => null]);
        $open()->assertSee(__('admin.writer.error.key'))
            ->call('askAi')->assertHasErrors('ai')
            // The form itself works without AI.
            ->set('description', $this->texts())->call('saveBrand')->assertHasNoErrors();

        $this->assertSame($count, ContentTask::count());
    }

    public function test_the_ai_button_also_needs_the_content_permission(): void
    {
        $brand = $this->brand(['description' => null]);

        Livewire::actingAs($this->adminWith('catalog.manage'))->test(Brands::class)
            ->call('startEdit', $brand->id)
            ->assertDontSee(__('admin.brand_page.ai_button'))
            ->call('askAi')->assertForbidden();

        $this->assertSame(0, ContentTask::count());
    }

    public function test_an_inactive_brand_is_not_offered_and_has_no_page(): void
    {
        $t = array_fill_keys(config('ribbon.locales'), 'Text about the brand.');
        $category = Category::create(['name' => array_fill_keys(config('ribbon.locales'), 'Cat'), 'slug' => array_fill_keys(config('ribbon.locales'), 'cat-active'), 'is_active' => true]);
        $brand = Brand::create(['name' => 'Switchable', 'description' => $t]);
        $brand->categories()->sync([$category->id]);

        $this->assertTrue(Brand::forCategory($category->id)->contains('id', $brand->id));
        $this->assertTrue($brand->fresh()->hasPage());

        $brand->update(['is_active' => false]);

        $this->assertFalse(Brand::forCategory($category->id)->contains('id', $brand->id));
        // A product already under it keeps it selectable when edited.
        $this->assertTrue(Brand::forCategory($category->id, $brand->id)->contains('id', $brand->id));
        $this->assertFalse($brand->fresh()->hasPage());
        $this->assertFalse(Brand::withPage()->whereKey($brand->id)->exists());
        $this->get('/brands/'.$brand->slug)->assertNotFound();
    }

    public function test_a_sellers_brand_takes_the_company_logo_and_only_the_super_admin_switches_it(): void
    {
        $names = array_fill_keys(config('ribbon.locales'), 'X');
        $country = Country::create(['name' => $names]);
        $region = Region::create(['country_id' => $country->id, 'name' => $names]);
        $city = City::create(['region_id' => $region->id, 'name' => $names]);
        $seller = Seller::create(['name' => 'Own Co', 'address' => 'A', 'country_id' => $country->id, 'region_id' => $region->id, 'city_id' => $city->id, 'vat_number' => '123456789', 'phone' => '+998901234567', 'status' => 'approved', 'logo_path' => 'logos/one.png']);

        $brand = $seller->ownBrand();
        $this->assertSame('logos/one.png', $brand->logo_path);

        $seller->update(['logo_path' => 'logos/two.png']);
        $this->assertSame('logos/two.png', $brand->fresh()->logo_path);

        // The Super Admin changes only "active": a new name sent with it is ignored.
        Livewire::actingAs($this->admin())->test(Index::class)
            ->call('startEdit', $brand->id)
            ->set('name', 'Renamed')->set('isActive', false)
            ->call('saveBrand')->assertHasNoErrors();

        $brand->refresh();
        $this->assertSame('Own Co', $brand->name);
        $this->assertFalse($brand->is_active);
        $this->assertNull($seller->fresh()->ownBrandIdFor(null));
        $this->assertFalse(Brand::forCategory(null, null, $brand->id)->contains('id', $brand->id));

        // A Moderator cannot switch a seller's brand.
        Livewire::actingAs($this->adminWith('catalog.manage'))->test(Index::class)
            ->call('startEdit', $brand->id)
            ->set('isActive', true)
            ->call('saveBrand')->assertForbidden();

        $this->assertFalse($brand->fresh()->is_active);
    }

    public function test_the_seeder_gives_known_brands_a_site_and_a_description_without_overwriting_staff_text(): void
    {
        $zebra = Brand::create(['name' => 'Zebra']);
        $edited = Brand::create(['name' => 'Sato', 'website' => 'https://example.test', 'description' => array_fill_keys(config('ribbon.locales'), 'Written by staff.')]);
        $unknown = Brand::create(['name' => 'Some Unknown Brand']);

        BrandInfoSeeder::apply();
        BrandInfoSeeder::apply();

        $zebra->refresh();
        $this->assertSame('https://www.zebra.com', $zebra->website);
        $this->assertTrue($zebra->hasPage());
        $this->assertStringContainsString('ribbonlar', $zebra->description['uz']);
        $this->assertStringNotContainsString('lenta', $zebra->description['uz']);
        $this->assertStringContainsString('label printers, barcode scanners, mobile computers, thermal transfer ribbons and labels', $zebra->description['en']);

        $this->assertSame('https://example.test', $edited->fresh()->website);
        $this->assertSame('Written by staff.', $edited->fresh()->description['ru']);
        $this->assertFalse($unknown->fresh()->hasPage());
        $this->get('/brands/'.$zebra->slug)->assertOk()->assertSee('www.zebra.com');
    }
}
