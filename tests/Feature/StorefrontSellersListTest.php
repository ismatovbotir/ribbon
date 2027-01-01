<?php

namespace Tests\Feature;

use App\Livewire\Storefront\Sellers\Index as SellersList;
use App\Models\Article;
use App\Models\Brand;
use App\Models\Category;
use App\Models\City;
use App\Models\Country;
use App\Models\Product;
use App\Models\Region;
use App\Models\Seller;
use App\Services\SitemapGeneratorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** The public sellers list (/sellers), its menu links, and the merged Articles and News item. */
class StorefrontSellersListTest extends TestCase
{
    use RefreshDatabase;

    private Category $free;

    private Category $paid;

    protected function setUp(): void
    {
        parent::setUp();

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

    private function seller(string $name, int $products, string $status = 'approved', int $approvedDaysAgo = 10): Seller
    {
        static $n = 0;
        $n++;

        $names = array_fill_keys(config('ribbon.locales'), 'Samarkand');
        $country = Country::create(['name' => $names]);
        $region = Region::create(['country_id' => $country->id, 'name' => $names]);
        $city = City::create(['region_id' => $region->id, 'name' => $names]);

        $seller = Seller::register(
            ['name' => $name, 'address' => 'Secret street 5', 'country_id' => $country->id, 'region_id' => $region->id, 'city_id' => $city->id, 'vat_number' => '30099900'.$n, 'phone' => '+99871000000'.$n],
            ['name' => 'Private Owner', 'email' => "owner$n@example.test", 'password' => 'password'],
        );
        $seller->forceFill(['status' => $status, 'approved_at' => now()->subDays($approvedDaysAgo), 'free_period_eligible' => false])->save();

        for ($i = 0; $i < $products; $i++) {
            $this->product($seller, $this->free);
        }

        return $seller;
    }

    private function product(Seller $seller, Category $category, string $status = 'approved'): Product
    {
        static $n = 0;
        $n++;

        return Product::create([
            'seller_id' => $seller->id, 'category_id' => $category->id,
            'brand_id' => (Brand::first() ?? Brand::create(['name' => 'No Brand']))->id,
            'name' => "Item $n", 'slug' => ['uz' => "it$n-uz", 'ru' => "it$n-ru", 'en' => "it$n-en"], 'status' => $status,
        ]);
    }

    private function article(string $type, string $key, int $daysAgo = 1): Article
    {
        return Article::create([
            'type' => $type,
            'title' => array_fill_keys(config('ribbon.locales'), 'Title '.$key),
            'slug' => ['uz' => $key.'-uz', 'ru' => $key.'-ru', 'en' => $key.'-en'],
            'body' => array_fill_keys(config('ribbon.locales'), '<p>Body</p>'),
            'published_at' => now()->subDays($daysAgo),
        ]);
    }

    private function main(string $url): string
    {
        $html = $this->get($url)->assertOk()->getContent();

        return substr($html, strpos($html, '<main'), strpos($html, '</main>') - strpos($html, '<main'));
    }

    public function test_only_approved_sellers_with_a_visible_product_are_listed(): void
    {
        $this->seller('Listed LLC', 1);
        $this->seller('Empty LLC', 0);
        $this->seller('Waiting LLC', 1, 'pending');
        $this->seller('Blocked LLC', 1, 'suspended');
        $unpaid = $this->seller('Unpaid LLC', 0);
        $this->product($unpaid, $this->paid);
        $hidden = $this->seller('Hidden LLC', 0);
        $this->product($hidden, $this->free, 'pending');

        $this->assertSame(['Listed LLC'], Seller::query()->listedOnStorefront()->pluck('name')->all());

        $main = $this->main('/sellers');
        $this->assertStringContainsString('Listed LLC', $main);

        foreach (['Empty LLC', 'Waiting LLC', 'Blocked LLC', 'Unpaid LLC', 'Hidden LLC'] as $name) {
            $this->assertStringNotContainsString($name, $main);
        }
    }

    public function test_sellers_are_ordered_by_visible_products_then_earliest_approval(): void
    {
        $this->seller('Small LLC', 1, approvedDaysAgo: 90);
        $this->seller('Late LLC', 2, approvedDaysAgo: 5);
        $big = $this->seller('Big LLC', 3);
        $this->seller('Early LLC', 2, approvedDaysAgo: 50);

        // Hidden products do not move a seller up.
        foreach (range(1, 5) as $i) {
            $this->product($big, $this->free, 'pending');
            $this->product(Seller::where('name', 'Small LLC')->first(), $this->paid);
        }

        $this->assertSame(
            ['Big LLC', 'Early LLC', 'Late LLC', 'Small LLC'],
            Seller::query()->listedOnStorefront()->inStorefrontOrder()->pluck('name')->all(),
        );
    }

    public function test_a_row_shows_public_facts_and_nothing_private(): void
    {
        $seller = $this->seller('Label <Pro> LLC', 2);
        $this->product($seller, $this->paid);

        $this->get('/sellers?lang=en')->assertOk()
            ->assertSee('Label <Pro> LLC')
            ->assertDontSee('Label <Pro> LLC', false)
            ->assertSee('href="'.route('storefront.sellers.show', ['sellerSlug' => $seller->slug]).'?lang=en"', false)
            ->assertSee('Samarkand')
            ->assertSee('Ribbons')
            ->assertSee(trans_choice('storefront.home.tile_count', 2, ['count' => 2], 'en'))
            ->assertDontSee($seller->phone)
            ->assertDontSee($seller->vat_number)
            ->assertDontSee('Secret street 5')
            ->assertDontSee('Private Owner')
            ->assertDontSee('@example.test');
    }

    public function test_the_empty_list_and_the_block_for_companies_that_want_to_sell(): void
    {
        $this->get('/sellers')->assertOk()
            ->assertSee(__('storefront.sellers_list.empty_title'))
            ->assertSee(route('sellers.register'))
            ->assertSee(route('login'));

        $main = $this->main('/sellers');
        $this->assertStringNotContainsString('text-cta-text', $main);
        $this->assertSame(1, substr_count($main, '<h1'));
        // The sign-up page and a company page keep their own addresses.
        $this->get('/sellers/register')->assertOk()->assertDontSee(__('storefront.sellers_list.intro'));
    }

    /** Names in the order the table prints them. */
    private function order(string $query = ''): array
    {
        preg_match_all('#group-hover:underline">([^<]+)</span>#', $this->main('/sellers'.$query), $names);

        return $names[1];
    }

    private function sortFixture(): void
    {
        // Name, product count, approval age, region (uz).
        foreach ([['Beta', 1, 40, 'Buxoro'], ['alfa', 3, 10, 'Xorazm'], ['Gamma', 2, 30, 'Andijon'], ['Delta', 2, 20, 'Toshkent']] as [$name, $products, $age, $region]) {
            $seller = $this->seller($name, $products, approvedDaysAgo: $age);

            $seller->region->update(['name' => ['uz' => $region, 'ru' => $region, 'en' => $region]]);
        }
    }

    public function test_the_table_sorts_by_each_column_both_ways(): void
    {
        $this->sortFixture();

        $default = ['alfa', 'Gamma', 'Delta', 'Beta'];
        $this->assertSame($default, $this->order());
        $this->assertSame($default, $this->order('?sort=products&dir=desc'));
        $this->assertSame(['Beta', 'Gamma', 'Delta', 'alfa'], $this->order('?sort=products&dir=asc'));
        $this->assertSame(['alfa', 'Beta', 'Delta', 'Gamma'], $this->order('?sort=name&dir=asc'));
        $this->assertSame(['Gamma', 'Delta', 'Beta', 'alfa'], $this->order('?sort=name&dir=desc'));
        $this->assertSame(['Gamma', 'Beta', 'Delta', 'alfa'], $this->order('?sort=region&dir=asc'));
        $this->assertSame(['alfa', 'Delta', 'Beta', 'Gamma'], $this->order('?sort=region&dir=desc'));
        $this->assertSame(['alfa', 'Beta', 'Delta', 'Gamma'], $this->order('?sort=name'));
    }

    public function test_invalid_sort_input_falls_back_to_the_default_order(): void
    {
        $this->sortFixture();
        $default = ['alfa', 'Gamma', 'Delta', 'Beta'];

        foreach (['?sort=phone&dir=asc', '?sort=vat_number', '?sort=name&dir=sideways', '?dir=asc', '?sort[]=name&dir[]=asc'] as $query) {
            $this->assertSame($default, $this->order($query), $query);
            $this->get('/sellers'.$query)->assertSee('content="index,follow"', false);
        }

        Livewire::test(SellersList::class)
            ->call('sortTo', 'rejected_reason-asc')
            ->assertSet('sort', '')->assertSet('dir', '')
            ->call('sortBy', 'id')
            ->assertSet('sort', '')->assertSet('dir', '');
    }

    public function test_headers_toggle_the_direction_and_only_the_default_view_is_indexed(): void
    {
        $this->sortFixture();

        Livewire::test(SellersList::class)
            ->assertSeeHtml('aria-sort="descending"')
            ->call('sortBy', 'name')->assertSet('sort', 'name')->assertSet('dir', 'asc')->assertSeeHtml('aria-sort="ascending"')
            ->call('sortBy', 'name')->assertSet('dir', 'desc')
            // Product count starts from the most, which is the default view.
            ->call('sortBy', 'products')->assertSet('sort', '')->assertSet('dir', '')
            ->call('sortBy', 'products')->assertSet('sort', 'products')->assertSet('dir', 'asc')
            ->call('sortTo', 'region-desc')->assertSet('sort', 'region')->assertSet('dir', 'desc');

        $this->get('/sellers')->assertSee('content="index,follow"', false);
        $this->get('/sellers?sort=name&dir=asc')->assertSee('content="noindex,follow"', false);
    }

    public function test_the_list_has_meta_a_plain_canonical_and_public_structured_data(): void
    {
        $seller = $this->seller('Listed LLC', 1);
        $url = route('storefront.sellers.index');

        $html = $this->get('/sellers?sort=name&dir=asc')->assertOk()
            ->assertSee('<link rel="canonical" href="'.$url.'">', false)
            ->assertSee('<link rel="alternate" hreflang="ru" href="'.$url.'?lang=ru">', false)
            ->assertSee('<link rel="alternate" hreflang="x-default" href="'.$url.'">', false)
            ->assertSee('<meta name="description" content="'.e(__('storefront.seo.sellers_description')).'">', false)
            ->getContent();

        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $found);
        $schemas = collect($found[1])->map(fn (string $json) => json_decode($json, true))->keyBy('@type');

        $this->assertSame($url, $schemas['BreadcrumbList']['itemListElement'][1]['item']);
        $this->assertSame(
            ['@type' => 'Organization', 'name' => 'Listed LLC', 'url' => $seller->publicUrl()],
            $schemas['ItemList']['itemListElement'][0]['item'],
        );

        foreach ([$seller->phone, $seller->vat_number, 'Secret street'] as $private) {
            $this->assertStringNotContainsString($private, implode('', $found[1]));
        }

        $this->assertStringContainsString('<loc>'.$url.'</loc>', app(SitemapGeneratorService::class)->generate());

        $this->get('/sellers?lang=ru')->assertSee('<link rel="canonical" href="'.$url.'?lang=ru">', false);
    }

    public function test_the_call_to_sellers_comes_before_the_table(): void
    {
        $this->seller('Listed LLC', 1);

        $main = $this->main('/sellers');

        $this->assertStringContainsString('<table', $main);
        $this->assertLessThan(strpos($main, '<table'), strpos($main, __('storefront.sellers_list.sell_heading')));
        $this->assertLessThan(strpos($main, '<table'), strpos($main, route('sellers.register')));
        $this->assertStringNotContainsString('text-cta-text', $main);
    }

    public function test_menus_link_the_list_after_home_and_have_one_articles_item(): void
    {
        $this->article('news', 'newsy');

        $html = $this->get('/')->assertOk()->getContent();
        $sellers = route('storefront.sellers.index');

        // The mega panel is a <nav> inside the strip's <nav>.
        $html = preg_replace('#<nav\s+id="mega-catalog".*?</nav>#s', '', $html);
        preg_match('#<nav aria-label="'.preg_quote(__('storefront.nav.main_label'), '#').'".*?</nav>#s', $html, $strip);
        preg_match_all('#<a\s+href="([^"]*)"[^>]*class="inline-flex h-11#', $strip[0], $links);
        $this->assertSame(
            [route('storefront.home'), $sellers, route('storefront.brands.index'), route('storefront.articles.index'), route('storefront.contact')],
            $links[1],
        );

        // Neither the menus nor the footer link /news any more.
        $chrome = preg_replace('#<main.*</main>#s', '', $html);
        $this->assertStringNotContainsString('href="'.route('storefront.news.index').'"', $chrome);
        // Strip, drawer and footer.
        $this->assertSame(3, substr_count($chrome, 'href="'.$sellers.'"'));

        foreach (['/news', '/news/newsy-uz', '/articles'] as $url) {
            $this->assertMatchesRegularExpression(
                '#href="'.preg_quote(route('storefront.articles.index'), '#').'"[^>]*aria-current="page"#',
                $this->get($url)->assertOk()->getContent(),
            );
        }
    }

    public function test_without_published_news_articles_has_no_switch(): void
    {
        $this->article('article', 'guide');
        $this->article('news', 'later', -3);

        foreach (['/articles', '/articles?only=articles'] as $url) {
            $main = $this->main($url);
            $this->assertStringContainsString('Title guide', $main);
            $this->assertStringNotContainsString(__('storefront.articles.type.all'), $main);
            $this->assertStringNotContainsString(route('storefront.news.index'), $main);
        }

        $this->get('/articles')->assertSee('content="index,follow"', false);
    }

    public function test_with_news_the_switch_offers_all_articles_and_news(): void
    {
        $this->article('article', 'guide', 3);
        $this->article('news', 'newsy', 1);

        $all = $this->main('/articles');
        $this->assertStringContainsString(__('storefront.articles.type.all'), $all);
        $this->assertStringContainsString(route('storefront.articles.index', ['only' => 'articles']), $all);
        // Both types, newest first, each under its own address.
        $this->assertLessThan(strpos($all, 'Title guide'), strpos($all, 'Title newsy'));
        $this->assertStringContainsString('/news/newsy-uz', $all);
        $this->assertStringContainsString('/articles/guide-uz', $all);
        $this->get('/articles')->assertSee(route('storefront.news.show', 'newsy-uz'), false);

        $only = $this->main('/articles?only=articles');
        $this->assertStringContainsString('Title guide', $only);
        $this->assertStringNotContainsString('Title newsy', $only);
        $this->get('/articles?only=articles')->assertSee('noindex', false)
            ->assertSee('<link rel="canonical" href="'.route('storefront.articles.index').'">', false);

        $news = $this->main('/news');
        $this->assertStringContainsString('Title newsy', $news);
        $this->assertStringNotContainsString('Title guide', $news);
        $this->assertStringContainsString(__('storefront.articles.type.all'), $news);

        $home = $this->main('/');
        $this->assertStringContainsString('Title newsy', $home);
        $this->assertStringContainsString('Title guide', $home);
    }
}
