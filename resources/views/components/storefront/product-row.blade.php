@props([
    'product',
    'showCategory' => false,
    'card' => false,
    // Heading tag of the product name in the list row (h4 under an h3 group).
    'heading' => 'h3',
])

@php
    $locale = app()->getLocale();
    $defaultLocale = config('ribbon.locales')[0];
    $name = $product->localizedName($locale);
    $vitrinPrice = $product->prices->firstWhere('is_vitrin', true);
    $coverImage = $product->images->first();
    $categoryName = $product->category?->name[$locale] ?? ($product->category?->name[$defaultLocale] ?? null);
    // Product detail page — .claude/docs/design/12, App\Livewire\Storefront\Products\Show.
    // Falls back to the default-locale slug (never the raw id) if this
    // locale's slug is somehow missing, so the link is still a real,
    // resolvable product URL rather than a dead one.
    $productSlug = $product->slug[$locale] ?? ($product->slug[$defaultLocale] ?? $product->id);
    $productUrl = route('storefront.products.show', ['productSlug' => $productSlug]);
    $displayName = $name !== '' ? $name : (string) $product->name;
    $brandName = ($product->brand && $product->brand->id !== 1) ? $product->brand->name : null;

    // Top filled specs, as extractable text — until the product detail
    // page exists, this card is the *only* place a buyer (or an AI answer
    // engine reading this listing) can see any spec value at all; the
    // filter sidebar only exposes spec *names*/options, not what a given
    // product itself has. Sourced entirely from parameterValues, which
    // both Home and Catalog\Show already eager-load
    // (parameterValues.categoryParameter, parameterValues.options.categoryParameterOption)
    // — no additional query from this component. Mirrors the same
    // text/number/select display rules as Product::localizedName(), capped
    // to 3 entries to keep the card compact; sorted by the category's own
    // admin-defined parameter order.
    $specEntries = $product->parameterValues
        ->filter(fn ($value) => $value->categoryParameter?->is_active)
        ->sortBy(fn ($value) => $value->categoryParameter->sort_order)
        ->map(function ($value) use ($locale, $defaultLocale) {
            $parameter = $value->categoryParameter;
            $paramName = $parameter->name[$locale] ?? ($parameter->name[$defaultLocale] ?? '');

            $display = match ($parameter->type) {
                'text' => (string) $value->value_text,
                'number' => $value->value_number !== null
                    ? ((string) ((float) $value->value_number + 0)).($parameter->unit ? ' '.$parameter->unit : '')
                    : '',
                'select_single', 'select_multiple' => $value->options
                    ->map(fn ($option) => $option->categoryParameterOption?->value[$locale] ?? ($option->categoryParameterOption?->value[$defaultLocale] ?? ''))
                    ->filter(fn ($label) => $label !== '')
                    ->implode(', '),
                default => '',
            };

            return ($paramName !== '' && $display !== '') ? ['label' => $paramName, 'value' => $display] : null;
        })
        ->filter()
        ->take($card ? 2 : 3);
    // Ribbons and labels without a photo get a drawing made from their own parameters.
    $ribbonPicture = \App\Support\ProductPicture::for($product);
    $imageUrl = $coverImage ? \Illuminate\Support\Facades\Storage::disk('public')->url($coverImage->path) : null;
@endphp

@if ($card)
    {{-- Home card (spec 23 section 4.4): picture left on phones, on top from sm up. --}}
    <li {{ $attributes->class(['relative flex gap-3 rounded-md border border-border bg-surface p-3 hover:border-accent-700 has-[h3_a:focus-visible]:outline-2 has-[h3_a:focus-visible]:outline-offset-2 has-[h3_a:focus-visible]:outline-cobalt-700 sm:flex-col sm:gap-0 sm:overflow-hidden sm:p-0']) }}>
        <div class="size-(--spacing-photo) shrink-0 overflow-hidden rounded-sm border border-border bg-surface-subtle sm:aspect-[4/3] sm:h-auto sm:w-full sm:rounded-none sm:border-0 sm:border-b">
            @if ($imageUrl)
                <img src="{{ $imageUrl }}" alt="{{ $displayName }}" width="296" height="222" loading="lazy" class="size-full object-contain p-1 sm:p-3">
            @elseif ($ribbonPicture)
                {!! $ribbonPicture->thumb() !!}
            @else
                <div class="flex size-full items-center justify-center text-text-muted">
                    <x-storefront.icon name="cube" class="size-10" />
                </div>
            @endif
        </div>

        <div class="flex min-w-0 flex-1 flex-col sm:p-3 xl:p-4">
            @if ($showCategory && $categoryName)
                <p class="text-xs text-text-muted">{{ $categoryName }}</p>
            @endif
            <h3 class="line-clamp-3 text-sm leading-snug font-semibold text-text-primary sm:min-h-[4.125rem] sm:text-base sm:leading-snug">
                <a href="{{ $productUrl }}" wire:navigate class="after:absolute after:inset-0 hover:text-accent-700 hover:underline">{{ $displayName }}</a>
            </h3>
            @if ($specEntries->isNotEmpty())
                <dl class="mt-2 flex flex-wrap gap-x-3 gap-y-0.5 font-mono text-xs text-text-primary tabular-nums">
                    @foreach ($specEntries as $entry)
                        <div class="flex gap-x-1.5">
                            <dt class="sr-only">{{ $entry['label'] }}</dt>
                            <dd>{{ $entry['value'] }}</dd>
                        </div>
                    @endforeach
                </dl>
            @endif

            <div class="mt-auto pt-3">
                @if ($product->seller)
                    <x-storefront.seller-line :seller="$product->seller" :brand="$brandName" />
                @endif
                <div class="mt-1 flex items-end justify-between gap-2">
                    <div class="min-w-0">
                        @if ($vitrinPrice)
                            <x-storefront.price-line :price="$vitrinPrice->price" :unit="$vitrinPrice->unit" :moq="$product->moqLabel()" class="flex-col gap-0 sm:text-xs xl:text-sm" />
                        @endif
                    </div>
                    <x-storefront.quick-add :product-id="$product->id" :name="$displayName" />
                </div>
            </div>
        </div>
    </li>
@else
@php $cols = 'lg:grid-cols-[6rem_minmax(0,1fr)_10rem_12rem_2.75rem]'; @endphp
<li class="relative border-b border-border last:border-b-0 hover:bg-surface-hover">
    <div class="grid grid-cols-[var(--spacing-photo)_minmax(0,1fr)] gap-x-3 px-4 py-3 md:grid-cols-[var(--spacing-photo-lg)_minmax(0,1fr)] md:gap-x-4 md:py-4 {{ $cols }} lg:items-center lg:gap-x-4">
        <div class="size-(--spacing-photo) overflow-hidden rounded-sm border border-border bg-surface-subtle md:size-(--spacing-photo-lg) lg:size-24">
            @if ($imageUrl)
                <img src="{{ $imageUrl }}" alt="{{ $displayName }}" width="96" height="96" loading="lazy" class="size-full object-contain p-1">
            @elseif ($ribbonPicture)
                {!! $ribbonPicture->thumb() !!}
            @else
                <div class="flex size-full items-center justify-center text-text-muted">
                    <x-storefront.icon name="cube" class="size-7" />
                </div>
            @endif
        </div>

        <div class="min-w-0 lg:contents">
            <div class="min-w-0 lg:col-start-2">
                @if ($showCategory && $categoryName)
                    <p class="text-xs text-text-muted">{{ $categoryName }}</p>
                @endif
                {{-- The font and tracking classes keep an h4 looking like the h3 base style. --}}
                <{{ $heading }} class="line-clamp-2 font-display text-base leading-snug font-semibold tracking-[-0.005em] text-pretty text-text-primary">
                    <a href="{{ $productUrl }}" wire:navigate class="after:absolute after:inset-0 hover:text-accent-700 hover:underline">{{ $displayName }}</a>
                </{{ $heading }}>
                @if ($brandName)
                    <p class="text-sm text-text-secondary">{{ $brandName }}</p>
                @endif
                @if ($specEntries->isNotEmpty())
                    <dl class="mt-1 flex flex-wrap gap-x-3 gap-y-0.5 font-mono text-xs text-text-primary tabular-nums md:text-[0.8125rem] lg:gap-x-4">
                        @foreach ($specEntries as $entry)
                            <div class="flex gap-x-1.5">
                                <dt class="sr-only text-text-muted lg:not-sr-only">{{ $entry['label'] }}</dt>
                                <dd>{{ $entry['value'] }}</dd>
                            </div>
                        @endforeach
                    </dl>
                @endif
            </div>

            @if ($product->seller)
                <x-storefront.seller-line :seller="$product->seller" :brand="$brandName" class="mt-1 lg:col-start-3 lg:mt-0" />
            @endif

            <div class="mt-2 flex items-end justify-between gap-2 lg:contents">
                <div class="min-w-0 lg:col-start-4">
                    @if ($vitrinPrice)
                        <x-storefront.price-line :price="$vitrinPrice->price" :unit="$vitrinPrice->unit" :moq="$product->moqLabel()" />
                    @endif
                </div>
                <x-storefront.quick-add :product-id="$product->id" :name="$displayName" class="lg:col-start-5" />
            </div>
        </div>
    </div>
</li>
@endif
