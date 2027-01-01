<?php

namespace App\Livewire\Storefront\Brands;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Support\CatalogFilterUrl;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A brand's public page: logo, name, description and official site. No
 * product or seller list (owner, 2027-01-01), only a link to where its
 * products are already listed.
 */
class Show extends Component
{
    #[Locked]
    public int $brandId;

    public function mount(string $brandSlug): void
    {
        $this->brandId = (int) Brand::query()->withPage()->where('slug', $brandSlug)->value('id');

        abort_unless($this->brandId > 0, 404);
    }

    /**
     * The catalog filtered by this brand when its products sit in one
     * category, the search when in several, nothing when there are none.
     */
    private function productsUrl(Brand $brand): ?string
    {
        $categoryIds = Product::query()->visibleOnStorefront()->where('brand_id', $brand->id)->distinct()->pluck('category_id');

        return match ($categoryIds->count()) {
            0 => null,
            1 => CatalogFilterUrl::brand(Category::findOrFail($categoryIds->first()), $brand),
            default => route('storefront.search', ['q' => $brand->name]),
        };
    }

    public function render()
    {
        $brand = Brand::query()->withPage()->findOrFail($this->brandId);
        $locale = app()->getLocale();

        // --- SEO ---
        $defaultLocale = config('ribbon.locales')[0];
        $url = route('storefront.brands.show', ['brandSlug' => $brand->slug]);
        $alternates = collect(config('ribbon.locales'))
            ->mapWithKeys(fn (string $loc) => [$loc => $loc === $defaultLocale ? $url : $url.'?lang='.$loc])
            ->all();
        // Each language is its own canonical, or its hreflang would be ignored.
        $canonicalUrl = $alternates[$locale] ?? $url;
        $alternates['x-default'] = $url;
        $langSuffix = $locale !== $defaultLocale ? '?lang='.$locale : '';

        // A page exists only when every language is filled (Brand::withPage()).
        $description = Str::squish((string) ($brand->description[$locale] ?? ''));

        $structuredData = [
            array_filter([
                '@context' => 'https://schema.org',
                '@type' => 'Brand',
                'name' => $brand->name,
                'description' => $description,
                'logo' => $brand->logoUrl(),
                'url' => $canonicalUrl,
                'sameAs' => $brand->websiteUrl(),
            ]),
            [
                '@context' => 'https://schema.org',
                '@type' => 'BreadcrumbList',
                'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => __('storefront.catalog.breadcrumb_home'), 'item' => url('/').$langSuffix],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => __('storefront.brands.title'), 'item' => route('storefront.brands.index').$langSuffix],
                    ['@type' => 'ListItem', 'position' => 3, 'name' => $brand->name, 'item' => $canonicalUrl],
                ],
            ],
        ];

        return view('livewire.storefront.brands.show', [
            'brand' => $brand,
            'paragraphs' => $brand->paragraphs($locale),
            'productsUrl' => $this->productsUrl($brand),
        ])->layout('layouts.storefront', [
            'title' => $brand->name,
            'metaDescription' => Str::limit($description, 160, '…', preserveWords: true),
            'canonicalUrl' => $canonicalUrl,
            'hreflangAlternates' => $alternates,
            'ogImage' => $brand->logoUrl(),
            'structuredData' => $structuredData,
            'navCategories' => Category::navList(),
            'bottomBar' => 'selection',
        ]);
    }
}
