<?php

namespace Tests\Feature;

use App\Models\Category;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** site:warm wakes the storefront pages; it never caches page content. */
class WarmSiteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'https://ribbon.test']);
        Http::fake(['ribbon.test/*' => Http::response('ok')]);

        foreach (['ribbons' => true, 'hidden' => false] as $slug => $active) {
            Category::create([
                'name' => ['uz' => $slug, 'ru' => $slug, 'en' => $slug],
                'slug' => ['uz' => "$slug-uz", 'ru' => "$slug-ru", 'en' => "$slug-en"],
                'is_active' => $active, 'requires_subscription' => false,
            ]);
        }
    }

    public function test_it_requests_the_home_page_active_categories_and_articles(): void
    {
        $this->artisan('site:warm')->assertSuccessful();

        $urls = collect(Http::recorded())->map(fn ($pair) => $pair[0]->url())->all();

        $this->assertSame([
            'https://ribbon.test/',
            'https://ribbon.test'.route('storefront.catalog.show', ['categorySlug' => 'ribbons-uz'], false),
            'https://ribbon.test'.route('storefront.articles.index', [], false),
        ], $urls);
        Http::assertSent(fn (Request $request) => $request->hasHeader('User-Agent', 'RibbonWarm/1.0'));

        // Outside production nothing is compiled: tests and local work keep reading .env.
        $this->assertFileDoesNotExist(app()->getCachedConfigPath());
        $this->assertFileDoesNotExist(app()->getCachedRoutesPath());
    }

    public function test_the_quick_run_requests_only_the_home_page_and_a_dead_site_does_not_fail_it(): void
    {
        $this->artisan('site:warm --home')->assertSuccessful();
        Http::assertSentCount(1);

        Http::fake(fn () => throw new ConnectionException('down'));
        $this->artisan('site:warm')->assertSuccessful();
    }

    public function test_it_is_scheduled_every_five_minutes_and_rebuilt_at_21_00(): void
    {
        $events = collect(app(Schedule::class)->events())->filter(fn ($event) => str_contains($event->command, 'site:warm'));

        $this->assertSame('*/5 * * * *', $events->first(fn ($event) => str_contains($event->command, '--home'))->expression);
        $this->assertSame('0 21 * * *', $events->first(fn ($event) => str_contains($event->command, '--rebuild'))->expression);
    }
}
