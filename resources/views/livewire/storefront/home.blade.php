@php
    $locale = app()->getLocale();
    $defaultLocale = config('ribbon.locales')[0];
@endphp

{{-- Full-width bands (spec 23 section 4); each holds its own page-wrap column. --}}
<div>
    {{--
        Hero: banners right under the navbar (owner decision), then the page's only <h1>, a self-contained
        factual definition of Ribbon (GEO: extractable answer) and the two ways forward.
    --}}
    <section aria-labelledby="home-intro-heading" class="on-dark bg-hero">
        <div class="page-wrap {{ $heroBanners->isNotEmpty() ? 'pt-3 pb-5 md:pt-4 md:pb-6' : 'py-8 md:py-12' }}">
            @if ($heroBanners->isNotEmpty())
                <x-storefront.hero-carousel :banners="$heroBanners" :locale="$locale" :default-locale="$defaultLocale" />
            @endif

            <div class="mx-auto max-w-4xl text-center {{ $heroBanners->isNotEmpty() ? 'mt-4' : '' }}">
                <h1 id="home-intro-heading" class="text-[1.375rem] leading-7 font-bold text-hero-text md:text-title md:leading-9">
                    {{ __('storefront.home.h1') }}
                </h1>
                <p class="mx-auto mt-2 line-clamp-3 max-w-3xl text-sm text-hero-muted md:line-clamp-none md:text-base">
                    {{ __('storefront.home.lead') }}
                </p>
                <div class="mt-4 grid grid-cols-2 gap-2 sm:flex sm:justify-center sm:gap-3">
                    <a href="#home-categories-heading" class="inline-flex h-11 items-center justify-center gap-2 rounded-sm bg-white px-3 text-center text-sm leading-tight font-semibold text-cobalt-900 hover:bg-cobalt-50 md:h-12 md:px-6 md:text-base">
                        {{ __('storefront.home.hero_browse') }}
                        <x-storefront.icon name="arrow-right" class="size-4 shrink-0" stroke="2" />
                    </a>
                    <a href="{{ route('storefront.contact') }}" wire:navigate class="inline-flex h-11 items-center justify-center gap-2 rounded-sm border border-white/60 px-3 text-center text-sm leading-tight font-semibold text-white hover:bg-white/10 md:h-12 md:px-6 md:text-base">
                        {{ __('storefront.home.hero_write') }}
                    </a>
                </div>
            </div>
        </div>
    </section>

    {{-- Category tiles (real links; this grid is the home page's category nav) --}}
    <section aria-labelledby="home-categories-heading" class="page-wrap pt-6 pb-band-sm md:pt-4 md:pb-band">
        <h2 id="home-categories-heading" class="scroll-mt-28 text-center text-lg font-semibold text-text-primary md:text-xl">{{ __('storefront.home.categories_heading') }}</h2>

        @if ($categories->isEmpty())
            <div class="mt-4 rounded-md border border-border-strong">
                <x-empty-state variant="empty" :title="__('storefront.home.no_categories_title')" :description="__('storefront.home.no_categories_body')" />
            </div>
        @else
            <div class="grid-balanced mt-4 [--cols:2] [--gap:0.75rem] md:[--gap:1rem] {{ $categories->count() % 4 === 0 ? 'md:[--cols:4]' : 'md:[--cols:3]' }}">
                @foreach ($categories as $category)
                    <x-storefront.tile
                        :href="route('storefront.catalog.show', ['categorySlug' => $category->slug[$locale] ?? ''])"
                        :name="$category->name[$locale] ?? ($category->name[$defaultLocale] ?? '')"
                        :count="$category->approved_products_count ?? 0"
                        :icon="$category->icon"
                        :image="$category->image_path ? \Illuminate\Support\Facades\Storage::disk('public')->url($category->image_path) : null"
                    />
                @endforeach
            </div>
        @endif
    </section>

    {{-- Trust band (spec 20 8.3): four facts that hold for every seller; copy in lang storefront.trust.* --}}
    <x-storefront.trust-strip />

    {{-- Recently added, as cards: phone 4, tablet 6, desktop 8 (all 8 stay in the DOM). --}}
    @if ($recentProducts->isNotEmpty())
        <section aria-labelledby="home-products-heading" class="bg-surface-band">
            <div class="page-wrap py-band-sm md:py-band">
                <x-storefront.section-heading center id="home-products-heading" :title="__('storefront.home.products_heading')" />
                @error('selection')
                    <p class="mt-4 rounded-md border border-border-strong bg-surface px-4 py-2 text-sm font-medium text-danger-700" role="alert">{{ $message }}</p>
                @enderror
                <ul aria-label="{{ __('storefront.home.products_heading') }}" class="grid-balanced mt-6 [--cols:1] [--gap:0.75rem] max-sm:[&>li:nth-child(n+5)]:hidden sm:[--cols:2] sm:max-lg:[&>li:nth-child(n+7)]:hidden md:[--cols:3] md:[--gap:1rem] lg:[--cols:4]">
                    @foreach ($recentProducts as $product)
                        <x-storefront.product-row :product="$product" :show-category="true" :card="true" wire:key="home-product-{{ $product->id }}" />
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    {{-- Secondary banners (home_secondary) --}}
    @if ($secondaryBanners->isNotEmpty())
        <section class="page-wrap pt-band-sm md:pt-band">
            <div class="grid-balanced sm:[--cols:2] lg:[--cols:3]">
                @foreach ($secondaryBanners as $banner)
                    @php $bannerTitle = $banner->title[$locale] ?? ($banner->title[$defaultLocale] ?? ''); @endphp
                    <x-storefront.banner-frame :href="$banner->link_url" class="block overflow-hidden rounded-lg border border-border bg-surface-subtle hover:border-accent-700">
                        @if ($banner->isDesigned())
                            <x-storefront.designed-banner :banner="$banner" :locale="$locale" shape="card" />
                        @else
                            <img
                                src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($banner->image_path) }}"
                                alt="{{ $bannerTitle }}"
                                class="aspect-[16/9] w-full object-cover"
                                loading="lazy"
                            >
                            @if ($bannerTitle !== '')
                                <p class="border-t border-border bg-surface-band px-3 py-2 text-center text-sm font-semibold text-text-primary">{{ $bannerTitle }}</p>
                            @endif
                        @endif
                    </x-storefront.banner-frame>
                @endforeach
            </div>
        </section>
    @endif

    {{-- How it works (GEO): plain factual process, answers "how does Ribbon work / can I buy online". --}}
    <section aria-labelledby="home-how-heading" class="page-wrap py-band-sm md:py-band">
        <x-storefront.section-heading center id="home-how-heading" :title="__('storefront.home.how_heading')" />
        {{-- The factual "what is Ribbon" definition (GEO), next to the steps it introduces. --}}
        <p class="mx-auto mt-3 max-w-3xl text-center text-sm text-pretty text-text-secondary md:text-base">{{ __('storefront.home.intro') }}</p>
        <ol class="mt-8 grid gap-6 md:grid-cols-3 md:gap-8">
            @foreach ([1, 2, 3] as $step)
                <li class="relative flex items-start gap-4 md:flex-col md:items-center md:gap-3 md:text-center">
                    <span aria-hidden="true" class="flex size-12 shrink-0 items-center justify-center rounded-sm bg-accent-700 font-mono text-lg font-semibold text-white">{{ $step }}</span>
                    @if ($step < 3)
                        <span aria-hidden="true" class="absolute top-6 left-[calc(50%+2.5rem)] hidden h-px w-[calc(100%-3rem)] bg-border-strong md:block"></span>
                    @endif
                    <div>
                        <p class="text-base font-semibold text-text-primary md:text-lg">{{ __('storefront.home.how_title_'.$step) }}</p>
                        <p class="mt-1 text-sm text-pretty text-text-secondary">{{ __('storefront.home.how_'.$step) }}</p>
                    </div>
                </li>
            @endforeach
        </ol>
    </section>

    {{-- "From Ribbon" articles teaser --}}
    @if ($recentArticles->isNotEmpty())
        <section aria-labelledby="home-articles-heading" class="bg-surface-band">
            <div class="page-wrap py-band-sm md:py-band">
                <x-storefront.section-heading center id="home-articles-heading" :title="__('storefront.home.articles_heading')" :href="route('storefront.articles.index')" :link-label="__('storefront.home.articles_view_all')">
                    <a href="{{ route('storefront.news.index') }}" wire:navigate class="inline-flex h-11 items-center gap-1 text-sm font-medium text-accent-700 hover:underline">{{ __('storefront.nav.news') }}<x-storefront.icon name="arrow-right" class="size-4" stroke="2" /></a>
                </x-storefront.section-heading>
                <div class="grid-balanced mt-6 [--gap:1.5rem] max-sm:[&>*:nth-child(3)]:hidden sm:[--cols:2] lg:[--cols:3]">
                    @foreach ($recentArticles as $article)
                        <x-storefront.article-card :article="$article" :media="$recentArticles->contains(fn ($a) => filled($a->cover_image_path))" />
                    @endforeach
                </div>
            </div>
        </section>
    @endif
</div>
