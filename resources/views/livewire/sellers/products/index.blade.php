<div>
    {{-- Without a category: all products (search, sort, edit; no Create button).
         With one (from the side menu): that category, with its Create button. --}}
    @php
        $nameOf = fn ($item) => $item ? ($item->name[$locale] ?? $item->name[$fallbackLocale] ?? '—') : '—';
        $c = $category ? ($counts[$category->id] ?? ['total' => 0, 'pending' => 0, 'rejected' => 0, 'hidden' => 0]) : [
            'total' => $counts->sum('total'), 'pending' => $counts->sum('pending'), 'rejected' => $counts->sum('rejected'), 'hidden' => $counts->sum('hidden'),
        ];
        $locked = $category && ! $canList[$category->id];
        $addUrl = $category ? $category->sellerCreateUrl() : null;
    @endphp

    <x-page-header :title="$category ? $nameOf($category) : __('sellers.products.index.all_title')" :subtitle="$category ? __('sellers.products.index.category_subtitle') : __('sellers.products.index.all_subtitle')">
        @if ($category && ! $locked)
            <x-slot:actions>
                <x-button tag="a" href="{{ $addUrl }}" wire:navigate variant="primary">
                    <x-icon name="add" class="size-4" />
                    {{ __('sellers.products.index.add_button') }}
                </x-button>
            </x-slot:actions>
        @endif
    </x-page-header>

    @if ($missingArticle->isNotEmpty())
        <div class="mb-4">
            <x-alert variant="warning">
                <p class="font-medium">{{ __('sellers.products.article.missing_title') }}</p>
                <p class="mt-1">{{ __('sellers.products.article.missing_text') }}</p>
                <ul class="mt-2 list-disc space-y-1 pl-5">
                    @foreach ($missingArticle as $item)
                        <li wire:key="missing-article-{{ $item->id }}"><a href="{{ route('seller.products.edit', $item) }}" wire:navigate class="font-medium underline">{{ $item->name }}</a></li>
                    @endforeach
                </ul>
            </x-alert>
        </div>
    @endif

    @if ($missingRoll->isNotEmpty())
        <div class="mb-4">
            <x-alert variant="warning">
                <p class="font-medium">{{ __('sellers.products.roll_missing.title') }}</p>
                <p class="mt-1">{{ __('sellers.products.roll_missing.text') }}</p>
                <ul class="mt-2 list-disc space-y-1 pl-5">
                    @foreach ($missingRoll as $label)
                        <li wire:key="missing-roll-{{ $label->id }}"><a href="{{ route('seller.products.edit', $label) }}#pricing" wire:navigate class="font-medium underline">{{ $label->name }}</a></li>
                    @endforeach
                </ul>
            </x-alert>
        </div>
    @endif

    @if (session('status'))
        <x-alert variant="success">{{ session('status') }}</x-alert>
    @endif

    {{-- What needs the seller's attention. --}}
    <div class="mb-4 flex flex-wrap items-center gap-2" data-category="{{ $category?->id ?? 'all' }}" @if ($locked) data-locked @endif>
        <span class="font-mono text-xs text-text-muted tabular-nums">{{ trans_choice('sellers.products.index.count_label', $c['total'], ['count' => $c['total']]) }}</span>
        @if ($locked)
            <x-badge variant="muted"><x-icon name="lock" class="size-3.5" />{{ __('sellers.products.index.locked_badge') }}</x-badge>
        @elseif ($category && ! $category->requires_subscription)
            <x-badge variant="success">{{ __('sellers.products.index.free_badge') }}</x-badge>
        @endif
        @if ($c['rejected'])
            <x-badge variant="danger">{{ __('sellers.products.index.rejected_count', ['count' => $c['rejected']]) }}</x-badge>
        @endif
        @if ($c['pending'])
            <x-badge variant="info">{{ __('sellers.products.index.pending_count', ['count' => $c['pending']]) }}</x-badge>
        @endif
        @if ($c['hidden'])
            <x-badge variant="warning">{{ __('sellers.products.index.hidden_count', ['count' => $c['hidden']]) }}</x-badge>
        @endif
    </div>

    @if ($locked)
        <x-alert variant="warning">
            <p class="font-medium">{{ __('sellers.products.index.locked_title') }}</p>
            <p class="mt-0.5">{{ __('sellers.products.index.locked_body') }} <a href="{{ route('storefront.contact') }}" class="font-medium underline underline-offset-2 hover:no-underline">{{ __('sellers.sub.contact_link') }}</a></p>
        </x-alert>
    @endif

    <div class="mb-3 flex items-center gap-3">
        <div class="w-full max-w-xs">
            <x-input type="search" wire:model.live.debounce.400ms="search" :placeholder="__('sellers.products.index.search_placeholder')" :aria-label="__('sellers.products.index.search_placeholder')" class="h-9" />
        </div>
        @if ($search !== '')
            <button type="button" wire:click="$set('search', '')" class="text-xs text-text-secondary hover:text-text-primary">{{ __('sellers.products.index.search_clear') }}</button>
        @endif
    </div>

    @if ($products->isEmpty())
        <div class="flex flex-col items-start gap-3 border border-border-strong bg-surface px-4 py-6 sm:flex-row sm:items-center sm:justify-between">
            <p class="text-sm text-text-secondary">{{ $search !== '' ? __('sellers.products.index.search_empty') : ($category ? __('sellers.products.index.category_empty') : __('sellers.products.index.all_empty')) }}</p>
            @if ($category && ! $locked && $search === '')
                <x-button tag="a" href="{{ $addUrl }}" wire:navigate variant="primary" size="sm">
                    <x-icon name="add" class="size-4" />
                    {{ __('sellers.products.index.add_in_category', ['category' => $nameOf($category)]) }}
                </x-button>
            @endif
        </div>
    @else
        <div wire:loading.class="opacity-50" wire:target="search, sortBy">
<x-table >
                <x-slot:head>
                    <x-table.th :sortable="true" :sort="$sortField === 'name' ? $sortDirection : null" wire:click="sortBy('name')">{{ __('sellers.products.index.table.name') }}</x-table.th>
                    @unless ($category)
                        <x-table.th :tier="2">{{ __('sellers.products.index.table.category') }}</x-table.th>
                    @endunless
                    <x-table.th :sortable="true" :sort="$sortField === 'status' ? $sortDirection : null" wire:click="sortBy('status')">{{ __('sellers.products.index.table.status') }}</x-table.th>
                    <x-table.th align="right">{{ __('sellers.products.index.table.vitrin_price') }}</x-table.th>
                    <x-table.th :tier="3">{{ __('sellers.products.index.table.brand') }}</x-table.th>
                    <x-table.th :tier="3" :sortable="true" :sort="$sortField === 'created_at' ? $sortDirection : null" wire:click="sortBy('created_at')">{{ __('sellers.products.index.table.created') }}</x-table.th>
                    <x-table.th><span class="sr-only">{{ __('sellers.products.index.table.actions') }}</span></x-table.th>
                </x-slot:head>

                <tbody role="rowgroup" class="block divide-y divide-border md:table-row-group">
                    @foreach ($products as $product)
                        @php $vitrinPrice = $product->prices->first(); @endphp
                        <x-table.row wire:key="product-{{ $product->id }}">
                            <x-table.cell role="primary">
                                <a href="{{ route('seller.products.edit', $product) }}" wire:navigate class="line-clamp-2 after:absolute after:inset-0 hover:text-accent-700 hover:underline md:line-clamp-none">{{ $product->name ?: $nameOf($product->category) }}</a>
                            </x-table.cell>
                            <x-table.cell role="status">
                                <x-status-badge :status="$product->status">{{ __('sellers.status.'.$product->status) }}</x-status-badge>
                                @if ($hiddenIds->has($product->id))
                                    <x-badge variant="warning" class="ml-1">{{ __('sellers.sub.hidden_badge') }}</x-badge>
                                @endif
                            </x-table.cell>
                            <x-table.cell role="meta" :label="__('sellers.products.index.table.vitrin_price')" align="right">
                                @if ($vitrinPrice)
                                    <span class="font-mono tabular-nums">{{ number_format((float) $vitrinPrice->price) }} UZS</span>
                                    <span class="text-xs text-text-muted">/ {{ __('sellers.products.unit.'.$vitrinPrice->unit) }}</span>
                                @else
                                    <span class="text-xs text-text-muted">{{ __('sellers.products.index.no_vitrin_price') }}</span>
                                @endif
                            </x-table.cell>
                            <x-table.cell role="meta" :tier="3">{{ $product->brand->name }}</x-table.cell>
                            <x-table.cell role="meta" :tier="3" class="font-mono text-xs">{{ $product->created_at->format('d M Y') }}</x-table.cell>
                            <x-table.cell role="actions">
                                <x-menu :title="$product->name ?: $nameOf($product->category)" :label="__('sellers.products.index.table.actions')">
                                    <x-menu.item icon="view" :href="route('seller.products.edit', $product)" wire:navigate>{{ __('sellers.products.index.view_action') }}</x-menu.item>
                                </x-menu>
                            </x-table.cell>
                        </x-table.row>
                    @endforeach
                </tbody>

                @if ($products->hasPages())
                    <x-slot:footer>{{ $products->links('pagination.admin') }}</x-slot:footer>
                @endif
            </x-table>
        </div>
    @endif
</div>
