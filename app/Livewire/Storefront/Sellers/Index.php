<?php

namespace App\Livewire\Storefront\Sellers;

use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use App\Models\Seller;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The public table of selling companies. Who is listed and how it sorts is
 * decided by the Seller model; only public company facts reach the view.
 *
 * A rating column and its sort join here (and Seller::DIRECTORY_SORTS) when
 * the seller ranking score exists.
 */
class Index extends Component
{
    use WithPagination;

    private const PER_PAGE = 24;

    /** Empty = the default order (most products first). */
    #[Url]
    public string $sort = '';

    #[Url]
    public string $dir = '';

    /** A column header: first click sorts by it, the next one reverses. */
    public function sortBy(string $column): void
    {
        [$current, $direction] = $this->order();

        $this->apply($column, $column === $current ? ($direction === 'asc' ? 'desc' : 'asc') : (Seller::DIRECTORY_SORTS[$column] ?? ''));
    }

    /** The phone select, whose values look like "name-asc". */
    public function sortTo(string $value): void
    {
        [$column, $direction] = array_pad(explode('-', $value, 2), 2, '');

        $this->apply($column, $direction);
    }

    private function apply(string $column, string $direction): void
    {
        $this->sort = $column;
        $this->dir = $direction;
        $this->resetPage();
    }

    /**
     * The order in force. Both properties are client input, so anything off
     * the whitelist, or equal to the default, is cleared.
     *
     * @return array{0: string, 1: string}
     */
    private function order(): array
    {
        $direction = $this->dir !== '' ? $this->dir : (Seller::DIRECTORY_SORTS[$this->sort] ?? '');

        if (! isset(Seller::DIRECTORY_SORTS[$this->sort]) || ! in_array($direction, ['asc', 'desc'], true) || [$this->sort, $direction] === ['products', 'desc']) {
            $this->sort = $this->dir = '';

            return ['products', 'desc'];
        }

        $this->dir = $direction;

        return [$this->sort, $direction];
    }

    public function render()
    {
        $locale = app()->getLocale();
        $fallback = config('ribbon.locales')[0];
        $name = fn ($model) => $model?->name[$locale] ?? $model?->name[$fallback] ?? null;

        [$column, $direction] = $this->order();

        $sellers = Seller::query()
            ->listedOnStorefront()
            ->sortedForDirectory($this->sort, $this->dir)
            ->with(['region', 'city'])
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $categoryNames = $this->categoryNames($sellers->getCollection()->modelKeys(), $name);

        $rows = $sellers->getCollection()->map(fn (Seller $seller) => [
            'id' => $seller->id,
            'name' => $seller->name,
            'url' => $seller->publicUrl(),
            'logo' => $seller->logo_path ? asset('storage/'.$seller->logo_path) : null,
            'place' => collect([$name($seller->region), $name($seller->city)])->filter()->unique()->implode(', '),
            'productsCount' => (int) $seller->visible_products_count,
            'categories' => $categoryNames->get($seller->id, ''),
        ]);

        // --- SEO ---
        // Sorted and paginated copies all name the plain list as canonical;
        // each language is its own canonical, or its hreflang would be ignored.
        $url = route('storefront.sellers.index');
        $alternates = collect(config('ribbon.locales'))
            ->mapWithKeys(fn (string $loc) => [$loc => $loc === $fallback ? $url : $url.'?lang='.$loc])
            ->all();
        $canonicalUrl = $alternates[$locale] ?? $url;
        $alternates['x-default'] = $url;
        $langSuffix = $locale !== $fallback ? '?lang='.$locale : '';

        $structuredData = [
            [
                '@context' => 'https://schema.org',
                '@type' => 'BreadcrumbList',
                'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => __('storefront.catalog.breadcrumb_home'), 'item' => url('/').$langSuffix],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => __('storefront.sellers_list.title'), 'item' => $canonicalUrl],
                ],
            ],
        ];

        if ($rows->isNotEmpty()) {
            $offset = ($sellers->currentPage() - 1) * self::PER_PAGE;

            // Name and page only: a company's contacts and INN never go here.
            $structuredData[] = [
                '@context' => 'https://schema.org',
                '@type' => 'ItemList',
                'itemListElement' => $rows->values()->map(fn (array $row, int $index) => [
                    '@type' => 'ListItem',
                    'position' => $offset + $index + 1,
                    'item' => ['@type' => 'Organization', 'name' => $row['name'], 'url' => $row['url'].$langSuffix],
                ])->all(),
            ];
        }

        return view('livewire.storefront.sellers.index', [
            'sellers' => $sellers,
            'rows' => $rows,
            'sortColumn' => $column,
            'sortDirection' => $direction,
            // The "why sell here" page, linked only while it is published.
            'forSellersPublished' => Page::query()->isPublished()->where('key', 'for-sellers')->exists(),
        ])->layout('layouts.storefront', [
            'title' => __('storefront.sellers_list.title'),
            'metaDescription' => __('storefront.seo.sellers_description'),
            'canonicalUrl' => $canonicalUrl,
            'hreflangAlternates' => $alternates,
            'structuredData' => $structuredData,
            // Only the default order is indexed; sorted copies of it are not.
            'robots' => $this->sort === '' ? 'index,follow' : 'noindex,follow',
            'navCategories' => Category::navList(),
            'bottomBar' => 'selection',
        ]);
    }

    /**
     * "Ribbons, Printers" per seller, from the products buyers can see, in
     * the catalog's order.
     *
     * @param  array<int, int>  $sellerIds
     * @return Collection<int, string>
     */
    private function categoryNames(array $sellerIds, \Closure $name): Collection
    {
        $pairs = Product::query()
            ->visibleOnStorefront()
            ->whereIn('seller_id', $sellerIds)
            ->select(['seller_id', 'category_id'])
            ->distinct()
            ->toBase()
            ->get();

        $categories = Category::query()->whereKey($pairs->pluck('category_id')->unique()->all())->orderBy('sort_order')->get();

        return $pairs->groupBy('seller_id')->map(fn (Collection $rows) => $categories
            ->whereIn('id', $rows->pluck('category_id'))
            ->map($name)
            ->filter()
            ->implode(', '));
    }
}
