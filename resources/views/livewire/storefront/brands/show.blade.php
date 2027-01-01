{{-- A brand's public page: one centred reading column. --}}
<div class="mx-auto max-w-[42rem]">
    <nav aria-label="{{ __('storefront.catalog.breadcrumb_label') }}" class="no-scrollbar -mx-4 flex items-center gap-1.5 overflow-x-auto px-4 text-sm whitespace-nowrap md:mx-0 md:px-0">
        <a href="{{ route('storefront.home') }}" wire:navigate class="hit text-text-secondary hover:text-text-primary hover:underline">{{ __('storefront.catalog.breadcrumb_home') }}</a>
        <span class="text-text-muted" aria-hidden="true">/</span>
        <a href="{{ route('storefront.brands.index') }}" wire:navigate class="hit text-text-secondary hover:text-text-primary hover:underline">{{ __('storefront.brands.title') }}</a>
        <span class="text-text-muted" aria-hidden="true">/</span>
        <span class="font-medium text-text-primary" aria-current="page">{{ $brand->name }}</span>
    </nav>

    <article class="mt-3">
        <div class="flex items-start justify-between gap-4">
            <h1 class="min-w-0 text-xl font-semibold text-balance wrap-anywhere text-text-primary md:text-2xl">{{ $brand->name }}</h1>
            @if ($brand->logoUrl())
                <img src="{{ $brand->logoUrl() }}" alt="" width="128" height="64" class="h-10 w-20 shrink-0 rounded-sm border border-border bg-white object-contain md:h-16 md:w-32">
            @endif
        </div>

        <div class="mt-4 space-y-3 text-base wrap-anywhere text-text-primary">
            @foreach ($paragraphs as $paragraph)
                <p>{{ $paragraph }}</p>
            @endforeach
        </div>

        @if ($brand->websiteUrl() || $productsUrl)
            <div class="mt-6 flex flex-col items-center gap-2 border-t border-border pt-4 sm:flex-row sm:justify-between">
                @if ($brand->websiteUrl())
                    <x-button tag="a" href="{{ $brand->websiteUrl() }}" target="_blank" rel="nofollow noopener" class="min-h-11 max-w-full">
                        <span class="sr-only">{{ __('storefront.brands.official_site') }}:</span>
                        <span class="truncate">{{ $brand->websiteHost() }}</span>
                        <x-storefront.icon name="external-link" class="size-4 shrink-0" />
                    </x-button>
                @endif
                @if ($productsUrl)
                    <a href="{{ $productsUrl }}" wire:navigate class="inline-flex min-h-11 items-center gap-1.5 text-sm font-medium text-accent-700 hover:underline">
                        {{ __('storefront.brands.view_products') }}
                        <x-storefront.icon name="arrow-right" class="size-4" />
                    </a>
                @endif
            </div>
        @endif
    </article>
</div>
