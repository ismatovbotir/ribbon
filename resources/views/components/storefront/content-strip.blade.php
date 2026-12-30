@props(['links', 'forSellersUrl', 'forSellersActive' => false, 'mega' => null, 'catalogActive' => false])

{{-- Secondary, non-sticky content menu (spec 19 3.3 + spec 20 10.3). lg+ only.
     Icon first; 'iconOnly' links (home, contact) keep their word for screen readers, crawlers and the tooltip. --}}
<nav aria-label="{{ __('storefront.nav.main_label') }}" class="relative z-(--z-dropdown) hidden border-b border-border bg-surface-band lg:block">
    <div class="no-scrollbar mx-auto flex max-w-7xl items-center justify-center-safe gap-1 overflow-x-auto px-6">
        @foreach ($links as $l)
            @php($iconOnly = $l['iconOnly'] ?? false)
            {{-- For sellers sits just before Contact. --}}
            @if (($l['key'] ?? null) === 'contact')
            <a
                href="{{ $forSellersUrl }}"
                wire:navigate
                @if ($forSellersActive) aria-current="page" @endif
                class="mx-2 inline-flex h-9 shrink-0 items-center gap-1.5 rounded-sm border border-accent-700 bg-surface px-3 text-sm font-semibold whitespace-nowrap text-accent-700 hover:bg-accent-50"
            ><x-storefront.icon name="store" class="size-5" />{{ __('storefront.nav.for_sellers') }}</a>
            @endif
            <a
                href="{{ $l['url'] }}"
                wire:navigate
                @if ($iconOnly) title="{{ $l['label'] }}" @endif
                @if ($l['active']) aria-current="page" @endif
                class="inline-flex h-11 shrink-0 items-center gap-1.5 border-b-2 px-3 text-sm font-medium whitespace-nowrap {{ $l['active'] ? 'border-accent-700 font-semibold text-accent-800' : 'border-transparent text-text-secondary hover:border-border-strong hover:text-text-primary' }}"
            >
                <x-storefront.icon :name="$l['icon']" class="size-5 shrink-0" />
                <span @class(['sr-only' => $iconOnly])>{{ $l['label'] }}</span>
            </a>
            {{-- Catalog mega menu, right after Home. This strip is its positioning parent (`relative` above);
                 the scrolling row below doesn't clip it, because the strip is outside that row. --}}
            @if ($loop->first && $mega)
                <x-storefront.mega-panel :mega="$mega" :catalog-active="$catalogActive" class="mx-2" />
            @endif
        @endforeach
    </div>
</nav>
