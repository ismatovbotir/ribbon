<?php

namespace App\Livewire\Storefront\Brands;

use App\Models\Brand;
use App\Models\Category;
use Livewire\Component;
use Livewire\WithPagination;

/** The public list of brands that have a page (Brand::withPage()). */
class Index extends Component
{
    use WithPagination;

    private const PER_PAGE = 24;

    public function render()
    {
        $brands = Brand::query()->withPage()->orderBy('name')->paginate(self::PER_PAGE);

        // --- SEO ---
        $locale = app()->getLocale();
        $defaultLocale = config('ribbon.locales')[0];
        $url = route('storefront.brands.index');
        $langSuffix = $locale !== $defaultLocale ? '?lang='.$locale : '';
        $page = $brands->currentPage();

        // Page 2+ keeps its own canonical, as the articles list does.
        $query = array_filter([
            'page' => $page > 1 ? $page : null,
            'lang' => $locale !== $defaultLocale ? $locale : null,
        ]);
        $canonicalUrl = $url.($query !== [] ? '?'.http_build_query($query) : '');

        $alternates = collect(config('ribbon.locales'))
            ->mapWithKeys(fn (string $loc) => [$loc => $loc === $defaultLocale ? $url : $url.'?lang='.$loc])
            ->all();
        $alternates['x-default'] = $url;

        $pageSuffix = $page > 1 ? __('storefront.seo.page_suffix', ['n' => $page]) : '';

        $structuredData = [
            [
                '@context' => 'https://schema.org',
                '@type' => 'BreadcrumbList',
                'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => __('storefront.catalog.breadcrumb_home'), 'item' => url('/').$langSuffix],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => __('storefront.brands.title'), 'item' => $url.$langSuffix],
                ],
            ],
        ];

        if ($brands->isNotEmpty()) {
            $structuredData[] = [
                '@context' => 'https://schema.org',
                '@type' => 'ItemList',
                'itemListElement' => collect($brands->items())->values()->map(fn (Brand $brand, int $index) => [
                    '@type' => 'ListItem',
                    'position' => (($page - 1) * self::PER_PAGE) + $index + 1,
                    'name' => $brand->name,
                    'url' => $brand->pageUrl().$langSuffix,
                ])->all(),
            ];
        }

        return view('livewire.storefront.brands.index', ['brands' => $brands])->layout('layouts.storefront', [
            'title' => __('storefront.brands.title').$pageSuffix,
            'metaDescription' => __('storefront.seo.brands_description').$pageSuffix,
            'canonicalUrl' => $canonicalUrl,
            'hreflangAlternates' => $alternates,
            'structuredData' => $structuredData,
            // An empty list is a thin page: keep it out of the index.
            'robots' => $brands->total() === 0 ? 'noindex,follow' : 'index,follow',
            'navCategories' => Category::navList(),
            'bottomBar' => 'selection',
        ]);
    }
}
