<div>
    <x-page-header :title="__('admin.ui.brands')" :subtitle="__('admin.ui.brands_subtitle')">
        <x-slot:actions>
            <x-button variant="primary" wire:click="openCreate">
                <x-icon name="add" class="size-4" />
                {{ __('admin.ui.add_brand') }}
            </x-button>
        </x-slot:actions>
    </x-page-header>

    @if (session('status'))
        <div class="mb-6 rounded-md border border-success-200 bg-success-50 p-3 text-sm text-success-700">
            {{ session('status') }}
        </div>
    @endif

    <div class="mb-4 flex items-center gap-3">
        <div class="w-full max-w-xs">
            <x-input type="search" wire:model.live.debounce.400ms="search" :placeholder="__('admin.ui.search_brands')" :aria-label="__('admin.ui.search_brands_2')" class="h-8" />
        </div>
        @if ($search !== '')
            <button type="button" wire:click="$set('search', '')" class="text-xs text-text-secondary hover:text-text-primary">{{ __('admin.ui.clear') }}</button>
        @endif
    </div>

    <div class="overflow-hidden rounded-md border border-border-strong bg-surface-raised">
        <div class="relative overflow-x-auto">
            <table class="w-full min-w-[560px] border-collapse">
                <thead class="sticky top-0 z-(--z-sticky) bg-surface-subtle">
                    <tr class="border-b border-border text-left text-xs font-medium text-text-muted uppercase">
                        <th class="px-4 py-2.5"><span class="sr-only">{{ __('admin.ui.logo') }}</span></th>
                        <th class="px-4 py-2.5">
                            <button type="button" wire:click="sortBy('name')" class="inline-flex items-center gap-1 hover:text-text-secondary">
                                {{ __('admin.ui.name') }}
                                @if ($sortField === 'name')
                                    <span>{{ $sortDirection === 'asc' ? '▲' : '▼' }}</span>
                                @endif
                            </button>
                        </th>
                        <th class="px-4 py-2.5 text-right">{{ __('admin.ui.products') }}</th>
                        <th class="px-4 py-2.5">
                            <button type="button" wire:click="sortBy('created_at')" class="inline-flex items-center gap-1 hover:text-text-secondary">
                                {{ __('admin.ui.created') }}
                                @if ($sortField === 'created_at')
                                    <span>{{ $sortDirection === 'asc' ? '▲' : '▼' }}</span>
                                @endif
                            </button>
                        </th>
                        <th class="px-4 py-2.5"><span class="sr-only">{{ __('admin.ui.actions') }}</span></th>
                    </tr>
                </thead>
                <tbody wire:loading.class="opacity-50" wire:target="search, sortBy" class="divide-y divide-border">
                    @forelse ($brands as $brand)
                        <tr wire:key="brand-{{ $brand->id }}" class="h-row-comfortable text-sm text-text-primary hover:bg-surface-hover">
                            <td class="px-4 py-2">
                                @if ($brand->logo_path)
                                    <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($brand->logo_path) }}" alt="{{ __('admin.ui.logo_of', ['name' => $brand->name]) }}" class="h-8 w-16 rounded-sm border border-border bg-white object-contain">
                                @else
                                    <span class="flex h-8 w-8 items-center justify-center rounded-sm border border-dashed border-border-strong text-xs font-medium text-text-muted">
                                        {{ \Illuminate\Support\Str::of($brand->name)->substr(0, 1)->upper() }}
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-2 font-medium">
                                {{ $brand->name }}
                                @if ($brand->hasPage())
                                    <x-badge variant="success" :dot="true" class="ml-1.5">{{ __('admin.brand_page.badge_live') }}</x-badge>
                                @endif
                                @if ($brand->seller_id)
                                    <x-badge variant="muted" class="ml-1.5">{{ __('admin.ui.brand_seller_badge') }}</x-badge>
                                @endif
                                @unless ($brand->is_active)
                                    <x-badge variant="warning" class="ml-1.5">{{ __('admin.ui.brand_inactive_badge') }}</x-badge>
                                @endunless
                                @if ($brand->name === 'No Brand')
                                    <span class="ml-1.5 text-xs font-normal text-text-muted">{{ __('admin.ui.default_can_t_be_deleted') }}</span>
                                @endif
                                @if ($brand->name !== 'No Brand')
                                    <p class="mt-0.5 text-xs font-normal text-text-muted">
                                        {{ $brand->categories->isEmpty() ? __('admin.ui.brand_all_categories') : $brand->categories->map(fn ($category) => $category->name[app()->getLocale()] ?? $category->name[config('ribbon.locales')[0]] ?? '')->implode(', ') }}
                                    </p>
                                @endif
                            </td>
                            <td class="px-4 py-2 text-right font-mono tabular-nums">{{ $brand->products_count }}</td>
                            <td class="px-4 py-2 text-text-secondary">{{ $brand->created_at?->format('Y-m-d') }}</td>
                            <td class="px-4 py-2 text-right">
                                <x-menu :label="__('admin.ui.row_actions')">
                                    <x-menu.item icon="edit" wire:click="startEdit({{ $brand->id }})">{{ __('admin.ui.edit') }}</x-menu.item>
                                    @if ($brand->name !== 'No Brand')
                                        <x-menu.item destructive wire:click="confirmDeleteBrand({{ $brand->id }})">{{ __('admin.ui.delete') }}</x-menu.item>
                                    @endif
                                </x-menu>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-16 text-center">
                                @if ($search !== '')
                                    <p class="text-sm font-medium text-text-primary">{{ __('admin.ui.no_results_match_your_filters') }}</p>
                                    <p class="mt-1 text-sm text-text-secondary">{{ __('admin.ui.try_a_different_search_term') }}</p>
                                    <button type="button" wire:click="$set('search', '')" class="mt-3 text-sm font-medium text-accent-700 hover:underline">{{ __('admin.ui.clear_filters') }}</button>
                                @else
                                    <p class="text-sm font-medium text-text-primary">{{ __('admin.ui.no_brands_yet') }}</p>
                                    <p class="mt-1 text-sm text-text-secondary">{{ __('admin.ui.add_the_first_brand_for_sellers_to_pick_from') }}</p>
                                    <x-button variant="primary" size="sm" wire:click="openCreate" class="mt-3">{{ __('admin.ui.add_brand') }}</x-button>
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($brands->hasPages())
            <div class="border-t border-border px-4 py-3">
                {{ $brands->links() }}
            </div>
        @endif
    </div>

    {{-- Add / edit: one modal; full screen on phones, the body scrolls and the footer stays. --}}
    @if ($showForm)
        <x-modal kind="form" :title="$editing ? $editing->name : __('admin.ui.new_brand')" close="closeForm">
            <form id="brand-form" wire:submit="saveBrand" class="space-y-5">
                @if ($editing?->seller_id)
                    {{-- A company's own brand: name and logo come from the company, every category is ticked. Only "active" can change. --}}
                    <div class="flex items-center gap-3">
                        @if ($existingLogoPath)
                            <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($existingLogoPath) }}" alt="" class="h-14 w-28 rounded-sm border border-border bg-white object-contain">
                        @endif
                        <div>
                            <p class="text-sm font-medium text-text-primary">{{ $editing->name }}</p>
                            <p class="text-xs text-text-secondary">{{ __('admin.ui.brand_of_seller', ['seller' => $editing->seller?->name]) }}</p>
                        </div>
                    </div>
                    <p class="text-xs text-text-muted">{{ __('admin.ui.brand_seller_locked') }}</p>
                @else
                <div>
                    <label for="field-name" class="mb-1 block text-sm font-medium text-text-primary">
                        {{ __('admin.ui.name') }} <span class="text-danger-600">*</span>
                    </label>
                    <x-input id="field-name" type="text" wire:model.blur="name" :error="$errors->has('name')" placeholder="e.g. Zebra" />
                    @error('name')
                        <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="field-logoUpload" class="mb-1 block text-sm font-medium text-text-primary">{{ __('admin.ui.logo') }}</label>

                    @if ($logoUpload)
                        <img src="{{ $logoUpload->temporaryUrl() }}" alt="{{ __('admin.ui.new_logo_preview') }}" class="mb-2 h-14 w-28 rounded-sm border border-border bg-white object-contain">
                    @elseif ($existingLogoPath)
                        <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($existingLogoPath) }}" alt="{{ __('admin.ui.current_logo') }}" class="mb-2 h-14 w-28 rounded-sm border border-border bg-white object-contain">
                    @endif

                    <input id="field-logoUpload" type="file" wire:model="logoUpload" accept="image/jpeg,image/png" class="block w-full text-sm text-text-secondary file:mr-3 file:rounded-sm file:border file:border-border-strong file:bg-surface file:px-3 file:py-1.5 file:text-sm file:font-medium file:text-text-primary hover:file:bg-surface-hover">
                    <div wire:loading wire:target="logoUpload" class="mt-1 text-xs text-text-muted">{{ __('admin.ui.uploading') }}</div>
                    @error('logoUpload')
                        <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                    @enderror
                    <p class="mt-1 text-xs text-text-muted">{{ __('admin.ui.optional_jpg_or_png_max_1mb') }}</p>
                    @if ($logoUpload || $existingLogoPath)
                        <button type="button" wire:click="removeLogo" class="mt-1 text-xs text-danger-600 hover:underline">{{ __('admin.ui.remove_logo') }}</button>
                    @endif
                </div>

                @if ($editing?->name !== \App\Models\Brand::NO_BRAND)
                    <fieldset>
                        <legend class="mb-1 block text-sm font-medium text-text-primary">{{ __('admin.ui.brand_categories') }}</legend>
                        <div class="flex flex-wrap gap-x-4 gap-y-2 rounded-sm border border-border p-3">
                            @foreach ($categories as $category)
                                <label class="flex min-h-8 items-center gap-2 text-sm text-text-primary">
                                    <input type="checkbox" value="{{ $category->id }}" wire:model="categoryIds" @disabled($editing?->seller_id) class="size-4 rounded-xs border-border-strong accent-accent-600 disabled:opacity-60">
                                    {{ $category->name[app()->getLocale()] ?? $category->name[config('ribbon.locales')[0]] ?? '' }}
                                </label>
                            @endforeach
                        </div>
                        <p class="mt-1 text-xs text-text-muted">{{ $editing?->seller_id ? __('admin.ui.brand_categories_seller_hint') : __('admin.ui.brand_categories_hint') }}</p>
                        @error('categoryIds.*')
                            <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                        @enderror
                    </fieldset>
                @endif

                @endif

                @if ($editing?->name !== \App\Models\Brand::NO_BRAND)
                    <div>
                        <label class="flex min-h-8 items-center gap-2 text-sm font-medium text-text-primary">
                            <input type="checkbox" wire:model="isActive" @disabled($editing?->seller_id && ! auth()->user()?->can('super-admin')) class="size-4 rounded-xs border-border-strong accent-accent-600">
                            {{ __('admin.ui.brand_active') }}
                        </label>
                        <p class="mt-1 text-xs text-text-muted">{{ __('admin.ui.brand_active_hint') }}</p>
                    </div>
                @endif

                @if (! $editing || $editing->canHavePage())
                    <div class="space-y-4 border-t border-border pt-4">
                        <div>
                            <h3 class="text-sm font-semibold text-text-primary">{{ __('admin.brand_page.heading') }}</h3>
                            <p class="mt-1 text-xs text-text-secondary">{{ $editing?->hasPage() ? __('admin.brand_page.live') : __('admin.brand_page.not_live') }}</p>
                            @if ($editing?->pageUrl())
                                <p class="mt-1 text-xs text-text-secondary">
                                    {{ __('admin.brand_page.address') }}:
                                    <a href="{{ $editing->pageUrl() }}" target="_blank" rel="noopener" class="font-mono break-all text-accent-700 hover:underline">{{ $editing->pageUrl() }}</a>
                                </p>
                            @endif
                        </div>

                        <div>
                            <label for="field-website" class="mb-1 block text-sm font-medium text-text-primary">{{ __('admin.brand_page.website') }}</label>
                            <x-input id="field-website" type="url" maxlength="255" wire:model="website" :error="$errors->has('website')" placeholder="https://" />
                            <p class="mt-1 text-xs text-text-muted">{{ __('admin.brand_page.website_hint') }}</p>
                            @error('website')
                                <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                            @enderror
                        </div>

                        @if ($canUseAi)
                            <div class="rounded-sm border border-accent-200 bg-accent-50 p-3" @if ($aiTask?->isWaiting() || $aiTask?->status === 'ready') wire:poll.5s="checkAi" @endif>
                                <div class="flex flex-wrap items-center gap-3">
                                    <x-button variant="secondary" wire:click="askAi" wire:loading.attr="disabled" wire:target="askAi" :disabled="$aiBlocked !== null || (bool) $aiTask?->isWaiting()">{{ __('admin.brand_page.ai_button') }}</x-button>
                                    <span class="text-xs font-medium text-warning-700">{{ __('admin.brand_page.ai_note') }}</span>
                                </div>
                                <p class="mt-2 text-xs text-text-secondary">{{ __('admin.brand_page.ai_hint') }}</p>
                                @if ($aiBlocked)
                                    <p class="mt-2 text-sm text-warning-700">{{ __('admin.writer.error.'.$aiBlocked) }}</p>
                                @endif
                                @if ($aiTask?->isWaiting())
                                    <p class="mt-2 text-sm text-text-secondary" role="status">{{ __('admin.brand_page.ai_waiting') }}</p>
                                @elseif ($aiTask?->status === 'failed')
                                    <p class="mt-2 text-sm text-danger-700" role="alert">{{ __('admin.writer.error.'.($aiTask->error ?: 'failed')) }}</p>
                                @endif
                                @error('ai')
                                    <p class="mt-2 text-sm text-danger-700" role="alert">{{ $message }}</p>
                                @enderror
                                @if ($aiFilled)
                                    <p class="mt-2 text-sm font-medium text-text-primary" role="status">{{ __('admin.brand_page.ai_filled') }}</p>
                                @endif
                            </div>
                        @endif

                        <div>
                            <p class="mb-1 text-sm font-medium text-text-primary">{{ __('admin.brand_page.description') }}</p>
                            <x-locale-tabs :incomplete="$incomplete">
                                @foreach (config('ribbon.locales') as $locale)
                                    <div x-show="locale === '{{ $locale }}'" x-cloak role="tabpanel" id="panel-{{ $locale }}" aria-labelledby="tab-{{ $locale }}">
                                        <label for="field-description-{{ $locale }}" class="sr-only">{{ __('admin.brand_page.description') }} ({{ strtoupper($locale) }})</label>
                                        <x-textarea id="field-description-{{ $locale }}" rows="8" maxlength="{{ \App\Models\Brand::DESCRIPTION_MAX }}" wire:model="description.{{ $locale }}" :error="$errors->has('description.'.$locale)"></x-textarea>
                                    </div>
                                @endforeach
                            </x-locale-tabs>
                            <p class="mt-1 text-xs text-text-muted">{{ __('admin.brand_page.description_hint', ['max' => \App\Models\Brand::DESCRIPTION_MAX]) }}</p>
                            {{-- All languages listed here: the tab with the error may be hidden. --}}
                            @foreach (config('ribbon.locales') as $locale)
                                @error('description.'.$locale)
                                    <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                                @enderror
                            @endforeach
                        </div>
                    </div>
                @endif
            </form>

            <x-slot:footer>
                {{-- The field with the error may be scrolled out of view. --}}
                @if ($errors->any())
                    <span class="mr-auto text-xs font-medium text-danger-700" role="alert">{{ __('admin.brand_page.fix_errors') }}</span>
                @endif
                <x-button variant="ghost" wire:click="closeForm">{{ __('admin.ui.cancel') }}</x-button>
                <x-button variant="primary" type="submit" form="brand-form" wire:loading.attr="disabled" wire:target="saveBrand, logoUpload">{{ __('admin.ui.save') }}</x-button>
            </x-slot:footer>
        </x-modal>
    @endif

    {{-- Delete confirmation modal --}}
    @if ($showDeleteConfirm)
        <x-modal :title="__('admin.ui.delete_named', ['name' => $this->deletingBrand?->name])" close="cancelDelete">
            @if ($this->deleteAffectedProductCount > 0)
                <p class="mt-2 text-sm text-text-secondary">
                    {{ __('admin.ui.this_brand_can_t_be_deleted_while_products_still_reference_i') }}
                </p>
                <p class="mt-2 text-sm font-medium text-danger-600">
                    {{ __('admin.ui.used_by_reassign', ['products' => trans_choice('admin.ui.products_count', $this->deleteAffectedProductCount)]) }}
                </p>
            @else
                <p class="mt-2 text-sm text-text-secondary">
                    {{ __('admin.ui.this_can_t_be_undone') }}
                </p>
            @endif
            <x-slot:footer>
                <x-button variant="ghost" wire:click="cancelDelete">{{ __('admin.ui.cancel') }}</x-button>
                @if ($this->deleteAffectedProductCount === 0)
                    <x-button variant="danger-solid" wire:click="deleteBrand" wire:loading.attr="disabled" wire:target="deleteBrand">
                        {{ __('admin.ui.delete_brand') }}
                    </x-button>
                @endif
            </x-slot:footer>
        </x-modal>
    @endif
</div>
