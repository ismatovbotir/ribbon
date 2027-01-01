{{-- The public list of selling companies: a short call to sellers, then a sortable table (stacked rows below md). --}}
@php
    $sortOptions = ['products-desc', 'products-asc', 'name-asc', 'name-desc', 'region-asc', 'region-desc'];
    $columns = ['name' => 'col_name', 'region' => 'col_region', 'categories' => 'col_categories', 'products' => 'col_products'];
    $th = 'border-b border-border-strong px-4 text-xs font-semibold text-text-secondary';
@endphp
<div>
    <nav aria-label="{{ __('storefront.catalog.breadcrumb_label') }}" class="no-scrollbar -mx-4 flex items-center gap-1.5 overflow-x-auto px-4 text-sm whitespace-nowrap md:mx-0 md:px-0">
        <a href="{{ route('storefront.home') }}" wire:navigate class="hit text-text-secondary hover:text-text-primary hover:underline">{{ __('storefront.catalog.breadcrumb_home') }}</a>
        <span class="text-text-muted" aria-hidden="true">/</span>
        <span class="font-medium text-text-primary" aria-current="page">{{ __('storefront.sellers_list.title') }}</span>
    </nav>

    <h1 class="mt-3 text-xl font-semibold text-text-primary md:text-2xl">{{ __('storefront.sellers_list.title') }}</h1>
    <p class="mt-2 max-w-2xl text-base text-text-secondary">{{ __('storefront.sellers_list.intro') }}</p>

    <section aria-labelledby="sell-on-ribbon-heading" class="mt-6 flex flex-col gap-3 rounded-md border border-border bg-surface-band p-4 md:flex-row md:items-center md:justify-between md:gap-6 md:px-5">
        <div>
            <h2 id="sell-on-ribbon-heading" class="text-lg font-semibold text-text-primary">{{ __('storefront.sellers_list.sell_heading') }}</h2>
            <p class="mt-1 text-sm text-text-secondary">{{ __('storefront.sellers_list.sell_body') }}</p>
            @if ($forSellersPublished)
                <a href="{{ route('storefront.pages.for-sellers') }}" wire:navigate class="inline-flex min-h-11 items-center text-sm text-accent-700 hover:underline md:min-h-8">{{ __('storefront.sellers_list.sell_about') }}</a>
            @endif
        </div>
        <div class="grid shrink-0 gap-2 sm:grid-cols-2">
            <x-button tag="a" href="{{ route('sellers.register') }}" wire:navigate>{{ __('storefront.nav.become_seller') }}</x-button>
            <x-button tag="a" href="{{ route('login') }}" wire:navigate>{{ __('storefront.nav.seller_login') }}</x-button>
        </div>
    </section>

    <div class="mt-6 md:mt-8">
        @if ($rows->isEmpty())
            <div class="rounded-md border border-border-strong">
                <x-empty-state variant="empty" :title="__('storefront.sellers_list.empty_title')" :description="__('storefront.sellers_list.empty_body')" />
            </div>
        @else
            {{-- Phones have no column headers: the same orders as a select. --}}
            <div class="mb-3 flex items-center gap-2 md:hidden">
                <label for="seller-sort" class="shrink-0 text-sm text-text-secondary">{{ __('storefront.sellers_list.sort_label') }}</label>
                <x-select id="seller-sort" wire:change="sortTo($event.target.value)" wire:key="seller-sort-{{ $sortColumn }}-{{ $sortDirection }}">
                    @foreach ($sortOptions as $option)
                        <option value="{{ $option }}" @selected($option === $sortColumn.'-'.$sortDirection)>{{ __('storefront.sellers_list.sort_'.str_replace('-', '_', $option)) }}</option>
                    @endforeach
                </x-select>
            </div>

            {{-- Explicit roles: the stacked phone layout changes `display`, which would otherwise drop table semantics. --}}
            <div id="list" class="overflow-hidden rounded-md border border-border-strong bg-surface">
                <table role="table" class="w-full border-collapse text-sm max-md:block">
                    <caption class="sr-only">{{ __('storefront.sellers_list.list_heading') }}</caption>
                    <thead role="rowgroup" class="max-md:hidden">
                        <tr role="row" class="bg-surface-band">
                            @foreach ($columns as $column => $label)
                                @php $active = $column === $sortColumn; @endphp
                                <th
                                    role="columnheader"
                                    scope="col"
                                    @if ($active) aria-sort="{{ $sortDirection === 'asc' ? 'ascending' : 'descending' }}" @endif
                                    class="{{ $th }} {{ $column === 'products' ? 'w-40 text-right' : 'text-left' }} {{ $column === 'name' ? 'w-1/3' : '' }}"
                                >
                                    @if ($column === 'categories')
                                        {{ __('storefront.sellers_list.'.$label) }}
                                    @else
                                        <button type="button" wire:click="sortBy('{{ $column }}')" class="inline-flex min-h-11 items-center gap-1.5 hover:text-accent-700 {{ $active ? 'text-accent-800' : '' }}">
                                            {{ __('storefront.sellers_list.'.$label) }}
                                            <x-storefront.icon :name="$active ? 'sort-'.$sortDirection : 'sort'" class="size-4 shrink-0 {{ $active ? '' : 'text-text-muted' }}" />
                                            @if ($active)
                                                <span class="sr-only">{{ __('storefront.sellers_list.sorted_'.$sortDirection) }}</span>
                                            @endif
                                        </button>
                                    @endif
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody role="rowgroup" class="max-md:block">
                        @foreach ($rows as $row)
                            <tr role="row" wire:key="seller-{{ $row['id'] }}" class="border-b border-border last:border-b-0 max-md:block max-md:p-4">
                                <th role="rowheader" scope="row" class="text-left font-normal max-md:block md:px-4 md:py-3">
                                    <a href="{{ $row['url'] }}" wire:navigate class="group flex min-h-11 items-center gap-3">
                                        @if ($row['logo'])
                                            <img src="{{ $row['logo'] }}" alt="" width="40" height="40" loading="lazy" class="size-10 shrink-0 rounded-sm border border-border bg-white object-contain">
                                        @else
                                            <span class="flex size-10 shrink-0 items-center justify-center rounded-sm border border-border bg-surface-band text-text-muted">
                                                <x-storefront.icon name="store" class="size-5" />
                                            </span>
                                        @endif
                                        <span class="min-w-0 font-semibold wrap-anywhere text-text-primary group-hover:text-accent-700 group-hover:underline">{{ $row['name'] }}</span>
                                        <x-storefront.verified />
                                    </a>
                                </th>
                                <td role="cell" class="text-text-secondary max-md:mt-1 max-md:block md:px-4 md:py-3">{{ $row['place'] }}</td>
                                <td role="cell" class="text-text-secondary max-md:mt-1 max-md:block md:px-4 md:py-3">{{ $row['categories'] }}</td>
                                <td role="cell" class="max-md:mt-1 max-md:block md:px-4 md:py-3 md:text-right">
                                    <a href="{{ $row['url'] }}" wire:navigate class="inline-flex min-h-11 items-center gap-1.5 font-medium whitespace-nowrap text-accent-700 tabular-nums hover:underline">
                                        {{ trans_choice('storefront.home.tile_count', $row['productsCount'], ['count' => $row['productsCount']]) }}
                                        <span class="sr-only">, {{ $row['name'] }}</span>
                                        <x-storefront.icon name="arrow-right" class="size-4" />
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{ $sellers->links('pagination.storefront') }}
        @endif
    </div>
</div>
