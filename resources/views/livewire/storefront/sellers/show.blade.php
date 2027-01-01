{{-- A company's public page. Centred column: facts and contact first, then what it offers. --}}
<div class="mx-auto max-w-5xl">
    <nav aria-label="{{ __('storefront.catalog.breadcrumb_label') }}" class="no-scrollbar -mx-4 mb-3 flex items-center gap-1.5 overflow-x-auto px-4 text-sm whitespace-nowrap md:mx-0 md:px-0">
        <a href="{{ route('storefront.home') }}" wire:navigate class="hit text-text-secondary hover:text-text-primary hover:underline">{{ __('storefront.catalog.breadcrumb_home') }}</a>
        <span class="text-text-muted" aria-hidden="true">/</span>
        <a href="{{ route('storefront.sellers.index') }}" wire:navigate class="hit text-text-secondary hover:text-text-primary hover:underline">{{ __('storefront.sellers_list.title') }}</a>
        <span class="text-text-muted" aria-hidden="true">/</span>
        <span class="font-medium text-text-primary" aria-current="page">{{ $seller->name }}</span>
    </nav>

    <header class="rounded-md border border-border-strong bg-surface p-4 md:p-6">
        <div class="flex flex-col gap-4 md:flex-row md:items-start">
            @if ($seller->logo_path)
                <img src="{{ asset('storage/'.$seller->logo_path) }}" alt="{{ $seller->name }}" width="96" height="96" class="size-20 shrink-0 rounded-sm border border-border bg-white object-contain md:size-24">
            @endif

            <div class="min-w-0 flex-1">
                <h1 class="text-xl font-semibold text-balance text-text-primary md:text-2xl">{{ $seller->name }}</h1>
                <p class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-text-secondary">
                    <span class="inline-flex items-center gap-1.5"><x-storefront.verified :labelled="true" /></span>
                    @if ($place)
                        <span>{{ $place }}</span>
                    @endif
                    @if ($sinceYear)
                        <span>{{ __('storefront.seller_page.on_ribbon_since', ['year' => $sinceYear]) }}</span>
                    @endif
                </p>
            </div>

            @if ($seller->phone)
                <div class="w-full shrink-0 md:w-56">
                    @if ($revealedPhone)
                        <x-button tag="a" variant="secondary" href="tel:{{ $revealedPhone }}" class="w-full font-mono" aria-live="polite">{{ $revealedPhone }}</x-button>
                    @else
                        <x-button variant="secondary" wire:click="revealPhone" wire:loading.attr="disabled" wire:target="revealPhone" class="w-full">{{ __('storefront.product_detail.show_phone') }}</x-button>
                    @endif
                    @error('phone')
                        <p class="mt-1 text-xs text-danger-700" role="alert">{{ $message }}</p>
                    @enderror
                </div>
            @endif
        </div>

        @if ($seller->about)
            <div class="mt-5 border-t border-border pt-4">
                <h2 class="text-sm font-semibold text-text-primary">{{ __('storefront.seller_page.about') }}</h2>
                <p class="mt-1.5 max-w-prose text-sm break-words whitespace-pre-line text-text-primary">{{ $seller->about }}</p>
            </div>
        @endif

        <dl class="mt-5 grid gap-x-6 border-t border-border text-sm md:grid-cols-2">
            @if ($place || $seller->map_url)
                <div class="grid grid-cols-[2fr_3fr] gap-3 border-b border-border py-3">
                    <dt class="text-text-secondary">{{ __('storefront.seller.location') }}</dt>
                    <dd class="text-text-primary">
                        {{ $place }}
                        @if ($seller->map_url)
                            <a href="{{ $seller->map_url }}" target="_blank" rel="noopener nofollow" class="block text-accent-700 hover:underline">{{ __('sellers.map_open') }}</a>
                        @endif
                    </dd>
                </div>
            @endif
            @if ($seller->is_vat_payer !== null)
                <div class="grid grid-cols-[2fr_3fr] gap-3 border-b border-border py-3">
                    <dt class="text-text-secondary">{{ __('storefront.seller.vat_payer') }}</dt>
                    <dd class="text-text-primary">{{ $seller->is_vat_payer ? __('storefront.seller.vat_payer_yes') : __('storefront.seller.vat_payer_no') }}</dd>
                </div>
            @endif
            @if (! empty($seller->payment_methods))
                <div class="grid grid-cols-[2fr_3fr] gap-3 border-b border-border py-3">
                    <dt class="text-text-secondary">{{ __('storefront.seller.payment_methods') }}</dt>
                    <dd class="text-text-primary">{{ collect($seller->payment_methods)->map(fn ($method) => __('storefront.seller.payment_method.'.$method))->implode(', ') }}</dd>
                </div>
            @endif
            @if ($seller->warranty_info)
                <div class="grid grid-cols-[2fr_3fr] gap-3 border-b border-border py-3">
                    <dt class="text-text-secondary">{{ __('storefront.seller.warranty') }}</dt>
                    <dd class="break-words whitespace-pre-line text-text-primary">{{ $seller->warranty_info }}</dd>
                </div>
            @endif
        </dl>
    </header>

    <section class="mt-8 md:mt-12" aria-labelledby="seller-products-heading">
        <h2 id="seller-products-heading" class="text-lg font-semibold text-text-primary md:text-xl">
            {{ __('storefront.seller_page.products') }}
            <span class="ml-1 text-sm font-normal text-text-muted tabular-nums">{{ $productsCount }}</span>
        </h2>

        @forelse ($groups as $group)
            <div class="mt-5">
                <h3 class="mb-2 text-base font-semibold text-text-primary">{{ $group['name'] }}</h3>
                <div class="overflow-hidden rounded-md border border-border-strong bg-surface">
                    <x-storefront.product-list-header />
                    <ul aria-label="{{ $group['name'] }}">
                        @foreach ($group['products'] as $product)
                            <x-storefront.product-row :product="$product" :show-category="false" heading="h4" wire:key="seller-product-{{ $product->id }}" />
                        @endforeach
                    </ul>
                </div>
            </div>
        @empty
            <div class="mt-4 rounded-md border border-border-strong"><x-empty-state variant="empty" :title="__('storefront.seller_page.no_products')" /></div>
        @endforelse
    </section>
</div>
