{{-- Brands that have a public page: a symmetric grid of link cards. --}}
<div>
    <nav aria-label="{{ __('storefront.catalog.breadcrumb_label') }}" class="no-scrollbar -mx-4 flex items-center gap-1.5 overflow-x-auto px-4 text-sm whitespace-nowrap md:mx-0 md:px-0">
        <a href="{{ route('storefront.home') }}" wire:navigate class="hit text-text-secondary hover:text-text-primary hover:underline">{{ __('storefront.catalog.breadcrumb_home') }}</a>
        <span class="text-text-muted" aria-hidden="true">/</span>
        <span class="font-medium text-text-primary" aria-current="page">{{ __('storefront.brands.title') }}</span>
    </nav>

    <h1 class="mt-3 text-center text-xl font-semibold text-text-primary md:text-2xl">{{ __('storefront.brands.title') }}</h1>
    <p class="mx-auto mt-2 max-w-2xl text-center text-base text-text-secondary">{{ __('storefront.brands.intro') }}</p>

    <div class="mt-6 md:mt-8">
        @if ($brands->isEmpty())
            <div class="rounded-md border border-border-strong">
                <x-empty-state variant="empty" :title="__('storefront.brands.empty_title')" :description="__('storefront.brands.empty_body')" />
            </div>
        @else
            <ul class="grid gap-3 sm:grid-cols-2 md:gap-4 lg:grid-cols-3 xl:grid-cols-4">
                @foreach ($brands as $brand)
                    <li wire:key="brand-{{ $brand->id }}">
                        <a href="{{ $brand->pageUrl() }}" wire:navigate class="group flex h-full flex-col items-center gap-3 rounded-md border border-border bg-surface p-4 text-center hover:border-accent-700">
                            @if ($brand->logoUrl())
                                <img src="{{ $brand->logoUrl() }}" alt="" width="128" height="64" loading="lazy" class="h-16 w-32 rounded-sm bg-white object-contain">
                            @else
                                <span class="flex h-16 w-32 items-center justify-center rounded-sm bg-surface-band text-text-muted">
                                    <x-storefront.icon name="tag" class="size-6" />
                                </span>
                            @endif
                            <h2 class="text-base font-semibold wrap-anywhere text-text-primary group-hover:text-accent-700">{{ $brand->name }}</h2>
                            <p class="line-clamp-1 w-full text-sm wrap-anywhere text-text-secondary">{{ $brand->paragraphs(app()->getLocale())[0] ?? '' }}</p>
                        </a>
                    </li>
                @endforeach
            </ul>

            {{ $brands->links('pagination.storefront') }}
        @endif
    </div>
</div>
