@php
    $locale = app()->getLocale();
    $fallbackLocale = config('ribbon.locales')[0];
    $category = $product->category;
    $categoryName = $category->name[$locale] ?? $category->name[$fallbackLocale] ?? '';
    $statusVariant = match ($product->status) {
        'approved' => 'success',
        'pending' => 'warning',
        'rejected' => 'danger',
        'suspended' => 'muted',
        default => 'muted',
    };
@endphp

<div>
    <x-page-header :title="$product->name ?: $categoryName" :subtitle="__('sellers.products.edit.subtitle')">
        <x-slot:actions>
            <x-badge :variant="$statusVariant" dot>{{ __('sellers.status.'.$product->status) }}</x-badge>
            <x-button tag="a" href="{{ $product->category->sellerProductsUrl() }}" wire:navigate variant="ghost">
                ← {{ __('sellers.nav.products') }}
            </x-button>
        </x-slot:actions>
    </x-page-header>

    @if (session('status'))
        <div class="mb-6 rounded-md border border-success-200 bg-success-50 p-3 text-sm text-success-700">
            {{ session('status') }}
        </div>
    @endif

    @if ($product->status === 'pending')
        <div class="mb-6 rounded-md border border-warning-200 bg-warning-50 p-3 text-sm text-warning-700">
            {{ __('sellers.products.edit.pending_notice') }}
        </div>
    @elseif ($product->status === 'rejected' && $product->rejection_reason)
        <div class="mb-6 rounded-md border border-danger-200 bg-danger-50 p-3 text-sm text-danger-700">
            {{ __('sellers.products.edit.rejected_notice', ['reason' => $product->rejection_reason]) }}
        </div>
    @elseif ($product->status === 'suspended')
        <div class="mb-6 rounded-md border border-border-strong bg-surface-subtle p-3 text-sm text-text-secondary">
            {{ __('sellers.products.edit.suspended_notice') }}
        </div>
    @endif

    {{--
        The parts of a product are tabs. Each part has its own Save, so
        switching tabs never loses another part's saved data. The open tab is
        kept in the address (#pricing), so a reload or a shared link opens it.
    --}}
    <div
        x-data="{
            tabs: @js($this->hidesImages ? ['specifications', 'pricing', 'details', 'seo', 'integration'] : ['specifications', 'pricing', 'images', 'details', 'seo', 'integration']),
            tab: 'specifications',
            init() {
                const fromHash = window.location.hash.slice(1);
                if (this.tabs.includes(fromHash)) this.tab = fromHash;
            },
            open(name, focus = false) {
                this.tab = name;
                history.replaceState(null, '', '#' + name);
                if (focus) this.$nextTick(() => this.$refs['tab-' + name].focus());
            },
            step(by) {
                this.open(this.tabs[(this.tabs.indexOf(this.tab) + by + this.tabs.length) % this.tabs.length], true);
            },
        }"
    >
        <div role="tablist" aria-label="{{ __('sellers.products.edit.tabs_label') }}" class="mb-6 flex snap-x overflow-x-auto border-b border-border-strong"
            x-on:keydown.right.prevent="step(1)" x-on:keydown.left.prevent="step(-1)">
            @foreach ([
                'specifications' => __('sellers.products.edit.section_specifications'),
                'pricing' => __('sellers.products.edit.section_pricing'),
                ...($this->hidesImages ? [] : ['images' => __('sellers.products.images.section_title')]),
                'details' => __('sellers.products.edit.section_details'),
                'seo' => __('sellers.products.seo.title'),
                'integration' => __('sellers.products.integration.title'),
            ] as $tabKey => $tabLabel)
                <button type="button" role="tab" id="product-tab-{{ $tabKey }}" aria-controls="product-panel-{{ $tabKey }}" x-ref="tab-{{ $tabKey }}"
                    x-on:click="open('{{ $tabKey }}')"
                    x-bind:aria-selected="tab === '{{ $tabKey }}' ? 'true' : 'false'"
                    x-bind:tabindex="tab === '{{ $tabKey }}' ? 0 : -1"
                    aria-selected="{{ $tabKey === 'specifications' ? 'true' : 'false' }}"
                    class="flex h-11 shrink-0 snap-start items-center gap-2 border-b-[3px] border-transparent px-4 text-sm font-medium whitespace-nowrap text-text-secondary hover:text-text-primary aria-selected:border-accent-700 aria-selected:text-accent-700">
                    {{ $tabLabel }}
                    @if ($tabKey === 'images')
                        <span class="font-mono text-xs">{{ $this->images->count() }}</span>
                    @endif
                </button>
            @endforeach
        </div>

        {{-- 1. What the product is: category, brand, then the category's fields --}}
        <div role="tabpanel" id="product-panel-specifications" aria-labelledby="product-tab-specifications" tabindex="0" x-show="tab === 'specifications'" class="rounded-md border border-border bg-surface-raised">
            <div class="border-b border-border bg-surface-subtle px-5 py-3">
                <h2 class="text-lg font-semibold text-text-primary">{{ __('sellers.products.edit.section_specifications') }}</h2>
            </div>
            <form wire:submit="saveSpecifications" class="p-5">
                <div @class(['mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2', 'lg:grid-cols-3' => $product->category->requires_article || $product->category->asksModel()])>
                <div>
                    <p class="mb-1 block text-sm font-medium text-text-primary">{{ __('sellers.products.edit.category_label') }}</p>
                    <p class="flex h-9 items-center rounded-sm border border-border bg-surface-sunken px-3 text-base text-text-secondary">
                        {{ $categoryName }}
                    </p>
                    <p class="mt-1 text-xs text-text-muted">{{ __('sellers.products.edit.category_locked_caption') }}</p>
                </div>

                <div>
                    <label for="field-brandId" class="mb-1 block text-sm font-medium text-text-primary">
                        {{ __('sellers.products.edit.brand_label') }} <span class="text-danger-600">*</span>
                    </label>
                    <x-select id="field-brandId" wire:model="brandId" :error="$errors->has('brandId')">
                        @foreach ($this->brands as $brand)
                            <option value="{{ $brand->id }}">{{ $brand->name === \App\Models\Brand::NO_BRAND ? __('sellers.products.no_brand') : ($brand->seller_id ? __('sellers.brand.own_option', ['name' => $brand->name]) : $brand->name) }}</option>
                        @endforeach
                    </x-select>
                    @error('brandId')
                        <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                    @enderror
                </div>

                @if ($product->category->asksModel())
                    <div>
                        <label for="field-model" class="mb-1 block text-sm font-medium text-text-primary">
                            {{ __('sellers.products.model.label') }} @if ($product->category->requires_model)<span class="text-danger-600">*</span>@endif
                        </label>
                        <x-input id="field-model" type="text" maxlength="80" wire:model.blur="model" class="font-mono" placeholder="{{ __('sellers.products.model.placeholder') }}" :error="$errors->has('model')" aria-describedby="field-model-hint" />
                        <p id="field-model-hint" class="mt-1 text-xs text-text-muted">{{ __('sellers.products.model.hint') }}</p>
                        @error('model')
                            <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                        @enderror
                    </div>
                @endif

                @if ($product->category->requires_article)
                    <div>
                        <label for="field-article" class="mb-1 block text-sm font-medium text-text-primary">
                            {{ __('sellers.products.article.label') }} <span class="text-danger-600">*</span>
                        </label>
                        <x-input id="field-article" type="text" maxlength="60" wire:model.blur="article" class="font-mono" :error="$errors->has('article')" aria-describedby="field-article-hint" />
                        <p id="field-article-hint" class="mt-1 text-xs text-text-muted">{{ __('sellers.products.article.hint') }}</p>
                        @error('article')
                            <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                        @enderror
                    </div>
                @endif

                </div>

                @if ($category->parameters->isEmpty())
                    <p class="text-sm text-text-secondary">{{ __('sellers.products.no_parameters') }}</p>
                @else
                    @include('livewire.sellers.products.partials.specifications', ['category' => $category, 'keyPrefix' => 'edit'])

                    @if ($category->asks_description)
                        <div class="mt-5">
                            <label for="field-description" class="mb-1 block text-sm font-medium text-text-primary">{{ __('sellers.products.description.label') }}</label>
                            <x-textarea id="field-description" rows="4" maxlength="{{ \App\Models\Product::DESCRIPTION_MAX }}" wire:model.blur="description" placeholder="{{ __('sellers.products.description.placeholder') }}" :error="$errors->has('description')" aria-describedby="field-description-hint" />
                            <p id="field-description-hint" class="mt-1 text-xs text-text-muted">{{ __('sellers.products.description.hint', ['max' => \App\Models\Product::DESCRIPTION_MAX]) }}</p>
                            @error('description')
                                <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                            @enderror
                        </div>
                    @endif

                    <div class="mt-4 flex justify-end">
                        <x-button type="submit" variant="secondary" size="sm" wire:loading.attr="disabled" wire:target="saveSpecifications">
                            {{ __('sellers.products.edit.save_specifications') }}
                        </x-button>
                    </div>
                @endif
            </form>
        </div>

        {{-- 2. Pricing and minimum order --}}
        <div role="tabpanel" id="product-panel-pricing" aria-labelledby="product-tab-pricing" tabindex="0" x-show="tab === 'pricing'" x-cloak class="rounded-md border border-border bg-surface-raised">
            <div class="border-b border-border bg-surface-subtle px-5 py-3">
                <h2 class="text-lg font-semibold text-text-primary">{{ __('sellers.products.edit.section_pricing') }}</h2>
            </div>

            <div class="p-5">
                <p class="mb-4 text-sm text-text-secondary">
                    {{ __('sellers.products.edit.pricing.buyers_see') }}
                    @if ($this->vitrinPrice)
                        <span class="font-semibold text-text-primary">
                            {{ number_format((float) $this->vitrinPrice->price) }} UZS / {{ __('sellers.products.unit.'.$this->vitrinPrice->unit) }}
                        </span>
                    @else
                        <span class="font-semibold text-text-primary">—</span>
                    @endif
                </p>

                @if ($this->rollLocked && ! isset($this->pricesByUnit['roll']))
                    <div class="mb-4">
                        <x-alert variant="warning">
                            {{ __('sellers.products.roll_missing.one') }}
                            <button type="button" wire:click="startEnable('roll')" class="ml-1 font-medium underline">{{ __('sellers.products.roll_missing.add') }}</button>
                        </x-alert>
                    </div>
                @endif

                {{-- One row per unit: pcs always, pack and box when the seller adds them. --}}
                <div class="overflow-x-auto rounded-sm border border-border">
                    <table class="w-full min-w-[40rem] text-sm">
                        <thead class="bg-surface-subtle text-left text-xs font-semibold text-text-secondary">
                            <tr>
                                <th scope="col" class="px-4 py-2.5">{{ __('sellers.products.edit.pricing.col_unit') }}</th>
                                <th scope="col" class="px-4 py-2.5">{{ __('sellers.products.edit.pricing.col_qty') }}</th>
                                <th scope="col" class="px-4 py-2.5">{{ __('sellers.products.edit.pricing.col_price') }}</th>
                                <th scope="col" class="px-4 py-2.5">{{ __('sellers.products.edit.pricing.col_storefront') }}</th>
                                <th scope="col" class="px-4 py-2.5 text-right"><span class="sr-only">{{ __('sellers.products.edit.pricing.col_actions') }}</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            {{-- A unit the category no longer offers stays listed while the product still has its price row. --}}
                            @foreach (\App\Models\Category::ALL_UNITS as $unit)
                                @php($row = $this->pricesByUnit[$unit] ?? null)
                                @continue(! $row && $unit !== 'pcs' && ! in_array($unit, $product->category->extraUnits(), true))
                                @php($unitName = $unit === 'pcs' ? $product->category->pcsUnitName() : __('sellers.products.unit.'.$unit))

                                @if ($row)
                                    <tr wire:key="price-row-{{ $unit }}-enabled" class="align-top">
                                        <th scope="row" class="px-4 py-3 text-left text-base font-semibold text-text-primary">{{ $unitName }}</th>
                                        <td class="px-4 py-3">
                                            @if ($unit === 'pcs')
                                                <span class="font-mono text-text-secondary">1</span>
                                            @elseif ($unit === 'roll' && $this->rollLocked)
                                                <span class="font-mono text-text-secondary">{{ number_format($row->qty_in_pcs, 0, '', ' ') }}</span>
                                                <p class="mt-1 text-xs text-text-muted">{{ __('sellers.products.create.roll_fixed') }}</p>
                                            @else
                                                <x-input id="qty-{{ $unit }}" type="number" min="1" step="1" wire:model.blur="priceForm.{{ $unit }}.qty_in_pcs" class="h-9 w-24 text-right" :error="$errors->has('priceForm.'.$unit.'.qty_in_pcs')" aria-label="{{ __('sellers.products.edit.pricing.col_qty') }}: {{ $unitName }}" />
                                                @error('priceForm.'.$unit.'.qty_in_pcs')
                                                    <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                                                @enderror
                                            @endif
                                        </td>
                                        <td class="px-4 py-3">
                                            <x-input id="price-{{ $unit }}" type="number" min="0" step="0.01" wire:model.blur="priceForm.{{ $unit }}.price" class="h-9 w-36 text-right" :error="$errors->has('priceForm.'.$unit.'.price')" aria-label="{{ __('sellers.products.edit.pricing.col_price') }}: {{ $unitName }}" />
                                            @error('priceForm.'.$unit.'.price')
                                                <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                                            @enderror
                                            @if ($unit === 'pcs' && (float) $row->price <= 0)
                                                <p class="mt-1 text-xs text-warning-700">{{ __('sellers.products.edit.pricing.set_price_warning') }}</p>
                                            @endif
                                        </td>
                                        <td class="px-4 py-3">
                                            @if ($row->is_vitrin)
                                                <x-badge variant="info" dot>{{ __('sellers.products.edit.pricing.vitrin_badge') }}</x-badge>
                                            @elseif ((float) $row->price > 0)
                                                <button type="button" wire:click="setVitrin('{{ $unit }}')" class="min-h-9 text-accent-700 hover:underline">{{ __('sellers.products.edit.pricing.set_vitrin') }}</button>
                                            @else
                                                <span class="cursor-not-allowed text-text-disabled" title="{{ __('sellers.products.edit.pricing.set_vitrin_disabled_caption') }}">{{ __('sellers.products.edit.pricing.set_vitrin') }}</span>
                                            @endif
                                        </td>
                                        <td class="px-4 py-3 text-right">
                                            @if ($unit !== 'pcs' && ! ($unit === 'roll' && $this->rollLocked))
                                                @if ($row->is_vitrin)
                                                    <span class="cursor-not-allowed text-text-disabled" title="{{ __('sellers.products.edit.pricing.remove_disabled_caption') }}">{{ __('sellers.products.edit.pricing.remove') }}</span>
                                                @else
                                                    <button type="button" wire:click="confirmRemove('{{ $unit }}')" class="min-h-9 text-danger-600 hover:underline">{{ __('sellers.products.edit.pricing.remove') }}</button>
                                                @endif
                                            @endif
                                        </td>
                                    </tr>
                                @elseif ($addingUnit[$unit] ?? false)
                                    <tr wire:key="price-row-{{ $unit }}-adding" class="bg-accent-50/40 align-top">
                                        <th scope="row" class="px-4 py-3 text-left text-base font-semibold text-text-primary">{{ $unitName }}</th>
                                        <td class="px-4 py-3">
                                            <x-input id="new-qty-{{ $unit }}" type="number" min="1" step="1" wire:model="newRowForm.{{ $unit }}.qty_in_pcs" class="h-9 w-24 text-right" :error="$errors->has('newRowForm.'.$unit.'.qty_in_pcs')" aria-label="{{ __('sellers.products.edit.pricing.col_qty') }}: {{ $unitName }}" />
                                            @error('newRowForm.'.$unit.'.qty_in_pcs')
                                                <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                                            @enderror
                                        </td>
                                        <td class="px-4 py-3">
                                            <x-input id="new-price-{{ $unit }}" type="number" min="0" step="0.01" wire:model="newRowForm.{{ $unit }}.price" class="h-9 w-36 text-right" :error="$errors->has('newRowForm.'.$unit.'.price')" aria-label="{{ __('sellers.products.edit.pricing.col_price') }}: {{ $unitName }}"
                                                x-bind:placeholder="(Number($wire.newRowForm['{{ $unit }}']?.qty_in_pcs) > 0 && Number($wire.priceForm.pcs?.price) > 0) ? Math.round(Number($wire.newRowForm['{{ $unit }}']?.qty_in_pcs) * Number($wire.priceForm.pcs.price) * 100) / 100 : ''" />
                                            @error('newRowForm.'.$unit.'.price')
                                                <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                                            @enderror
                                        </td>
                                        <td class="px-4 py-3 text-text-muted">—</td>
                                        <td class="px-4 py-3">
                                            <div class="flex items-center justify-end gap-2">
                                                <x-button type="button" variant="ghost" size="sm" wire:click="cancelEnable('{{ $unit }}')">{{ __('sellers.products.edit.pricing.cancel') }}</x-button>
                                                <x-button type="button" variant="primary" size="sm" wire:click="saveEnable('{{ $unit }}')">{{ __('sellers.products.edit.pricing.save') }}</x-button>
                                            </div>
                                        </td>
                                    </tr>
                                @else
                                    <tr wire:key="price-row-{{ $unit }}-ghost">
                                        <th scope="row" class="px-4 py-3 text-left text-base font-normal text-text-muted">{{ $unitName }}</th>
                                        <td class="px-4 py-3 text-text-muted">—</td>
                                        <td class="px-4 py-3 text-text-muted">—</td>
                                        <td class="px-4 py-3 text-text-muted">—</td>
                                        <td class="px-4 py-3 text-right">
                                            <button type="button" wire:click="startEnable('{{ $unit }}')" class="min-h-9 font-medium text-accent-700 hover:underline">+ {{ __('sellers.products.edit.pricing.enable_unit', ['unit' => $unitName]) }}</button>
                                        </td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Minimum order: saved on its own --}}
                <form wire:submit="saveMoq" class="mt-6 border-t border-border pt-5">
<div class="sm:col-span-2">
                    <label for="moq-pcs" class="mb-1 block text-sm font-medium text-text-primary">{{ __('sellers.products.moq_label') }} <span class="text-danger-600">*</span></label>
                    <div class="flex items-center gap-2">
                        <x-input id="moq-pcs" type="number" min="1" step="1" wire:model="moqPcs" class="w-44 text-right" :error="$errors->has('moqPcs')" aria-describedby="moq-pcs-hint" />
                        <x-select id="moq-unit" wire:model="moqUnit" class="w-32" aria-label="{{ __('sellers.products.moq_unit_label') }}" :error="$errors->has('moqUnit')">
                            @foreach (\App\Models\Category::ALL_UNITS as $moqOption)
                                @if ($moqOption === 'pcs' || isset($this->pricesByUnit[$moqOption]))
                                    <option value="{{ $moqOption }}">{{ $moqOption === 'pcs' ? $product->category->pcsUnitName() : __('sellers.products.unit.'.$moqOption) }}</option>
                                @endif
                            @endforeach
                        </x-select>
                    </div>
                    <p id="moq-pcs-hint" class="mt-1 text-xs text-text-muted">{{ __('sellers.products.moq_caption') }}</p>
                    @error('moqPcs')
                        <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                    @enderror
                </div>
                    <div class="mt-4 flex justify-end">
                        <x-button type="submit" variant="secondary" size="sm" wire:loading.attr="disabled" wire:target="saveMoq">{{ __('sellers.products.edit.save_details') }}</x-button>
                    </div>
                </form>
            </div>
        </div>

        @unless ($this->hidesImages)
        {{-- 3. Images --}}
        <div role="tabpanel" id="product-panel-images" aria-labelledby="product-tab-images" tabindex="0" x-show="tab === 'images'" x-cloak class="rounded-md border border-border bg-surface-raised">
            <div class="border-b border-border bg-surface-subtle px-5 py-3">
                <h2 class="text-lg font-semibold text-text-primary">{{ __('sellers.products.images.section_title') }}</h2>
            </div>

            <div class="p-5">
                <p class="mb-3 text-sm text-text-secondary">{{ __('sellers.products.images.caption') }}</p>

                <div class="flex flex-wrap gap-3">
                    @foreach ($this->images as $index => $image)
                        <div wire:key="product-image-{{ $image->id }}" class="w-24">
                            <div class="relative h-24 w-24 overflow-hidden rounded-md border border-border">
                                <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($image->path) }}" alt="" class="h-full w-full object-cover">
                                @if ($index === 0)
                                    <span class="absolute top-1 left-1 rounded-sm bg-accent-700 px-1.5 py-0.5 text-[10px] font-medium text-white">{{ __('sellers.products.images.primary_badge') }}</span>
                                @endif
                                <button
                                    type="button"
                                    wire:click="removeImage({{ $image->id }})"
                                    wire:confirm="{{ __('sellers.products.images.remove_confirm') }}"
                                    class="absolute top-1 right-1 flex h-5 w-5 items-center justify-center hit bg-text-primary text-xs text-white hover:bg-accent-800"
                                    aria-label="{{ __('sellers.products.images.remove') }}"
                                >
                                    ✕
                                </button>
                            </div>
                            <div class="mt-1 flex items-center justify-center gap-2 text-xs text-text-secondary">
                                <button type="button" wire:click="moveImageUp({{ $image->id }})" @if ($index === 0) disabled @endif class="rounded-sm px-1.5 py-0.5 hover:bg-surface-hover disabled:cursor-not-allowed disabled:opacity-30" aria-label="{{ __('sellers.products.images.move_up') }}">
                                    ↑
                                </button>
                                <button type="button" wire:click="moveImageDown({{ $image->id }})" @if ($index === $this->images->count() - 1) disabled @endif class="rounded-sm px-1.5 py-0.5 hover:bg-surface-hover disabled:cursor-not-allowed disabled:opacity-30" aria-label="{{ __('sellers.products.images.move_down') }}">
                                    ↓
                                </button>
                            </div>
                        </div>
                    @endforeach

                    @if ($this->images->count() < 4 && ! $this->drawn)
                        <label wire:key="product-image-upload-slot" class="relative flex h-24 w-24 cursor-pointer flex-col items-center justify-center gap-1 rounded-md border border-dashed border-border-strong text-xs text-text-secondary hover:border-accent-300 hover:text-text-primary focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-accent-700">
                            <span class="text-lg leading-none" aria-hidden="true">+</span>
                            <span>{{ __('sellers.products.images.add') }}<span class="sr-only"> {{ __('sellers.products.images.section_title') }}</span></span>
                            <input type="file" wire:model="newImageUpload" accept="image/jpeg,image/png" class="sr-only">
                        </label>
                    @endif
                </div>

                <div wire:loading wire:target="newImageUpload" class="mt-2 text-xs text-text-muted">{{ __('sellers.uploading') }}</div>

                @error('newImageUpload')
                    <p class="mt-2 text-xs text-danger-600">{{ $message }}</p>
                @enderror

                <p class="mt-2 text-xs text-text-muted">{{ __('sellers.products.images.count_caption', ['count' => $this->images->count()]) }}</p>
            </div>
        </div>
        @endunless
        {{-- 4. Name: made by the system; the seller may add a few words --}}
        <div role="tabpanel" id="product-panel-details" aria-labelledby="product-tab-details" tabindex="0" x-show="tab === 'details'" x-cloak class="rounded-md border border-border bg-surface-raised">
            <div class="border-b border-border bg-surface-subtle px-5 py-3">
                <h2 class="text-lg font-semibold text-text-primary">{{ __('sellers.products.edit.section_details') }}</h2>
            </div>
            <form wire:submit="saveDetails" class="grid grid-cols-1 gap-4 p-5 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <p class="mb-1 block text-sm font-medium text-text-primary">{{ __('sellers.products.edit.generated_name_label') }}</p>
                    <p class="flex min-h-9 items-center rounded-sm border border-border bg-surface-sunken px-3 py-1.5 font-mono text-sm text-text-secondary">
                        {{ $this->previewName !== '' ? $this->previewName : __('sellers.products.edit.generated_name_empty') }}
                    </p>
                    <p class="mt-1 text-xs text-text-muted">{{ __('sellers.products.edit.generated_name_caption') }}</p>
                </div>

                <div class="sm:col-span-2">
                    <label for="field-nameExtra" class="mb-1 block text-sm font-medium text-text-primary">{{ __('sellers.products.edit.name_extra_label') }}</label>
                    <x-input id="field-nameExtra" type="text" wire:model.blur="nameExtra" placeholder="{{ __('sellers.products.create.name_extra_placeholder') }}" :error="$errors->has('nameExtra')" />
                    <p class="mt-1 text-xs text-text-muted">{{ __('sellers.products.edit.name_extra_caption') }}</p>
                    @error('nameExtra')
                        <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex justify-end sm:col-span-2">
                    <x-button type="submit" variant="secondary" size="sm" wire:loading.attr="disabled" wire:target="saveDetails">
                        {{ __('sellers.products.edit.save_details') }}
                    </x-button>
                </div>
            </form>
        </div>

        {{-- 5. Integration: optional codes for the seller's own systems; never shown to buyers --}}
        {{-- SEO: the product's public addresses, read-only (Product::composeAddressLabel() makes them). --}}
        <div role="tabpanel" id="product-panel-seo" aria-labelledby="product-tab-seo" tabindex="0" x-show="tab === 'seo'" x-cloak class="rounded-md border border-border bg-surface-raised">
            <div class="border-b border-border bg-surface-subtle px-5 py-3">
                <h2 class="text-lg font-semibold text-text-primary">{{ __('sellers.products.seo.title') }}</h2>
            </div>
            <div class="p-5">
                <p class="mb-4 text-sm text-text-secondary">{{ __('sellers.products.seo.intro') }}</p>
                <h3 class="mb-2 text-sm font-medium text-text-primary">{{ __('sellers.products.seo.current') }}</h3>
                <dl class="divide-y divide-border rounded-sm border border-border">
                    @foreach (config('ribbon.locales') as $locale)
                        @continue(blank($product->slug[$locale] ?? null))
                        <div class="flex flex-col gap-1 px-3 py-2 sm:flex-row sm:items-baseline sm:gap-4">
                            <dt class="w-10 shrink-0 text-xs font-medium uppercase text-text-muted">{{ $locale }}</dt>
                            <dd class="min-w-0 break-all font-mono text-sm text-text-primary">/products/{{ $product->slug[$locale] }}</dd>
                        </div>
                    @endforeach
                </dl>
                @if ($this->onStorefront && filled(collect($product->slug)->first()))
                    <a href="{{ route('storefront.products.show', ['productSlug' => $product->slug[app()->getLocale()] ?? collect($product->slug)->first()]) }}" target="_blank" rel="noopener" class="mt-3 inline-block text-sm font-medium text-accent-700 underline">{{ __('sellers.products.seo.open') }}</a>
                @else
                    <p class="mt-3 text-sm text-text-muted">{{ __('sellers.products.seo.hidden') }}</p>
                @endif

                @if (filled($product->old_slugs))
                    <h3 class="mb-2 mt-6 text-sm font-medium text-text-primary">{{ __('sellers.products.seo.old') }}</h3>
                    <ul class="divide-y divide-border rounded-sm border border-border">
                        @foreach ($product->old_slugs as $oldSlug)
                            <li class="break-all px-3 py-2 font-mono text-sm text-text-secondary">/products/{{ $oldSlug }}</li>
                        @endforeach
                    </ul>
                    <p class="mt-2 text-sm text-text-muted">{{ __('sellers.products.seo.old_hint') }}</p>
                @endif
            </div>
        </div>

        <div role="tabpanel" id="product-panel-integration" aria-labelledby="product-tab-integration" tabindex="0" x-show="tab === 'integration'" x-cloak class="rounded-md border border-border bg-surface-raised">
            <div class="border-b border-border bg-surface-subtle px-5 py-3">
                <h2 class="text-lg font-semibold text-text-primary">{{ __('sellers.products.integration.title') }}</h2>
            </div>
            <form wire:submit="saveIntegration" class="p-5">
                <p class="mb-4 text-sm text-text-secondary">{{ __('sellers.products.integration.intro') }}</p>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    @foreach ([
                        'erpCode' => ['erp_code', 64],
                        'accCode' => ['acc_code', 64],
                        'classCode' => ['class_code', 17],
                        'packageCode' => ['package_code', 9],
                    ] as $field => [$key, $max])
                        <div>
                            <label for="field-{{ $field }}" class="mb-1 block text-sm font-medium text-text-primary">{{ __('sellers.products.integration.'.$key) }}</label>
                            <x-input id="field-{{ $field }}" type="text" wire:model="{{ $field }}" maxlength="{{ $max }}" autocomplete="off" class="font-mono" :error="$errors->has($field)" aria-describedby="hint-{{ $field }}" />
                            <p id="hint-{{ $field }}" class="mt-1 text-xs text-text-muted">{{ __('sellers.products.integration.'.$key.'_hint') }}</p>
                            @error($field)
                                <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                            @enderror
                        </div>
                    @endforeach
                </div>
                <div class="mt-5 flex justify-end">
                    <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="saveIntegration">{{ __('sellers.products.integration.save') }}</x-button>
                </div>
            </form>
        </div>
    </div>

    {{-- Remove confirmation modal --}}
    @if ($showRemoveConfirm)
        <div class="fixed inset-0 z-(--z-modal-backdrop) bg-scrim" wire:click="cancelRemove"></div>
        <div class="fixed inset-0 z-(--z-modal) flex items-center justify-center p-4">
            <div class="w-full max-w-md rounded-lg border border-border bg-surface-overlay p-5">
                <h2 class="text-lg font-semibold text-text-primary">
                    {{ __('sellers.products.edit.pricing.remove_confirm_title', ['unit' => __('sellers.products.unit.'.($removingUnit ?? 'pack'))]) }}
                </h2>
                <p class="mt-2 text-sm text-text-secondary">{{ __('sellers.products.edit.pricing.remove_confirm_body') }}</p>

                <div class="mt-5 flex items-center justify-end gap-2">
                    <x-button variant="ghost" wire:click="cancelRemove">{{ __('sellers.products.edit.pricing.cancel') }}</x-button>
                    <x-button variant="danger-solid" wire:click="removeUnit" wire:loading.attr="disabled" wire:target="removeUnit">
                        {{ __('sellers.products.edit.pricing.remove') }}
                    </x-button>
                </div>
            </div>
        </div>
    @endif
</div>
