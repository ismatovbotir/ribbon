<?php

namespace App\Livewire\Storefront\Sellers;

use App\Models\Category;
use App\Models\Product;
use App\Models\Seller;
use App\Models\SellerContactEvent;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A company's public page: verified facts, the approved "about" text and
 * the products buyers can see today, grouped by category. Only an approved
 * company has one. Products come through the shared storefront visibility
 * scope, so nothing hidden (unpaid, pending, blocked) can appear here.
 */
class Show extends Component
{
    #[Locked]
    public int $sellerId;

    /** Set only by revealPhone(): the phone is never in the first HTML. */
    public ?string $revealedPhone = null;

    public function mount(string $sellerSlug): void
    {
        $this->sellerId = (int) Seller::where('slug', $sellerSlug)->where('status', 'approved')->value('id');

        abort_unless($this->sellerId > 0, 404);
    }

    private function seller(): Seller
    {
        return Seller::where('status', 'approved')->with(['region', 'city'])->findOrFail($this->sellerId);
    }

    /**
     * "Show phone": one lead event for the seller (no buyer data), with the
     * same limits as on a product page: 10 reveals per IP in 10 minutes,
     * and one counted lead per visitor per day.
     */
    public function revealPhone(): ?string
    {
        $seller = $this->seller();

        abort_unless(filled($seller->phone), 404);

        $ip = request()->ip();
        $rateKey = 'reveal-phone:ip:'.$ip;

        if (RateLimiter::tooManyAttempts($rateKey, 10)) {
            $this->addError('phone', __('storefront.product.phone_throttled'));

            return null;
        }

        RateLimiter::hit($rateKey, 600);

        $visitor = SellerContactEvent::visitorHash($ip);

        $alreadyCounted = SellerContactEvent::query()
            ->where('seller_id', $seller->id)
            ->whereNull('product_id')
            ->where('type', 'phone_reveal')
            ->where('visitor_hash', $visitor)
            ->where('occurred_at', '>=', now()->subDay())
            ->exists();

        if (! $alreadyCounted) {
            SellerContactEvent::create([
                'product_id' => null,
                'seller_id' => $seller->id,
                'type' => 'phone_reveal',
                'visitor_hash' => $visitor,
                'occurred_at' => now(),
            ]);
        }

        return $this->revealedPhone = $seller->phone;
    }

    public function render()
    {
        $seller = $this->seller();
        $locale = app()->getLocale();
        $fallback = config('ribbon.locales')[0];

        $products = Product::query()
            ->where('seller_id', $seller->id)
            ->visibleOnStorefront()
            ->with([
                'category', 'brand', 'seller',
                'parameterValues.categoryParameter',
                'parameterValues.options.categoryParameterOption',
                'images',
                'prices' => fn ($query) => $query->where('is_vitrin', true),
            ])
            ->latest()
            ->limit(200)
            ->get();

        $groups = $products
            ->groupBy('category_id')
            ->sortBy(fn ($items) => $items->first()->category?->sort_order ?? 0)
            ->map(fn ($items) => [
                'name' => $items->first()->category?->name[$locale] ?? $items->first()->category?->name[$fallback] ?? '',
                'products' => $items,
            ])
            ->values();

        $city = $seller->city?->name[$locale] ?? $seller->city?->name[$fallback] ?? null;
        $region = $seller->region?->name[$locale] ?? $seller->region?->name[$fallback] ?? null;
        $place = collect([$city, $region])->filter()->unique()->implode(', ');

        // --- SEO ---
        $url = route('storefront.sellers.show', ['sellerSlug' => $seller->slug]);
        $alternates = collect(config('ribbon.locales'))
            ->mapWithKeys(fn (string $loc) => [$loc => $loc === $fallback ? $url : $url.'?lang='.$loc])
            ->all();
        // Each language is its own canonical, or its hreflang would be ignored.
        $canonicalUrl = $alternates[$locale] ?? $url;
        $alternates['x-default'] = $url;

        // What the company sells (categories, brands), in the page's language.
        // The seller's own "about" text is one string in one language, so it
        // goes to the Organization description, not the meta description.
        $categoryNames = $groups->pluck('name')->filter()->values();
        $brandNames = $products
            ->map(fn (Product $product) => $product->brand && $product->brand->id !== 1 ? $product->brand->name : null)
            ->filter()
            ->unique()
            ->take(3)
            ->implode(', ');
        $company = collect([$seller->name, $place])->filter()->implode(', ');

        $title = $categoryNames->isNotEmpty()
            ? __('storefront.seller_page.title_with_categories', ['company' => $seller->name, 'categories' => $categoryNames->take(2)->implode(', ')])
            : __('storefront.seller_page.title', ['company' => $seller->name]);

        $description = $categoryNames->isNotEmpty()
            ? __('storefront.seller_page.meta_description', ['company' => $company, 'categories' => $categoryNames->implode(', ')])
            : __('storefront.seller_page.meta_description_empty', ['company' => $company]);

        if ($brandNames !== '') {
            $description .= ' '.__('storefront.seller_page.meta_brands', ['brands' => $brandNames]);
        }

        $description = Str::limit($description, 160);

        $logoUrl = $seller->logo_path ? asset('storage/'.$seller->logo_path) : null;
        $cover = $products->map(fn (Product $product) => $product->images->first())->filter()->first();
        $langSuffix = $locale !== $fallback ? '?lang='.$locale : '';

        // Public facts only: never the phone, the INN or internal fields.
        $structuredData = [
            [
                '@context' => 'https://schema.org',
                '@type' => 'Organization',
                '@id' => $url.'#organization',
                'name' => $seller->name,
                'url' => $url,
                ...($logoUrl ? ['logo' => $logoUrl] : []),
                ...($seller->about ? ['description' => Str::squish($seller->about)] : []),
                ...($place ? ['address' => array_filter([
                    '@type' => 'PostalAddress',
                    'addressLocality' => $city,
                    'addressRegion' => $region,
                    'addressCountry' => 'UZ',
                ])] : []),
            ],
            [
                '@context' => 'https://schema.org',
                '@type' => 'BreadcrumbList',
                'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => __('storefront.nav.home'), 'item' => url('/').$langSuffix],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => __('storefront.sellers_list.title'), 'item' => route('storefront.sellers.index').$langSuffix],
                    ['@type' => 'ListItem', 'position' => 3, 'name' => $seller->name, 'item' => $canonicalUrl],
                ],
            ],
        ];

        if ($products->isNotEmpty()) {
            // Same order as on the page; the product pages carry the full Product data.
            $structuredData[] = [
                '@context' => 'https://schema.org',
                '@type' => 'ItemList',
                'name' => $title,
                'numberOfItems' => $products->count(),
                'itemListElement' => $groups
                    ->flatMap(fn (array $group) => $group['products'])
                    ->values()
                    ->map(fn (Product $product, int $index) => [
                        '@type' => 'ListItem',
                        'position' => $index + 1,
                        'name' => $product->localizedName($locale) ?: (string) $product->name,
                        'url' => route('storefront.products.show', ['productSlug' => $product->slug[$locale] ?? $product->slug[$fallback] ?? $product->id]).$langSuffix,
                    ])
                    ->all(),
            ];
        }

        return view('livewire.storefront.sellers.show', [
            'seller' => $seller,
            'groups' => $groups,
            'productsCount' => $products->count(),
            'place' => $place,
            'sinceYear' => $seller->approved_at?->year,
        ])->layout('layouts.storefront', [
            'title' => $title,
            'metaDescription' => $description,
            'canonicalUrl' => $canonicalUrl,
            'hreflangAlternates' => $alternates,
            // A company with nothing to show is a thin page: keep it out of the index.
            'robots' => $products->isEmpty() ? 'noindex,follow' : 'index,follow',
            'ogImage' => $logoUrl ?? ($cover ? asset('storage/'.$cover->path) : null),
            'structuredData' => $structuredData,
            'navCategories' => Category::navList(),
            'bottomBar' => 'selection',
        ]);
    }
}
