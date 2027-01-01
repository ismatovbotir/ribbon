@props(['id', 'value' => '', 'placeholder' => null])

{{-- Header / mobile-row search. Plain GET form to /search, works without JS.
     One field: icon on the left, a small submit inside on the right (44px hit area). --}}
<form action="/search" method="GET" role="search" {{ $attributes->class(['relative']) }}>
    <label for="{{ $id }}" class="sr-only">{{ __('storefront.nav.search_submit') }}</label>
    <x-storefront.icon name="search" class="pointer-events-none absolute top-1/2 left-3.5 size-5 -translate-y-1/2 text-text-muted" />
    <input
        id="{{ $id }}"
        type="search"
        name="q"
        value="{{ $value }}"
        enterkeyhint="search"
        autocomplete="off"
        placeholder="{{ $placeholder ?? __('storefront.nav.search_placeholder') }}"
        class="block h-field w-full truncate rounded-md border border-border-input bg-surface-band pr-12 pl-11 text-field text-text-primary transition-colors placeholder:text-text-muted hover:border-accent-700 focus:border-accent-700 focus:bg-surface focus:outline-2 focus:outline-offset-0 focus:outline-focus-ring motion-reduce:transition-none"
    >
    <button type="submit" aria-label="{{ __('storefront.nav.search_submit') }}" title="{{ __('storefront.nav.search_submit') }}" class="group absolute top-1/2 right-0 flex size-11 -translate-y-1/2 items-center justify-center rounded-md focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-focus-ring">
        <span class="flex size-8 items-center justify-center rounded-sm bg-accent-700 text-white group-hover:bg-accent-800">
            <x-storefront.icon name="arrow-right" class="size-4" stroke="2" />
        </span>
    </button>
</form>
