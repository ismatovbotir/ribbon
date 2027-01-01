<div>
    <x-page-header :title="__('sellers.products.create.title')" :subtitle="__('sellers.products.create.subtitle')">
        <x-slot:actions>
            <x-button tag="a" href="{{ $this->selectedCategory?->sellerProductsUrl() ?? route('seller.products.index') }}" wire:navigate variant="ghost">
                {{ __('sellers.products.create.cancel_button') }}
            </x-button>
        </x-slot:actions>
    </x-page-header>

    @php
        $stepLabels = [
            1 => __('sellers.products.create.section_specifications'),
            2 => __('sellers.products.create.section_price'),
            3 => __('sellers.products.images.section_title'),
            4 => __('sellers.products.create.section_address'),
        ];

        // Ribbons and labels are drawn from their parameters: no photo step.
        if ($this->skipsPhotos) {
            unset($stepLabels[\App\Livewire\Sellers\Products\Create::PHOTO_STEP]);
        }
    @endphp

    {{-- Steps: one part of the form at a time. A passed step is a button back to it. --}}
    <ol class="mb-6 grid {{ count($stepLabels) === 3 ? 'grid-cols-3' : 'grid-cols-4' }} gap-2" aria-label="{{ __('sellers.products.create.steps_label') }}">
        @foreach ($stepLabels as $number => $label)
            @php $state = $number < $step ? 'done' : ($number === $step ? 'current' : 'next'); @endphp
            <li wire:key="step-{{ $number }}" @if ($state === 'current') aria-current="step" @endif>
                <button type="button" wire:click="goToStep({{ $number }})" @disabled($state !== 'done')
                    @class([
                        'flex w-full flex-col items-start gap-1 border-t-[3px] pt-2 text-left sm:flex-row sm:items-center sm:gap-2',
                        'border-accent-700' => $state !== 'next',
                        'border-border-strong' => $state === 'next',
                        'cursor-pointer hover:text-accent-700' => $state === 'done',
                    ])>
                    <span @class([
                        'flex size-7 shrink-0 items-center justify-center rounded-full font-mono text-sm font-semibold',
                        'bg-accent-700 text-white' => $state !== 'next',
                        'border border-border-strong bg-surface text-text-secondary' => $state === 'next',
                    ])>
                        @if ($state === 'done') ✓ @else {{ $loop->iteration }} @endif
                    </span>
                    <span @class([
                        'text-xs leading-tight sm:text-sm',
                        'font-semibold text-text-primary' => $state === 'current',
                        'text-text-secondary' => $state !== 'current',
                    ])>{{ $label }}</span>
                </button>
            </li>
        @endforeach
    </ol>

    <form wire:submit="submit" class="space-y-6">
        {{-- 1. What the product is: category, brand, then the category's fields --}}
        <div @class(['rounded-md border border-border bg-surface-raised', 'hidden' => $step !== 1])>
            <div class="border-b border-border bg-surface-subtle px-5 py-3">
                <h2 class="text-lg font-semibold text-text-primary">{{ __('sellers.products.create.section_specifications') }}</h2>
            </div>
            {{-- Category, brand and, where the category asks for it, the article: one line. --}}
            <div @class(['grid grid-cols-1 gap-4 p-5 sm:grid-cols-2', 'lg:grid-cols-3' => $this->selectedCategory?->requires_article || $this->selectedCategory?->asksModel()])>
                <div>
                    @if ($categoryFixed)
                        {{-- Opened from a category's own Add button: category is fixed, only its fields show. --}}
                        <p class="mb-1 block text-sm font-medium text-text-primary">{{ __('sellers.products.create.category_label') }}</p>
                        <p class="flex h-9 items-center rounded-sm border border-border bg-surface-sunken px-3 text-base text-text-secondary">
                            {{ $this->selectedCategory->name[app()->getLocale()] ?? $this->selectedCategory->name[config('ribbon.locales')[0]] }}
                        </p>
                    @else
                        <label for="field-categoryId" class="mb-1 block text-sm font-medium text-text-primary">
                            {{ __('sellers.products.create.category_label') }} <span class="text-danger-600">*</span>
                        </label>
                        <x-select id="field-categoryId" wire:model.live="categoryId" :error="$errors->has('categoryId')">
                            <option value="">{{ __('sellers.products.create.category_placeholder') }}</option>
                            @foreach ($this->categories as $category)
                                @php $isLocked = in_array($category->id, $this->lockedCategoryIds, true); @endphp
                                <option value="{{ $category->id }}" @disabled($isLocked)>{{ $category->name[app()->getLocale()] ?? $category->name[config('ribbon.locales')[0]] }}@if ($isLocked) — {{ __('sellers.products.create.category_locked_suffix') }}@endif</option>
                            @endforeach
                        </x-select>
                    @endif
                    @error('categoryId')
                        <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="field-brandId" class="mb-1 block text-sm font-medium text-text-primary">
                        {{ __('sellers.products.create.brand_label') }} <span class="text-danger-600">*</span>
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

                @if ($this->selectedCategory?->asksModel())
                    <div>
                        <label for="field-model" class="mb-1 block text-sm font-medium text-text-primary">
                            {{ __('sellers.products.model.label') }} @if ($this->selectedCategory->requires_model)<span class="text-danger-600">*</span>@endif
                        </label>
                        <x-input id="field-model" type="text" maxlength="80" wire:model.blur="model" class="font-mono" placeholder="{{ __('sellers.products.model.placeholder') }}" :error="$errors->has('model')" aria-describedby="field-model-hint" />
                        <p id="field-model-hint" class="mt-1 text-xs text-text-muted">{{ __('sellers.products.model.hint') }}</p>
                        @error('model')
                            <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                        @enderror
                    </div>
                @endif

                @if ($this->selectedCategory?->requires_article)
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
            {{-- The category's own fields, in titled groups --}}
            <div class="border-t border-border p-5">
                @if (! $this->selectedCategory)
                    <p class="text-sm text-text-secondary">{{ __('sellers.products.create.specifications_hint') }}</p>
                @elseif ($this->selectedCategory->parameters->isEmpty())
                    <p class="text-sm text-text-secondary">{{ __('sellers.products.no_parameters') }}</p>
                @else
                    @include('livewire.sellers.products.partials.specifications', ['category' => $this->selectedCategory, 'keyPrefix' => 'create'])

                    @if ($this->selectedCategory->asks_description)
                        <div class="mt-5">
                            <label for="field-description" class="mb-1 block text-sm font-medium text-text-primary">{{ __('sellers.products.description.label') }}</label>
                            <x-textarea id="field-description" rows="4" maxlength="{{ \App\Models\Product::DESCRIPTION_MAX }}" wire:model.blur="description" placeholder="{{ __('sellers.products.description.placeholder') }}" :error="$errors->has('description')" aria-describedby="field-description-hint" />
                            <p id="field-description-hint" class="mt-1 text-xs text-text-muted">{{ __('sellers.products.description.hint', ['max' => \App\Models\Product::DESCRIPTION_MAX]) }}</p>
                            @error('description')
                                <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                            @enderror
                        </div>
                    @endif
                @endif
            </div>
        </div>

        {{-- Required pcs price; pack and box are added on the edit page --}}
        <div @class(['rounded-md border border-border bg-surface-raised', 'hidden' => $step !== 2])>
            <div class="border-b border-border bg-surface-subtle px-5 py-3">
                <h2 class="text-lg font-semibold text-text-primary">{{ __('sellers.products.create.section_price') }}</h2>
            </div>

            <div class="p-5">
                {{-- Units as a table: pcs first (always 1), then the rows the seller adds. --}}
                <div class="overflow-x-auto rounded-sm border border-border">
                    <table class="w-full min-w-[36rem] text-sm">
                        <thead class="bg-surface-subtle text-left text-xs font-semibold text-text-secondary">
                            <tr>
                                <th scope="col" class="px-4 py-2.5">{{ __('sellers.products.edit.pricing.col_unit') }}</th>
                                <th scope="col" class="px-4 py-2.5">{{ __('sellers.products.edit.pricing.col_qty') }}</th>
                                <th scope="col" class="px-4 py-2.5">{{ __('sellers.products.edit.pricing.col_price') }}</th>
                                <th scope="col" class="px-4 py-2.5"><span class="sr-only">{{ __('sellers.products.edit.pricing.col_actions') }}</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr class="align-top">
                                <th scope="row" class="px-4 py-3 text-left text-base font-semibold text-text-primary">{{ $this->selectedCategory?->pcsUnitName() ?? __('sellers.products.unit.pcs') }} <span class="text-danger-600">*</span></th>
                                <td class="px-4 py-3 font-mono text-text-secondary">1</td>
                                <td class="px-4 py-3">
                                    <x-input id="pcs-price" type="number" min="0.01" step="0.01" wire:model="pcsPrice" class="h-9 w-40 text-right" :error="$errors->has('pcsPrice')" aria-label="{{ __('sellers.products.create.price_label') }}" />
                                    @error('pcsPrice')
                                        <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                                    @enderror
                                </td>
                                <td class="px-4 py-3"></td>
                            </tr>

                            {{-- A label's roll: made by the system from the specifications; it can't be removed. --}}
                            @if ($this->rollQty)
                                <tr wire:key="unit-row-roll-fixed" class="align-top">
                                    <th scope="row" class="px-4 py-3 text-left text-base font-semibold text-text-primary">{{ __('sellers.products.unit.roll') }}</th>
                                    <td class="px-4 py-3 font-mono text-text-secondary">{{ number_format($this->rollQty, 0, '', ' ') }}</td>
                                    <td class="px-4 py-3">
                                        <x-input id="roll-price" type="number" min="0.01" step="0.01" wire:model="rollPrice" class="h-9 w-40 text-right" :error="$errors->has('rollPrice')" aria-label="{{ __('sellers.products.create.roll_price_label') }}"
                                            x-bind:placeholder="Number($wire.pcsPrice) > 0 ? Math.round({{ $this->rollQty }} * Number($wire.pcsPrice) * 100) / 100 : ''" />
                                        @error('rollPrice')
                                            <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                                        @enderror
                                    </td>
                                    <td class="px-4 py-3 text-xs text-text-muted">{{ __('sellers.products.create.roll_fixed') }}</td>
                                </tr>
                            @endif

                            @foreach ($unitRows as $index => $unitRow)
                                <tr wire:key="unit-row-{{ $index }}-{{ $unitRow['unit'] }}" class="align-top">
                                    <td class="px-4 py-3">
                                        <x-select id="unit-row-{{ $index }}-unit" wire:model.live="unitRows.{{ $index }}.unit" class="h-9 w-32" :error="$errors->has('unitRows.'.$index.'.unit')" aria-label="{{ __('sellers.products.edit.pricing.col_unit') }}">
                                            @foreach ($this->addableUnits as $extraUnit)
                                                <option value="{{ $extraUnit }}" @disabled($extraUnit !== $unitRow['unit'] && in_array($extraUnit, array_column($unitRows, 'unit'), true))>{{ __('sellers.products.unit.'.$extraUnit) }}</option>
                                            @endforeach
                                        </x-select>
                                        @error('unitRows.'.$index.'.unit')
                                            <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                                        @enderror
                                    </td>
                                    <td class="px-4 py-3">
                                        <x-input id="unit-row-{{ $index }}-qty" type="number" min="2" step="1" wire:model="unitRows.{{ $index }}.qty" class="h-9 w-24 text-right" :error="$errors->has('unitRows.'.$index.'.qty')" aria-label="{{ __('sellers.products.edit.pricing.col_qty') }}" />
                                        @error('unitRows.'.$index.'.qty')
                                            <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                                        @enderror
                                    </td>
                                    <td class="px-4 py-3">
                                        <x-input id="unit-row-{{ $index }}-price" type="number" min="0.01" step="0.01" wire:model="unitRows.{{ $index }}.price" class="h-9 w-40 text-right" :error="$errors->has('unitRows.'.$index.'.price')" aria-label="{{ __('sellers.products.edit.pricing.col_price') }}"
                                            x-bind:placeholder="(Number($wire.unitRows[{{ $index }}]?.qty) > 0 && Number($wire.pcsPrice) > 0) ? Math.round(Number($wire.unitRows[{{ $index }}].qty) * Number($wire.pcsPrice) * 100) / 100 : ''" />
                                        @error('unitRows.'.$index.'.price')
                                            <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                                        @enderror
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        <button type="button" wire:click="removeUnitRow({{ $index }})" class="min-h-9 text-danger-600 hover:underline">{{ __('sellers.products.edit.pricing.remove') }}</button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if (count($unitRows) < count($this->addableUnits))
                    <button type="button" wire:click="addUnitRow" class="mt-3 min-h-9 text-sm font-medium text-accent-700 hover:underline">+ {{ __('sellers.products.create.unit_add') }}</button>
                @endif
                <p class="mt-2 text-xs text-text-muted">{{ __('sellers.products.create.unit_caption') }}</p>

                <div class="mt-4">
                    <label for="moq-pcs" class="mb-1 block text-sm font-medium text-text-primary">{{ __('sellers.products.moq_label') }} <span class="text-danger-600">*</span></label>
                    <div class="flex items-center gap-2">
                        <x-input id="moq-pcs" type="number" min="1" step="1" wire:model="moqPcs" class="w-44 text-right" :error="$errors->has('moqPcs')" aria-describedby="moq-pcs-hint" />
                        {{-- Only the units this product has: pcs and the rows added above. --}}
                        <x-select id="moq-unit" wire:model="moqUnit" class="w-32" aria-label="{{ __('sellers.products.moq_unit_label') }}" :error="$errors->has('moqUnit')">
                            <option value="pcs">{{ $this->selectedCategory?->pcsUnitName() ?? __('sellers.products.unit.pcs') }}</option>
                            @if ($this->rollQty)
                                <option value="roll">{{ __('sellers.products.unit.roll') }}</option>
                            @endif
                            @foreach ($unitRows as $unitRow)
                                <option value="{{ $unitRow['unit'] }}">{{ __('sellers.products.unit.'.$unitRow['unit']) }}</option>
                            @endforeach
                        </x-select>
                    </div>
                    <p id="moq-pcs-hint" class="mt-1 text-xs text-text-muted">{{ __('sellers.products.moq_caption') }}</p>
                    @error('moqPcs')
                        <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                    @enderror
                    @error('moqUnit')
                        <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </div>

        {{-- Images (up to 4, attached once the product is created) --}}
        @unless ($this->skipsPhotos)
        <div @class(['rounded-md border border-border bg-surface-raised', 'hidden' => $step !== 3])>
            <div class="border-b border-border bg-surface-subtle px-5 py-3">
                <h2 class="text-lg font-semibold text-text-primary">{{ __('sellers.products.images.section_title') }}</h2>
            </div>

            <div class="p-5">
                <p class="mb-3 text-sm text-text-secondary">{{ __('sellers.products.images.caption') }}</p>

                <div class="flex flex-wrap gap-3">
                    @foreach ($stagedImages as $index => $staged)
                        <div wire:key="staged-image-{{ $staged['key'] }}" class="relative h-24 w-24 overflow-hidden rounded-md border border-border">
                            <img src="{{ $staged['file']->temporaryUrl() }}" alt="" class="h-full w-full object-cover">
                            @if ($index === 0)
                                <span class="absolute top-1 left-1 rounded-sm bg-accent-700 px-1.5 py-0.5 text-[10px] font-medium text-white">{{ __('sellers.products.images.primary_badge') }}</span>
                            @endif
                            <button
                                type="button"
                                wire:click="removeStagedImage('{{ $staged['key'] }}')"
                                class="absolute top-1 right-1 flex h-5 w-5 items-center justify-center hit bg-text-primary text-xs text-white hover:bg-accent-800"
                                aria-label="{{ __('sellers.products.images.remove') }}"
                            >
                                ✕
                            </button>
                        </div>
                    @endforeach

                    @if (count($stagedImages) < 4)
                        <label wire:key="staged-image-upload-slot" class="relative flex h-24 w-24 cursor-pointer flex-col items-center justify-center gap-1 rounded-md border border-dashed border-border-strong text-xs text-text-secondary hover:border-accent-300 hover:text-text-primary focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-accent-700">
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

                <p class="mt-2 text-xs text-text-muted">{{ __('sellers.products.images.count_caption', ['count' => count($stagedImages)]) }}</p>
            </div>
        </div>
        @endunless

        {{-- Address: the system makes it from the name; the seller only sees it --}}
        @if ($step === 4)
            <div class="rounded-md border border-border bg-surface-raised">
                <div class="border-b border-border bg-surface-subtle px-5 py-3">
                    <h2 class="text-lg font-semibold text-text-primary">{{ __('sellers.products.create.section_address') }}</h2>
                </div>
                <div class="p-5">
                    <p class="text-sm text-text-secondary">{{ __('sellers.products.create.address_intro') }}</p>

                    <div class="mt-4">
                        <label for="field-nameExtra" class="mb-1 block text-sm font-medium text-text-primary">{{ __('sellers.products.create.name_extra_label') }}</label>
                        <x-input id="field-nameExtra" type="text" wire:model.blur="nameExtra" placeholder="{{ __('sellers.products.create.name_extra_placeholder') }}" :error="$errors->has('nameExtra')" />
                        <p class="mt-1 text-xs text-text-muted">{{ __('sellers.products.create.name_extra_caption') }}</p>
                        @error('nameExtra')
                            <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <dl class="mt-4 space-y-3">
                        <div>
                            <dt class="text-xs font-medium text-text-secondary">{{ __('sellers.products.create.address_name') }}</dt>
                            <dd class="mt-1 text-base font-semibold text-text-primary">{{ $this->previewName }}</dd>
                        </div>
                        @foreach ($this->previewSlugs as $slugLocale => $slug)
                            <div wire:key="slug-{{ $slugLocale }}">
                                <dt class="text-xs font-medium text-text-secondary">{{ __('sellers.products.create.address_link', ['language' => strtoupper($slugLocale)]) }}</dt>
                                <dd class="mt-1 rounded-sm border border-border bg-surface-subtle px-3 py-2 font-mono text-sm break-all text-text-primary">{{ $slug !== '' ? route('storefront.products.show', ['productSlug' => $slug]) : '—' }}</dd>
                            </div>
                        @endforeach
                    </dl>

                    <p class="mt-4 text-xs text-text-muted">{{ __('sellers.products.create.address_note') }}</p>

                </div>
            </div>
        @endif

        <div class="flex items-center justify-between gap-2">
            <x-button tag="a" href="{{ $this->selectedCategory?->sellerProductsUrl() ?? route('seller.products.index') }}" wire:navigate variant="ghost">
                {{ __('sellers.products.create.cancel_button') }}
            </x-button>
            <div class="flex items-center gap-2">
                @if ($step > 1)
                    <x-button type="button" variant="secondary" wire:click="goToStep({{ $step - 1 === \App\Livewire\Sellers\Products\Create::PHOTO_STEP && $this->skipsPhotos ? $step - 2 : $step - 1 }})">
                        ← {{ __('sellers.products.create.back_button') }}
                    </x-button>
                @endif
                <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="submit, newImageUpload">
                    @if ($step < \App\Livewire\Sellers\Products\Create::STEPS)
                        {{ __('sellers.products.create.next_button') }} →
                    @else
                        {{ __('sellers.products.create.submit_button') }}
                    @endif
                </x-button>
            </div>
        </div>
    </form>
</div>
