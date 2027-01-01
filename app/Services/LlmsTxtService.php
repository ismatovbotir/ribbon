<?php

namespace App\Services;

use App\Models\Article;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use App\Models\Seller;
use Illuminate\Support\Str;

/**
 * /llms.txt: a short Markdown guide to the site for language models (the
 * llmstxt.org convention). Built from live public data on every request, so
 * it lists exactly what a buyer can open: active categories, companies with
 * visible products, published articles and pages. Written in English with
 * links to the English pages; the other languages are explained in it.
 */
class LlmsTxtService
{
    private const ARTICLES = 40;

    private const SELLERS = 100;

    private const BRANDS = 100;

    public function render(): string
    {
        $locales = config('ribbon.locales');
        $default = $locales[0];
        $visible = Product::query()->visibleOnStorefront()->selectRaw('category_id, count(*) as total')->groupBy('category_id')->pluck('total', 'category_id');

        $lines = [
            '# Ribbon',
            '',
            '> Ribbon ('.parse_url(url('/'), PHP_URL_HOST).') is a B2B marketplace for the auto-ID industry in Uzbekistan and the CIS: thermal transfer ribbons, labels, label printers, barcode scanners, mobile computers (PDA) and accessories. Verified Uzbek companies list products with full specifications and a visible price; buyers browse without an account and send a request for a commercial offer, or call the seller.',
            '',
            '- There is no checkout and no online payment: a request goes to the seller, who answers the buyer directly. Delivery and payment are agreed with the seller.',
            '- Every seller is a registered Uzbek company whose tax number (STIR/INN) was checked before approval.',
            '- Prices are entered by sellers in Uzbek soʻm (UZS) per unit, are indicative and not a binding offer. Each product also shows its minimum order quantity.',
            '- Sellers are ranked by experience, stock and responsiveness. Ranking is never sold and there are no promoted listings.',
            '- Every page exists in Uzbek (default address), Russian (add `?lang=ru`) and English (add `?lang=en`). Links below are the English versions.',
            '- Product pages carry schema.org Product data (specifications, brand, seller, price). All public pages are listed in ['.url('/sitemap.xml').']('.url('/sitemap.xml').').',
            '',
            '## Catalog',
            '',
        ];

        foreach (Category::where('is_active', true)->orderBy('sort_order')->get() as $category) {
            $slug = $category->slug['en'] ?? $category->slug[$default] ?? null;

            if (! $slug) {
                continue;
            }

            $count = (int) ($visible[$category->id] ?? 0);
            $names = array_filter([$category->name['ru'] ?? null, $category->name[$default] ?? null]);
            $lines[] = '- ['.$this->text($category->name['en'] ?? $category->name[$default] ?? '').']('.$this->en(route('storefront.catalog.show', ['categorySlug' => $slug])).'): '
                .$count.' '.($count === 1 ? 'product' : 'products').' listed'.($names ? '. Also called: '.$this->text(implode(' / ', $names)) : '');
        }

        $lines[] = '- [Search]('.$this->en(route('storefront.search')).'): search all products by name, brand or specification (`?q=`).';

        $sellers = Seller::query()->listedOnStorefront()->inStorefrontOrder()->limit(self::SELLERS)->get();

        if ($sellers->isNotEmpty()) {
            array_push($lines, '', '## Sellers', '');
            $lines[] = '- [All sellers]('.$this->en(route('storefront.sellers.index')).'): the list of companies selling on Ribbon';

            foreach ($sellers as $seller) {
                $lines[] = '- ['.$this->text($seller->name).']('.$this->en(route('storefront.sellers.show', ['sellerSlug' => $seller->slug])).'): verified company, '
                    .$seller->visible_products_count.' '.((int) $seller->visible_products_count === 1 ? 'product' : 'products').' listed';
            }
        }

        $brands = Brand::query()->withPage()->orderBy('name')->limit(self::BRANDS)->get();

        if ($brands->isNotEmpty()) {
            array_push($lines, '', '## Brands', '');
            $lines[] = '- [All brands]('.$this->en(route('storefront.brands.index')).'): makers of auto-ID equipment and supplies';

            foreach ($brands as $brand) {
                $summary = $this->text(Str::limit(Str::squish($brand->description['en'] ?? ''), 160, '…', preserveWords: true));
                $lines[] = '- ['.$this->text($brand->name).']('.$this->en(route('storefront.brands.show', ['brandSlug' => $brand->slug])).'): '.$summary;
            }
        }

        foreach (['article' => 'Guides and articles', 'news' => 'News'] as $type => $heading) {
            $articles = Article::where('type', $type)->whereNotNull('published_at')->where('published_at', '<=', now())->latest('published_at')->limit(self::ARTICLES)->get();

            if ($articles->isEmpty()) {
                continue;
            }

            array_push($lines, '', '## '.$heading, '');

            foreach ($articles as $article) {
                $summary = $this->text($article->excerpt['en'] ?? $article->excerpt[$default] ?? '');
                $lines[] = '- ['.$this->text($article->title['en'] ?? $article->title[$default] ?? '').']('.$article->publicUrl('en').'?lang=en)'.($summary !== '' ? ': '.$summary : '');
            }
        }

        array_push($lines, '', '## About', '');

        foreach (Page::query()->isPublished()->get() as $page) {
            $path = $page->path('en');

            if ($path) {
                $lines[] = '- ['.$this->text($page->title['en'] ?? $page->title[$default] ?? '').']('.$this->en(url($path)).')';
            }
        }

        return implode("\n", $lines)."\n";
    }

    private function en(string $url): string
    {
        return $url.(str_contains($url, '?') ? '&' : '?').'lang=en';
    }

    /** One line of plain text that cannot break the Markdown around it. */
    private function text(string $value): string
    {
        return trim(str_replace(['[', ']', '(', ')'], ['', '', '', ''], preg_replace('/\s+/u', ' ', strip_tags($value)) ?? ''));
    }
}
