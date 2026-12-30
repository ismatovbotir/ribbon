<?php

namespace App\Console\Commands;

use App\Models\Category;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Keeps the storefront fast on shared hosting, where nothing runs between
 * requests:
 *
 *  - the compiled config, route, event and view caches are built when they
 *    are missing (App\Support\StaleCaches drops them after a `git pull`)
 *    and rebuilt from scratch with --rebuild (every evening);
 *  - the main pages are requested once, so PHP and its code cache are awake
 *    when the next visitor comes. Without this the first page after a quiet
 *    period took about three seconds.
 *
 * No page content is cached: every request still reads the live data, so a
 * new product, a price or a blocked seller shows at once.
 */
class WarmSite extends Command
{
    protected $signature = 'site:warm {--rebuild : Rebuild the compiled caches even if they exist} {--home : Request only the home page}';

    protected $description = 'Build the compiled caches and wake the storefront pages';

    public function handle(): int
    {
        // Compiled caches are for the live site only: locally they would
        // freeze .env and break `php artisan test`.
        if (app()->isProduction()) {
            $this->buildCaches((bool) $this->option('rebuild'));
        }

        $this->requestPages();

        return self::SUCCESS;
    }

    private function buildCaches(bool $rebuild): void
    {
        $caches = [
            'config' => app()->getCachedConfigPath(),
            'route' => app()->getCachedRoutesPath(),
            'event' => app()->getCachedEventsPath(),
        ];

        foreach ($caches as $name => $file) {
            if (! $rebuild && is_file($file)) {
                continue;
            }

            try {
                Artisan::call("{$name}:cache");
            } catch (Throwable $e) {
                // A broken cache is worse than none: the site works without it.
                rescue(fn () => Artisan::call("{$name}:clear"), report: false);
                Log::warning("site:warm could not build the {$name} cache.", ['error' => $e::class]);
            }
        }

        if ($rebuild) {
            rescue(fn () => Artisan::call('view:cache'), report: false);
        }
    }

    private function requestPages(): void
    {
        $base = rtrim((string) config('app.url'), '/');

        if ($base === '' || str_contains($base, 'localhost') && app()->isProduction()) {
            return;
        }

        foreach ($this->paths() as $path) {
            try {
                Http::withUserAgent('RibbonWarm/1.0')->connectTimeout(5)->timeout(20)->get($base.$path);
            } catch (Throwable $e) {
                Log::warning('site:warm could not request a page.', ['path' => $path, 'error' => $e::class]);

                return; // the site is not answering: the next run tries again
            }
        }
    }

    /** @return array<int, string> */
    private function paths(): array
    {
        if ($this->option('home')) {
            return ['/'];
        }

        $locale = config('ribbon.locales')[0];

        $categories = Category::query()->where('is_active', true)->orderBy('sort_order')->get()
            ->map(fn (Category $category) => $category->slug[$locale] ?? null)
            ->filter()
            ->map(fn (string $slug) => route('storefront.catalog.show', ['categorySlug' => $slug], false));

        return ['/', ...$categories->all(), route('storefront.articles.index', [], false)];
    }
}
