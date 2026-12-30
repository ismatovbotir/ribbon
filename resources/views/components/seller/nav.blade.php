{{-- Seller navigation, defined once (sidebar + drawer). Employees: Owner only (existing gate, unchanged). --}}
{{-- Until the company is approved, its page is the only item. --}}
@php
    $seller = Auth::user()->sellers()->first();
@endphp

@if ($seller?->status !== 'approved')
    <x-panel.nav-group :label="__('sellers.nav.section_company')" :first="true" />
    <x-panel.nav-item :href="route('seller.company')" :active="request()->routeIs('seller.company')" :label="__('sellers.nav.section_company')" icon="building" />
@else

<x-panel.nav-group :label="__('sellers.nav.section_overview')" :first="true" />
<x-panel.nav-item :href="route('seller.dashboard')" :active="request()->routeIs('seller.dashboard')" :label="__('sellers.nav.dashboard')" icon="dashboard" />

{{-- Products: one link per category. A product is always created from its category's list. --}}
@php
    $navLocale = app()->getLocale();
    $navCounts = $seller->products()->toBase()->selectRaw('category_id, count(*) as total')->groupBy('category_id')->pluck('total', 'category_id');
    $navCategories = \App\Models\Category::query()
        ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $navCounts->keys()))
        ->orderBy('sort_order')->orderBy('id')->get(['id', 'name', 'slug', 'icon']);
    // The icon the admin chose for the category; a generic one when it has none or the name is unknown.
    $navIcon = fn ($icon) => $icon && isset(\App\Support\Icon::MAP[\App\Support\Icon::ALIASES[$icon] ?? $icon]) ? $icon : 'product';
    // The category of the page being viewed: the list and the new-product steps carry it in the address, a product has its own.
    $navProduct = request()->route('product');
    $navRouteCategory = request()->route('category');
    $navCurrentCategory = match (true) {
        ! request()->routeIs('seller.products.*') => null,
        $navProduct instanceof \App\Models\Product => $navProduct->category_id,
        is_string($navRouteCategory) => \App\Models\Category::findBySlugOrId($navRouteCategory)?->id,
        default => request()->integer('category') ?: null,
    };
@endphp
@php
    $navOnProducts = request()->routeIs('seller.products.*');
    $navAllActive = request()->routeIs('seller.products.index');
@endphp
<x-panel.nav-group :label="__('sellers.nav.section_catalog')" />
{{-- "Products" opens the list of all products; the arrow folds its categories. Open on any products page, otherwise as last left. --}}
<div x-data="{ open: @js($navOnProducts) || localStorage.getItem('seller-nav-products') !== 'closed' }" x-init="$watch('open', value => localStorage.setItem('seller-nav-products', value ? 'open' : 'closed'))">
    <div class="flex items-stretch">
        <a href="{{ route('seller.products.index') }}" wire:navigate
           @if ($navAllActive) aria-current="page" @endif
           class="flex h-11 min-w-0 flex-1 items-center gap-3 border-l-[3px] pl-4 text-sm dense:h-9 {{ $navAllActive ? 'border-accent-700 bg-accent-50 font-semibold text-accent-700' : 'border-transparent text-text-secondary hover:bg-surface-hover hover:text-text-primary' }}">
            <x-icon name="table" class="size-5 shrink-0" />
            <span class="min-w-0 flex-1 truncate">{{ __('sellers.nav.products') }}</span>
            @if ($navCounts->sum())
                <span class="font-mono text-xs">{{ $navCounts->sum() }}</span>
            @endif
        </a>
        <button type="button" x-on:click="open = ! open" x-bind:aria-expanded="open" aria-controls="seller-nav-categories"
                aria-label="{{ __('sellers.nav.toggle_categories') }}"
                class="flex h-11 w-11 shrink-0 items-center justify-center text-text-secondary hover:bg-surface-hover hover:text-text-primary dense:h-9 {{ $navAllActive ? 'bg-accent-50' : '' }}">
            <x-icon name="chevron-down" class="size-4 transition-transform" x-bind:class="open ? 'rotate-180' : ''" />
        </button>
    </div>
    <div id="seller-nav-categories" x-show="open" x-cloak>
        @foreach ($navCategories as $navCategory)
            @php
                $navActive = $navCurrentCategory === $navCategory->id;
            @endphp
            <a href="{{ $navCategory->sellerProductsUrl() }}" wire:navigate
               @if ($navActive) aria-current="page" @endif
               class="flex h-10 items-center gap-3 border-l-[3px] pr-4 pl-8 text-sm dense:h-8 {{ $navActive ? 'border-accent-700 bg-accent-50 font-semibold text-accent-700' : 'border-transparent text-text-secondary hover:bg-surface-hover hover:text-text-primary' }}">
                <x-icon :name="$navIcon($navCategory->icon)" class="size-4 shrink-0" />
                <span class="min-w-0 flex-1 truncate">{{ $navCategory->name[$navLocale] ?? $navCategory->name[config('ribbon.locales')[0]] ?? '' }}</span>
                @if ($navCounts[$navCategory->id] ?? null)
                    <span class="font-mono text-xs">{{ $navCounts[$navCategory->id] }}</span>
                @endif
            </a>
        @endforeach
    </div>
</div>

<x-panel.nav-item :href="route('seller.requests')" :active="request()->routeIs('seller.requests')" :label="__('sellers.nav.requests')" icon="document" :count="\App\Models\OfferRequest::unansweredCountFor($seller)" count-event="new-requests-count" />
<x-panel.nav-item :href="route('seller.analytics')" :active="request()->routeIs('seller.analytics')" :label="__('sellers.nav.analytics')" icon="chart" />

<x-panel.nav-item :href="route('seller.telegram')" :active="request()->routeIs('seller.telegram')" :label="__('sellers.bot.nav')" icon="chat" />

<x-panel.nav-group :label="__('sellers.nav.section_company')" />
<x-panel.nav-item :href="route('seller.profile')" :active="request()->routeIs('seller.profile')" :label="__('sellers.nav.profile')" icon="building" />

@if (Auth::user()->isOwnerOf($seller))
    <x-panel.nav-group :label="__('sellers.nav.section_team')" />
    <x-panel.nav-item :href="route('seller.employees')" :active="request()->routeIs('seller.employees')" :label="__('sellers.nav.employees')" icon="users" />
@endif
@endif
