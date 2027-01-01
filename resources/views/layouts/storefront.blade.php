<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">

        <link rel="icon" type="image/svg+xml" href="/favicon.svg">
        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        <title>{{ isset($title) ? $title.' · Ribbon' : 'Ribbon' }}</title>

        {{--
            Generic SEO head block, driven entirely by data each storefront
            page passes into ->layout('layouts.storefront', [...]) —
            centralized here (rather than duplicated per-page via
            @push('meta')) so every future buyer-facing page (product,
            search, ...) gets the same tag shape just by supplying the same
            variable names. Page components own the actual URLs/copy/schema;
            this block is presentation-only. See seo-engineer notes on
            Storefront\Home and Storefront\Catalog\Show for the query-string
            (filters/sort/pagination) canonicalization rules.

            $effectiveMetaDescription/$effectiveOgImage fall back to the
            sitewide Setting row (admin.seo.show) when a page doesn't
            supply its own — $settings itself comes from AppServiceProvider's
            layouts.storefront view composer, not any individual page.
        --}}
        @php
            $effectiveMetaDescription = $metaDescription ?? $settings->metaDescriptionFor(app()->getLocale());
            $effectiveOgImage = $ogImage ?? ($settings->default_og_image_path
                ? \Illuminate\Support\Facades\Storage::disk('public')->url($settings->default_og_image_path)
                : null);
        @endphp

        @if ($effectiveMetaDescription)
            <meta name="description" content="{{ $effectiveMetaDescription }}">
        @endif

        <meta name="robots" content="{{ $robots ?? 'index,follow' }}">

        @isset($canonicalUrl)
            <link rel="canonical" href="{{ $canonicalUrl }}">
        @endisset

        @isset($hreflangAlternates)
            @foreach ($hreflangAlternates as $hreflang => $altUrl)
                <link rel="alternate" hreflang="{{ $hreflang }}" href="{{ $altUrl }}">
            @endforeach
        @endisset

        @php
            // og:locale wants underscore region-tagged codes, not the bare
            // uz/ru/en locale keys used everywhere else in this app.
            $ogLocaleMap = ['uz' => 'uz_UZ', 'ru' => 'ru_RU', 'en' => 'en_US'];
            $currentOgLocale = $ogLocaleMap[app()->getLocale()] ?? 'en_US';
        @endphp

        <meta property="og:site_name" content="{{ __('storefront.nav.brand') }}">
        <meta property="og:type" content="{{ $ogType ?? 'website' }}">
        <meta property="og:title" content="{{ $title ?? __('storefront.nav.brand') }}">
        <meta property="og:locale" content="{{ $currentOgLocale }}">
        @isset($hreflangAlternates)
            @foreach ($hreflangAlternates as $hreflang => $altUrl)
                @continue($hreflang === app()->getLocale() || $hreflang === 'x-default')
                <meta property="og:locale:alternate" content="{{ $ogLocaleMap[$hreflang] ?? $hreflang }}">
            @endforeach
        @endisset
        @if ($effectiveMetaDescription)
            <meta property="og:description" content="{{ $effectiveMetaDescription }}">
        @endif
        @isset($canonicalUrl)
            <meta property="og:url" content="{{ $canonicalUrl }}">
        @endisset
        @if ($effectiveOgImage)
            <meta property="og:image" content="{{ $effectiveOgImage }}">
        @endif

        <meta name="twitter:card" content="{{ $effectiveOgImage ? 'summary_large_image' : 'summary' }}">
        <meta name="twitter:title" content="{{ $title ?? __('storefront.nav.brand') }}">
        @if ($effectiveMetaDescription)
            <meta name="twitter:description" content="{{ $effectiveMetaDescription }}">
        @endif
        @if ($effectiveOgImage)
            <meta name="twitter:image" content="{{ $effectiveOgImage }}">
        @endif

        @isset($structuredData)
            @foreach ($structuredData as $schema)
                <script type="application/ld+json">{!! json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
            @endforeach
        @endisset

        {{--
            Sitewide tracking/verification, sourced from .env through
            config('ribbon.seo') — every storefront page gets each tag
            whenever its value is set, no per-page opt-in needed.
        --}}
        @if (config('ribbon.seo.google_site_verification'))
            <meta name="google-site-verification" content="{{ config('ribbon.seo.google_site_verification') }}">
        @endif
        @if (config('ribbon.seo.yandex_site_verification'))
            <meta name="yandex-verification" content="{{ config('ribbon.seo.yandex_site_verification') }}">
        @endif

        @stack('meta')

        @if (config('ribbon.seo.google_analytics_id'))
            <script async src="https://www.googletagmanager.com/gtag/js?id={{ config('ribbon.seo.google_analytics_id') }}"></script>
            <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
                window.dataLayer = window.dataLayer || [];
                function gtag() { dataLayer.push(arguments); }
                gtag('js', new Date());
                gtag('config', @js(config('ribbon.seo.google_analytics_id')));
            </script>
        @endif

        @if (config('ribbon.seo.yandex_metrica_id'))
            <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
                (function(m,e,t,r,i,k,a){m[i]=m[i]||function(){(m[i].a=m[i].a||[]).push(arguments)};
                m[i].l=1*new Date();
                for (var j = 0; j < document.scripts.length; j++) {if (document.scripts[j].src === r) { return; }}
                k=e.createElement(t),a=e.getElementsByTagName(t)[0],k.async=1,k.src=r,a.parentNode.insertBefore(k,a)})
                (window, document, "script", "https://mc.yandex.ru/metrika/tag.js", "ym");

                ym(@js(config('ribbon.seo.yandex_metrica_id')), "init", {
                    clickmap: true,
                    trackLinks: true,
                    accurateTrackBounce: true,
                });
            </script>
            <noscript>
                <div><img src="https://mc.yandex.ru/watch/{{ config('ribbon.seo.yandex_metrica_id') }}" style="position:absolute; left:-9999px;" alt=""></div>
            </noscript>
        @endif

        @fonts

        @vite(['resources/css/app.css', 'resources/js/app.js'])

        @livewireStyles
    </head>
    {{--
        Buyer storefront shell (specs 18, 19, 20): enterprise look (slight radius, borders first, elev-* only on
        header-after-scroll / mega panel / drawer / bottom bars). 56/64px sticky header with the lg+ Catalog mega
        trigger, non-sticky content strip (lg+), search row below md with the one Catalog button (opens the left drawer below lg),
        exactly one fixed bottom bar per page chosen by $bottomBar ('selection' | 'product' | 'none').
        Layout variable: $hideContentNav (lg+ strip; request page).
    --}}
    @php
        $bottomBar = $bottomBar ?? 'selection';
        $hideContentNav = $hideContentNav ?? false;
        $selectionCount = \App\Services\OfferSelectionService::count();
        $navCategories = $navCategories ?? \App\Models\Category::navList();
        $currentLocale = app()->getLocale();
        $defaultLocale = config('ribbon.locales')[0];
        $searchQuery = request()->routeIs('storefront.search') && is_string(request('q')) ? request('q') : '';
        $catalogActive = request()->routeIs('storefront.catalog.show', 'storefront.products.show');

        // Content menu (spec 19 3.3): Sellers, Brands, Articles (news included), header-flagged CMS pages (max 3), Contact. Home comes first in the strip / drawer.
        $currentPath = '/'.ltrim(request()->path(), '/');
        $sellersLink = ['label' => __('storefront.nav.sellers'), 'url' => route('storefront.sellers.index'), 'active' => request()->routeIs('storefront.sellers.*'), 'icon' => 'store'];
        $brandsLink = ['label' => __('storefront.nav.brands'), 'url' => route('storefront.brands.index'), 'active' => request()->routeIs('storefront.brands.*'), 'icon' => 'tag'];
        $contentLinks = [
            ['label' => __('storefront.articles.title'), 'url' => route('storefront.articles.index'), 'active' => request()->routeIs('storefront.articles.*', 'storefront.news.*'), 'icon' => 'book'],
        ];
        foreach ($menuPages['header'] as $headerPage) {
            if ($headerPage['key'] === 'for-sellers') {
                continue;
            }
            $contentLinks[] = [
                'label' => $headerPage['title'],
                'url' => $headerPage['url'],
                'active' => '/'.ltrim((string) parse_url($headerPage['url'], PHP_URL_PATH), '/') === $currentPath,
                'icon' => 'document',
            ];
        }
        $contentLinks[] = ['label' => __('storefront.nav.contact'), 'url' => route('storefront.contact'), 'active' => request()->routeIs('storefront.contact'), 'icon' => 'email', 'iconOnly' => true];
        $stripLinks = [['label' => __('storefront.nav.home'), 'url' => route('storefront.home'), 'active' => request()->routeIs('storefront.home'), 'icon' => 'home', 'iconOnly' => true], $sellersLink, $brandsLink, ...$contentLinks];

        // The "why sell here" page, linked only while it is published.
        $forSellersUrl = \App\Models\Page::query()->isPublished()->where('key', 'for-sellers')->exists() ? route('storefront.pages.for-sellers') : null;

        // Below lg the one Catalog control opens the drawer; it looks like the desktop Catalog button.
        $catalogButton = 'h-11 shrink-0 items-center gap-2 rounded-sm border px-3 text-sm font-semibold whitespace-nowrap text-white hover:bg-accent-800 border-accent-700 bg-accent-700';

        $legalAddress = $settings->office_address[$currentLocale] ?? ($settings->office_address[$defaultLocale] ?? '');
        $legalAddress = implode(' · ', array_filter(array_map('trim', preg_split('/\R/', (string) $legalAddress) ?: [])));
        $footerLink = 'inline-flex min-h-11 items-center text-sm text-text-secondary hover:text-accent-700 hover:underline lg:min-h-8';
        $footerHeading = 'text-sm font-semibold text-text-primary';
        $companyPages = collect($menuPages['footer']['company'])->reject(fn ($p) => ($p['key'] ?? null) === 'for-sellers');
        $hasContactInfo = $settings->admin_phone || $settings->admin_email || $settings->isTelegramBotConnected() || $settings->telegram_channel_url;
    @endphp
    <body
        class="storefront bg-surface text-base text-text-primary antialiased {{ $bottomBar === 'selection' && $selectionCount > 0 ? 'pb-[calc(var(--spacing-bar-slim)+env(safe-area-inset-bottom))] lg:pb-0' : '' }} {{ $bottomBar === 'product' ? 'pb-[calc(var(--spacing-bar-action)+env(safe-area-inset-bottom))] lg:pb-0' : '' }}"
        x-data="{ drawerOpen: false, drawerFrom: null, filtersOpen: false, scrolled: false, selectionCount: {{ $selectionCount }} }"
        x-on:scroll.window.passive="scrolled = window.scrollY > 8"
        x-on:keydown.escape.window="drawerOpen = false"
        x-on:selection-changed.window="selectionCount = $event.detail.count"
        x-on:livewire:navigated.window="drawerOpen = false"
    >
        <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-(--z-toast) focus:rounded-sm focus:border focus:border-accent-700 focus:bg-surface focus:px-4 focus:py-3">{{ __('storefront.nav.skip') }}</a>

        <x-storefront.top-line :settings="$settings" />

        <header
            class="sticky top-0 z-(--z-sticky) border-b border-border bg-surface transition-shadow motion-reduce:transition-none"
            x-bind:class="scrolled ? 'elev-1 border-border-strong!' : ''"
        >
            {{-- lg+: two equal side columns keep the search field on the page's centre line, over the menu links. --}}
            <div class="mx-auto flex h-storefront-header max-w-7xl items-center gap-1 px-2 md:gap-4 md:px-6 lg:grid lg:grid-cols-[1fr_minmax(0,26rem)_1fr]">
                <button
                    type="button"
                    class="flex size-11 shrink-0 items-center justify-center rounded-sm text-text-primary lg:hidden"
                    x-ref="drawerOpener"
                    x-on:click="drawerFrom = $el; drawerOpen = true"
                    aria-label="{{ __('storefront.nav.open_menu') }}"
                    aria-controls="storefront-drawer"
                    x-bind:aria-expanded="drawerOpen"
                >
                    <x-storefront.icon name="menu" class="size-6" />
                </button>

                {{-- The Catalog menu lives in the content strip below, next to Home. --}}
                <a href="{{ route('storefront.home') }}" wire:navigate class="flex h-11 shrink-0 items-center px-2 md:px-0 lg:justify-self-start">
                    <x-logo size="md" class="lg:text-3xl" />
                </a>

                <button type="button" x-on:click="drawerFrom = $el; drawerOpen = true" aria-controls="storefront-drawer" aria-haspopup="dialog" x-bind:aria-expanded="drawerOpen" @if ($catalogActive) aria-current="true" @endif class="hidden md:inline-flex lg:hidden {{ $catalogButton }}">
                    <x-storefront.icon name="catalog-grid" class="size-5" />
                    {{ __('storefront.nav.catalog_trigger') }}
                </button>

                <x-storefront.search-form id="sf-search-d" :value="$searchQuery" class="hidden min-w-0 flex-1 md:mx-auto md:block md:max-w-[26rem] lg:w-full" />

                <div class="flex-1 md:hidden"></div>

                <div class="flex shrink-0 items-center lg:gap-4 lg:justify-self-end">
                <nav aria-label="{{ __('storefront.nav.language') }}" class="hidden lg:block">
                    <x-storefront.locale-switch compact />
                </nav>

                <a
                    href="{{ route('storefront.offer-request.show') }}"
                    x-on:click.prevent="Livewire.dispatch('open-offer-request')"
                    class="relative flex size-11 shrink-0 items-center justify-center rounded-sm text-text-primary hover:bg-surface-hover"
                    title="{{ __('storefront.nav.selection_label') }}"
                >
                    {{-- Accessible name = label + the live badge count (an aria-label would freeze the count at page load). --}}
                    <span class="sr-only">{{ __('storefront.nav.selection_label') }}</span>
                    <x-storefront.icon name="list-checked" class="size-6" />
                    <span
                        x-show="selectionCount > 0"
                        x-text="selectionCount"
                        @if ($selectionCount < 1) x-cloak @endif
                        class="absolute top-0.5 right-0.5 flex h-5 min-w-5 items-center justify-center rounded-xs bg-accent-700 px-1 text-xs font-medium text-white tabular-nums"
                    >{{ $selectionCount }}</span>
                </a>
                </div>
            </div>
        </header>

        @unless ($hideContentNav)
            <x-storefront.content-strip :mega="$mega" :catalog-active="$catalogActive" :links="$stripLinks" />
        @endunless

        <div class="flex items-center gap-2 border-b border-border bg-surface px-4 py-2 md:hidden">
                <button type="button" x-on:click="drawerFrom = $el; drawerOpen = true" aria-controls="storefront-drawer" aria-haspopup="dialog" x-bind:aria-expanded="drawerOpen" @if ($catalogActive) aria-current="true" @endif class="inline-flex {{ $catalogButton }}">
                    <x-storefront.icon name="catalog-grid" class="size-5" />
                    {{ __('storefront.nav.catalog_trigger') }}
                </button>
            {{-- Short placeholder: the long one is cut off beside the Catalog button. --}}
            <x-storefront.search-form id="sf-search-m" :value="$searchQuery" :placeholder="__('storefront.nav.search_submit').'…'" class="min-w-0 flex-1" />
        </div>

        {{-- Drawer (below lg) --}}
        <div x-show="drawerOpen" x-cloak x-transition.opacity class="fixed inset-0 z-(--z-nav-backdrop) bg-scrim lg:hidden" x-on:click="drawerOpen = false"></div>
        <aside
            id="storefront-drawer"
            x-show="drawerOpen"
            x-cloak
            x-trap.noscroll="drawerOpen"
            {{-- Return focus to the opener only on an open→closed change.
                 x-effect also ran on init and after each wire:navigate, which
                 stole focus from the skip link on every page (QA N-03). --}}
            x-init="$watch('drawerOpen', (open, wasOpen) => { if (! open && wasOpen) $nextTick(() => (drawerFrom ?? $refs.drawerOpener)?.focus({ preventScroll: true })) })"
            role="dialog"
            aria-modal="true"
            aria-label="{{ __('storefront.nav.menu') }}"
            x-transition:enter="transition duration-200 ease-out"
            x-transition:enter-start="-translate-x-full"
            x-transition:enter-end="translate-x-0"
            x-transition:leave="transition duration-150 ease-in"
            x-transition:leave-start="translate-x-0"
            x-transition:leave-end="-translate-x-full"
            class="elev-3 fixed inset-y-0 left-0 z-(--z-nav) flex w-drawer flex-col border-r border-border-strong bg-surface pb-[env(safe-area-inset-bottom)] motion-reduce:transition-none lg:hidden"
        >
            <div class="flex h-14 shrink-0 items-center justify-between border-b border-border-strong pr-1 pl-4">
                <x-logo size="md" />
                <button type="button" x-on:click="drawerOpen = false" class="flex size-11 items-center justify-center rounded-sm text-text-primary" aria-label="{{ __('storefront.nav.close_menu') }}">
                    <x-storefront.icon name="close" class="size-5" />
                </button>
            </div>

            @php
                $drawerRow = 'flex min-h-11 items-center justify-between gap-2 rounded-sm px-3 py-2 text-sm';
                $drawerOn = 'bg-accent-50 font-semibold text-accent-800';
                $drawerOff = 'text-text-primary hover:bg-surface-hover';
            @endphp
            <div class="flex-1 overflow-y-auto overscroll-contain py-2">
                <div class="px-2">
                    <a href="{{ route('storefront.home') }}" wire:navigate x-on:click="drawerOpen = false" @if (request()->routeIs('storefront.home')) aria-current="page" @endif class="{{ $drawerRow }} {{ request()->routeIs('storefront.home') ? $drawerOn : $drawerOff }}"><span class="flex min-w-0 items-center gap-3"><x-storefront.icon name="home" class="size-5 shrink-0 text-text-muted" /><span>{{ __('storefront.nav.home') }}</span></span></a>
                    <a href="{{ $sellersLink['url'] }}" wire:navigate x-on:click="drawerOpen = false" @if ($sellersLink['active']) aria-current="page" @endif class="{{ $drawerRow }} {{ $sellersLink['active'] ? $drawerOn : $drawerOff }}"><span class="flex min-w-0 items-center gap-3"><x-storefront.icon name="store" class="size-5 shrink-0 text-text-muted" /><span>{{ $sellersLink['label'] }}</span></span></a>
                    <a href="{{ $brandsLink['url'] }}" wire:navigate x-on:click="drawerOpen = false" @if ($brandsLink['active']) aria-current="page" @endif class="{{ $drawerRow }} {{ $brandsLink['active'] ? $drawerOn : $drawerOff }}"><span class="flex min-w-0 items-center gap-3"><x-storefront.icon name="tag" class="size-5 shrink-0 text-text-muted" /><span>{{ $brandsLink['label'] }}</span></span></a>
                </div>

                <p class="px-4 pt-4 pb-1 text-xs font-semibold text-text-muted uppercase tracking-[0.04em]">{{ __('storefront.nav.catalog') }}</p>
                @if ($mega['categories'])
                    <x-storefront.drawer-catalog :mega="$mega" />
                @else
                    <p class="px-4 text-sm text-text-muted">{{ __('storefront.nav.no_categories') }}</p>
                @endif

                <hr class="my-2 border-border">

                <div class="px-2">
                    @foreach ($contentLinks as $l)
                        <a href="{{ $l['url'] }}" wire:navigate x-on:click="drawerOpen = false" @if ($l['active']) aria-current="page" @endif class="{{ $drawerRow }} {{ $l['active'] ? $drawerOn : $drawerOff }}"><span class="flex min-w-0 items-center gap-3"><x-storefront.icon :name="$l['icon'] ?? 'document-text'" class="size-5 shrink-0 text-text-muted" /><span>{{ $l['label'] }}</span></span></a>
                    @endforeach
                </div>

                <hr class="my-2 border-border">

                <p class="px-4 pt-2 pb-1 text-xs font-semibold text-text-muted uppercase tracking-[0.04em]">{{ __('storefront.footer.sellers_heading') }}</p>
                <div class="px-2">
                    <a href="{{ route('sellers.register') }}" wire:navigate x-on:click="drawerOpen = false" class="{{ $drawerRow }} {{ $drawerOff }}"><span class="flex min-w-0 items-center gap-3"><x-storefront.icon name="user-add" class="size-5 shrink-0 text-text-muted" /><span>{{ __('storefront.nav.become_seller') }}</span></span></a>
                    <a href="{{ route('login') }}" wire:navigate x-on:click="drawerOpen = false" class="{{ $drawerRow }} {{ $drawerOff }}"><span class="flex min-w-0 items-center gap-3"><x-storefront.icon name="login" class="size-5 shrink-0 text-text-muted" /><span>{{ __('storefront.nav.seller_login') }}</span></span></a>
                </div>
            </div>

            <div class="shrink-0 space-y-3 border-t border-border-strong p-4">
                <nav aria-label="{{ __('storefront.nav.language') }}"><x-storefront.locale-switch full /></nav>
                @if ($settings->admin_phone)
                    <a href="tel:{{ $settings->admin_phone }}" class="flex h-11 items-center font-mono text-sm text-text-primary tabular-nums hover:text-accent-700">{{ $settings->admin_phone }}</a>
                @endif
                @if ($settings->isTelegramBotConnected())
                    <a href="https://t.me/{{ $settings->telegram_bot_username }}" target="_blank" rel="noopener" class="flex h-11 items-center text-sm text-text-primary hover:text-accent-700">{{ __('storefront.footer.chat_telegram') }}</a>
                @endif
            </div>
        </aside>

        {{-- Spec 23: home lays out its own full-width bands, so <main> and the footer add no box or margin. --}}
        @php
            $flushMain = $flushMain ?? false;
        @endphp
        <main id="main" class="{{ $flushMain ? '' : 'mx-auto max-w-7xl px-4 py-6 md:px-6 md:py-12' }}">
            {{ $slot }}
        </main>

        {{-- Footer (spec 19 section 6 + spec 20 8.4) - no account/order links (buyers never register). --}}
        <footer class="{{ $flushMain ? '' : 'mt-16' }} border-t border-border bg-surface-band">
            <div class="mx-auto max-w-7xl px-4 py-10 md:px-6 md:py-12">
                {{-- lg+: columns spread edge to edge, however many of the optional ones exist. --}}
                <div class="grid grid-cols-2 gap-x-6 gap-y-8 sm:grid-cols-3 lg:flex lg:justify-between lg:gap-x-6">
                    <div class="col-span-2 sm:col-span-3 lg:max-w-xs">
                        <a href="{{ route('storefront.home') }}" wire:navigate class="inline-flex min-h-11 items-center">
                            <x-logo size="md" />
                        </a>
                        <p class="mt-2 max-w-xs text-sm text-text-secondary">{{ __('storefront.footer.tagline') }}</p>
                        <nav aria-label="{{ __('storefront.nav.language') }}" class="mt-4 inline-block"><x-storefront.locale-switch /></nav>
                    </div>

                    <div class="col-span-2 sm:col-span-1">
                        <p class="{{ $footerHeading }}">{{ __('storefront.footer.catalog_heading') }}</p>
                        <ul class="mt-2 grid grid-cols-2 gap-x-4 sm:block">
                            @forelse ($navCategories as $navCategory)
                                <li>
                                    <a
                                        href="{{ route('storefront.catalog.show', ['categorySlug' => $navCategory->slug[$currentLocale] ?? '']) }}"
                                        wire:navigate
                                        class="{{ $footerLink }}"
                                    >{{ $navCategory->name[$currentLocale] ?? '' }}</a>
                                </li>
                            @empty
                                <li class="text-sm text-text-muted">{{ __('storefront.nav.no_categories') }}</li>
                            @endforelse
                        </ul>
                    </div>

                    <div>
                        <p class="{{ $footerHeading }}">{{ __('storefront.footer.company_heading') }}</p>
                        <ul class="mt-2">
                            <li><a href="{{ route('storefront.articles.index') }}" wire:navigate class="{{ $footerLink }}">{{ __('storefront.articles.title') }}</a></li>
                            @foreach ($companyPages as $footerPage)
                                <li><a href="{{ $footerPage['url'] }}" wire:navigate class="{{ $footerLink }}">{{ $footerPage['title'] }}</a></li>
                            @endforeach
                            <li><a href="{{ route('storefront.contact') }}" wire:navigate class="{{ $footerLink }}">{{ __('storefront.nav.contact') }}</a></li>
                        </ul>
                    </div>

                    <div>
                        <p class="{{ $footerHeading }}">{{ __('storefront.footer.sellers_heading') }}</p>
                        <ul class="mt-2">
                            <li><a href="{{ route('storefront.sellers.index') }}" wire:navigate class="{{ $footerLink }}">{{ __('storefront.nav.sellers') }}</a></li>
                            <li><a href="{{ route('storefront.brands.index') }}" wire:navigate class="{{ $footerLink }}">{{ __('storefront.nav.brands') }}</a></li>
                            @if ($forSellersUrl)
                                <li><a href="{{ $forSellersUrl }}" wire:navigate class="{{ $footerLink }}">{{ __('storefront.nav.for_sellers') }}</a></li>
                            @endif
                            <li><a href="{{ route('sellers.register') }}" wire:navigate class="{{ $footerLink }}">{{ __('storefront.nav.become_seller') }}</a></li>
                            <li><a href="{{ route('login') }}" wire:navigate class="{{ $footerLink }}">{{ __('storefront.nav.seller_login') }}</a></li>
                        </ul>
                    </div>

                    @if ($menuPages['footer']['legal'])
                        <div>
                            <p class="{{ $footerHeading }}">{{ __('storefront.footer.legal_heading') }}</p>
                            <ul class="mt-2">
                                @foreach ($menuPages['footer']['legal'] as $footerPage)
                                    <li><a href="{{ $footerPage['url'] }}" wire:navigate class="{{ $footerLink }}">{{ $footerPage['title'] }}</a></li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @if ($hasContactInfo)
                        <div class="col-span-2 sm:col-span-1">
                            <p class="{{ $footerHeading }}">{{ __('storefront.footer.contact_heading') }}</p>
                            <ul class="mt-2">
                                @if ($settings->admin_phone)
                                    <li><a href="tel:{{ $settings->admin_phone }}" class="{{ $footerLink }} font-mono tabular-nums">{{ $settings->admin_phone }}</a></li>
                                @endif
                                @if ($settings->admin_email)
                                    <li><a href="mailto:{{ $settings->admin_email }}" class="{{ $footerLink }}">{{ $settings->admin_email }}</a></li>
                                @endif
                                @if ($settings->isTelegramBotConnected())
                                    <li><a href="https://t.me/{{ $settings->telegram_bot_username }}" target="_blank" rel="noopener" class="{{ $footerLink }}">{{ __('storefront.footer.chat_telegram') }}</a></li>
                                @endif
                                @if ($settings->telegram_channel_url)
                                    <li><a href="{{ $settings->telegram_channel_url }}" target="_blank" rel="noopener" class="{{ $footerLink }}">{{ __('storefront.contact.channel') }}</a></li>
                                @endif
                            </ul>
                        </div>
                    @endif
                </div>
            </div>

            {{-- Legal identity + marketplace disclaimer (spec 20 8.4). Never prints empty labels. --}}
            <div class="border-t border-border bg-surface">
                <div class="mx-auto flex max-w-7xl flex-col items-center gap-2 px-4 py-4 text-center md:px-6">
                    <p class="flex flex-wrap items-baseline justify-center gap-x-3 gap-y-1 text-xs text-text-secondary">
                        @if ($settings->legal_name)
                            <span class="font-medium text-text-primary">© {{ now()->year }} {{ $settings->legal_name }}</span>
                        @else
                            <span class="font-medium text-text-primary">{{ __('storefront.footer.copyright', ['year' => now()->year]) }}</span>
                        @endif
                        @if ($settings->legal_inn)
                            <span>{{ __('storefront.footer.inn') }} <span class="font-mono tabular-nums">{{ $settings->legal_inn }}</span></span>
                        @endif
                        @if ($legalAddress !== '')
                            <span>{{ $legalAddress }}</span>
                        @endif
                    </p>
                    <p class="max-w-3xl text-xs text-text-muted">{{ __('storefront.footer.disclaimer') }}</p>
                </div>
            </div>
        </footer>

        {{-- The single fixed bottom bar: selection mode here; product mode is rendered by the product page. --}}
        @if ($bottomBar === 'selection')
            <x-storefront.selection-bar :count="$selectionCount" />
        @endif

        {{-- The Ribbon consultant: on every public page. --}}
        {{-- The request window: on every storefront page except /request itself, which shows the same form in the page. --}}
        @unless (request()->routeIs('storefront.offer-request.show'))
            <livewire:storefront.offer-request.modal />
        @endunless
        <livewire:storefront.chat-widget />

        <x-dev.role-switcher />

        @livewireScripts
    </body>
</html>
