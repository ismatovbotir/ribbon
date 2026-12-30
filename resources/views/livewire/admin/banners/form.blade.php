{{--
    Single form used for both Create and Edit ($banner is null on create).
    Every field keeps the exact same wire:model binding regardless of mode —
    there is no @if/@else swap between differently-bound blocks anywhere in
    this template, so the stale-Alpine-binding wire:key bug that hit the
    seller-registration wizard doesn't apply here. See Form::class docblock.
--}}
<div class="w-full">
    <x-page-header :title="$banner ? __('admin.ui.edit_banner') : __('admin.ui.new_banner')" :subtitle="__('admin.ui.shown_on_the_buyer_storefront_while_active_and_within_its_sc')">
        <x-slot:actions>
            <x-button tag="a" href="{{ route('admin.banners.index') }}" wire:navigate variant="ghost">
                {{ __('admin.ui.all_banners') }}
            </x-button>
            <x-button variant="primary" wire:click="save" wire:loading.attr="disabled" wire:target="save, imageUpload, mobileImageUpload">
                {{ __('admin.ui.save_banner') }}
            </x-button>
        </x-slot:actions>
    </x-page-header>

    @if (session('status'))
        <div class="mb-6 rounded-md border border-success-200 bg-success-50 p-3 text-sm text-success-700">
            {{ session('status') }}
        </div>
    @endif

    <div class="flex flex-col gap-6">
        {{-- Content --}}
        <div class="rounded-md border border-border-strong bg-surface-raised">
            <div class="border-b border-border bg-surface-subtle px-5 py-3">
                <h2 class="text-lg font-semibold text-text-primary">{{ __('admin.ui.content') }}</h2>
            </div>
            <div class="px-5 py-5">
                <x-locale-tabs :incomplete="$this->incompleteLocales" :ai-fields="['title']">
                    @foreach (config('ribbon.locales') as $locale)
                        <div x-show="locale === '{{ $locale }}'" x-cloak>
                            <label for="field-title-{{ $locale }}" class="mb-1 block text-sm font-medium text-text-primary">
                                {{ __('admin.ui.title') }} <span class="text-danger-600">*</span>
                            </label>
                            <x-input id="field-title-{{ $locale }}" type="text" wire:model.blur="title.{{ $locale }}" :error="$errors->has('title.'.$locale)" :placeholder="__('admin.ui.e_g_summer_ribbon_sale')" />
                            @error('title.'.$locale)
                                <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                            @enderror
                        </div>
                    @endforeach
                </x-locale-tabs>

                <div class="mt-5 border-t border-border pt-4">
                    <label for="field-linkUrl" class="mb-1 block text-sm font-medium text-text-primary">{{ __('admin.ui.link_url') }}</label>
                    <x-input id="field-linkUrl" type="text" wire:model.blur="linkUrl" :error="$errors->has('linkUrl')" placeholder="https://…" />
                    @error('linkUrl')
                        <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                    @enderror
                    <p class="mt-1 text-xs text-text-muted">{{ __('admin.ui.where_the_banner_links_to_a_full_https_address_or_a_path_on') }}</p>
                </div>
            </div>
        </div>

        {{-- Look: an uploaded picture, or a banner the site draws from text. --}}
        <div class="rounded-md border border-border-strong bg-surface-raised">
            <div class="border-b border-border bg-surface-subtle px-5 py-3">
                <h2 class="text-lg font-semibold text-text-primary">{{ __('admin.banner_ai.look_title') }}</h2>
            </div>
            <div class="px-5 py-5">
                <div role="radiogroup" aria-label="{{ __('admin.banner_ai.look_title') }}" class="flex flex-wrap gap-2">
                    @foreach (['image' => __('admin.banner_ai.look_image'), 'design' => __('admin.banner_ai.look_design')] as $value => $label)
                        <label class="inline-flex min-h-9 cursor-pointer items-center rounded-sm border border-border-strong px-3 text-sm font-medium text-text-primary has-checked:border-accent-700 has-checked:bg-accent-50 has-checked:text-accent-700 has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-accent-700">
                            <input type="radio" name="look" value="{{ $value }}" wire:model.live="look" class="sr-only">
                            {{ $label }}
                        </label>
                    @endforeach
                </div>
                <p class="mt-2 text-xs text-text-muted">{{ __('admin.banner_ai.look_hint') }}</p>

                <div x-show="$wire.look === 'design'" x-cloak class="mt-5 border-t border-border pt-4">
                    @if ($isSuper)
                        {{-- AI: writes the texts below. Super Admin only. --}}
                        <div class="mb-5 rounded-sm border border-accent-200 bg-accent-50 p-4" @if ($this->aiTask?->isWaiting() || $this->aiTask?->status === 'ready') wire:poll.5s="checkAi" @endif>
                            <h3 class="text-sm font-semibold text-text-primary">{{ __('admin.banner_ai.ai_title') }}</h3>
                            <p class="mt-1 text-xs text-text-secondary">{{ __('admin.banner_ai.ai_hint') }}</p>

                            @if ($aiBlocked)
                                <p class="mt-3 text-sm text-warning-700">{{ __('admin.writer.error.'.$aiBlocked) }}</p>
                            @else
                                <div class="mt-3 grid gap-3 md:grid-cols-2">
                                    <div class="md:col-span-2">
                                        <label for="field-aiNote" class="mb-1 block text-sm font-medium text-text-primary">{{ __('admin.banner_ai.note') }}</label>
                                        <textarea id="field-aiNote" rows="2" wire:model="aiNote" maxlength="1000" placeholder="{{ __('admin.banner_ai.note_placeholder') }}" class="block w-full rounded-sm border border-border-strong bg-surface px-3 py-2 text-sm text-text-primary focus:border-accent-700 focus:outline-none"></textarea>
                                        @error('aiNote')
                                            <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                                        @enderror
                                    </div>
                                    <div>
                                        <label for="field-aiSubject" class="mb-1 block text-sm font-medium text-text-primary">{{ __('admin.banner_ai.about') }}</label>
                                        <x-select id="field-aiSubject" wire:model.live="aiSubject">
                                            <option value="">{{ __('admin.banner_ai.about_none') }}</option>
                                            <option value="category">{{ __('admin.banner_ai.about_category') }}</option>
                                            <option value="product">{{ __('admin.banner_ai.about_product') }}</option>
                                            <option value="article">{{ __('admin.banner_ai.about_article') }}</option>
                                        </x-select>
                                    </div>
                                    <div>
                                        <div x-show="$wire.aiSubject === 'category'" x-cloak>
                                            <label for="field-aiCategoryId" class="mb-1 block text-sm font-medium text-text-primary">{{ __('admin.banner_ai.about_category') }}</label>
                                            <x-select id="field-aiCategoryId" wire:model="aiCategoryId">
                                                <option value="">—</option>
                                                @foreach ($this->categories as $category)
                                                    <option value="{{ $category->id }}">{{ $category->name[app()->getLocale()] ?? $category->name[config('ribbon.locales')[0]] }}</option>
                                                @endforeach
                                            </x-select>
                                        </div>
                                        <div x-show="$wire.aiSubject === 'article'" x-cloak>
                                            <label for="field-aiArticleId" class="mb-1 block text-sm font-medium text-text-primary">{{ __('admin.banner_ai.about_article') }}</label>
                                            <x-select id="field-aiArticleId" wire:model="aiArticleId">
                                                <option value="">—</option>
                                                @foreach ($this->aiArticles as $article)
                                                    <option value="{{ $article->id }}">{{ $article->title[app()->getLocale()] ?? $article->title[config('ribbon.locales')[0]] ?? '' }}</option>
                                                @endforeach
                                            </x-select>
                                        </div>
                                        <div x-show="$wire.aiSubject === 'product'" x-cloak>
                                            <label for="field-aiProductSearch" class="mb-1 block text-sm font-medium text-text-primary">{{ __('admin.banner_ai.about_product') }}</label>
                                            <x-input id="field-aiProductSearch" type="search" wire:model.live.debounce.400ms="aiProductSearch" :placeholder="__('admin.banner_ai.product_search')" />
                                            <div class="mt-1 space-y-1">
                                                @foreach ($this->aiProducts as $product)
                                                    <label wire:key="ai-product-{{ $product->id }}" class="flex cursor-pointer items-center gap-2 text-sm text-text-primary">
                                                        <input type="radio" name="aiProductId" value="{{ $product->id }}" wire:model="aiProductId">
                                                        <span class="truncate">{{ $product->name }}</span>
                                                    </label>
                                                @endforeach
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="mt-3 flex flex-wrap items-center gap-3">
                                    <x-button type="button" variant="secondary" wire:click="askAi" wire:loading.attr="disabled" wire:target="askAi" :disabled="(bool) $this->aiTask?->isWaiting()">{{ __('admin.banner_ai.ask') }}</x-button>
                                    @if ($this->aiTask?->isWaiting())
                                        <span class="text-sm text-text-secondary" role="status">{{ __('admin.banner_ai.waiting') }}</span>
                                    @elseif ($this->aiTask?->status === 'failed')
                                        <span class="text-sm text-danger-600" role="alert">{{ __('admin.writer.error.'.($this->aiTask->error ?: 'failed')) }}</span>
                                    @elseif (session('ai_status'))
                                        <span class="text-sm text-success-700" role="status">{{ session('ai_status') }}</span>
                                    @endif
                                </div>
                            @endif
                        </div>
                    @endif

                    <x-locale-tabs :incomplete="[]" :ai-fields="['headline', 'subline', 'cta']">
                        @foreach (config('ribbon.locales') as $locale)
                            <div x-show="locale === '{{ $locale }}'" x-cloak class="space-y-4">
                                @foreach (['headline' => true, 'subline' => false, 'cta' => false] as $field => $required)
                                    <div>
                                        <label for="field-{{ $field }}-{{ $locale }}" class="mb-1 block text-sm font-medium text-text-primary">
                                            {{ __('admin.banner_ai.'.$field) }} @if ($required)<span class="text-danger-600">*</span>@endif
                                        </label>
                                        <x-input id="field-{{ $field }}-{{ $locale }}" type="text" wire:model.blur="{{ $field }}.{{ $locale }}" maxlength="{{ \App\Models\Banner::DESIGN_LIMITS[$field] }}" :error="$errors->has($field.'.'.$locale)" />
                                        @error($field.'.'.$locale)
                                            <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                                        @enderror
                                    </div>
                                @endforeach
                            </div>
                        @endforeach
                    </x-locale-tabs>

                    <div class="mt-4 max-w-xs">
                        <label for="field-theme" class="mb-1 block text-sm font-medium text-text-primary">{{ __('admin.banner_ai.theme') }}</label>
                        <x-select id="field-theme" wire:model.live="theme">
                            @foreach (\App\Models\Banner::THEMES as $option)
                                <option value="{{ $option }}">{{ __('admin.banner_ai.theme_'.$option) }}</option>
                            @endforeach
                        </x-select>
                    </div>

                    {{-- Preview: the same component the storefront uses, on the storefront's colours. --}}
                    <div class="mt-5">
                        <p class="mb-1 text-sm font-medium text-text-primary">{{ __('admin.banner_ai.preview') }}</p>
                        @php
                            $previewLocale = app()->getLocale();
                            $preview = new \App\Models\Banner(['design' => ['headline' => $headline, 'subline' => $subline, 'cta' => $cta, 'theme' => $theme]]);
                        @endphp
                        @if ($preview->isDesigned())
                            <div class="storefront overflow-hidden rounded-lg border border-border">
                                <x-storefront.designed-banner :banner="$preview" :locale="$previewLocale" shape="hero" />
                            </div>
                        @else
                            <p class="text-sm text-text-muted">{{ __('admin.banner_ai.preview_empty') }}</p>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        {{-- Images --}}
        <div x-show="$wire.look === 'image'" class="rounded-md border border-border-strong bg-surface-raised">
            <div class="border-b border-border bg-surface-subtle px-5 py-3">
                <h2 class="text-lg font-semibold text-text-primary">{{ __('admin.ui.images') }}</h2>
            </div>
            <div class="grid grid-cols-1 gap-6 px-5 py-5 sm:grid-cols-2">
                <div>
                    <label for="field-imageUpload" class="mb-1 block text-sm font-medium text-text-primary">
                        {{ __('admin.ui.image') }} <span class="text-danger-600">*</span>
                    </label>

                    @if ($imageUpload)
                        <img src="{{ $imageUpload->temporaryUrl() }}" alt="{{ __('admin.ui.new_banner_image_preview') }}" class="mb-2 h-32 w-full rounded-sm border border-border object-cover">
                    @elseif ($existingImagePath)
                        <img src="{{ Illuminate\Support\Facades\Storage::disk('public')->url($existingImagePath) }}" alt="{{ __('admin.ui.current_banner_image') }}" class="mb-2 h-32 w-full rounded-sm border border-border object-cover">
                    @endif

                    <input id="field-imageUpload" type="file" wire:model="imageUpload" accept="image/*" class="block w-full text-sm text-text-secondary file:mr-3 file:rounded-sm file:border file:border-border-strong file:bg-surface file:px-3 file:py-1.5 file:text-sm file:font-medium file:text-text-primary hover:file:bg-surface-hover">

                    <div wire:loading wire:target="imageUpload" class="mt-1 text-xs text-text-muted">{{ __('admin.ui.uploading') }}</div>

                    @error('imageUpload')
                        <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                    @enderror
                    <p class="mt-1 text-xs text-text-muted">{{ __('admin.ui.required_max_4mb') }}</p>

                    @if ($existingImagePath || $imageUpload)
                        <button type="button" wire:click="removeImage" class="mt-1 text-xs text-danger-600 hover:underline">{{ __('admin.ui.remove_image') }}</button>
                    @endif
                </div>

                <div>
                    <label for="field-mobileImageUpload" class="mb-1 block text-sm font-medium text-text-primary">{{ __('admin.ui.mobile_image') }}</label>

                    @if ($mobileImageUpload)
                        <img src="{{ $mobileImageUpload->temporaryUrl() }}" alt="{{ __('admin.ui.new_mobile_banner_image_preview') }}" class="mb-2 h-32 w-full rounded-sm border border-border object-cover">
                    @elseif ($existingMobileImagePath)
                        <img src="{{ Illuminate\Support\Facades\Storage::disk('public')->url($existingMobileImagePath) }}" alt="{{ __('admin.ui.current_mobile_banner_image') }}" class="mb-2 h-32 w-full rounded-sm border border-border object-cover">
                    @endif

                    <input id="field-mobileImageUpload" type="file" wire:model="mobileImageUpload" accept="image/*" class="block w-full text-sm text-text-secondary file:mr-3 file:rounded-sm file:border file:border-border-strong file:bg-surface file:px-3 file:py-1.5 file:text-sm file:font-medium file:text-text-primary hover:file:bg-surface-hover">

                    <div wire:loading wire:target="mobileImageUpload" class="mt-1 text-xs text-text-muted">{{ __('admin.ui.uploading') }}</div>

                    @error('mobileImageUpload')
                        <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                    @enderror
                    <p class="mt-1 text-xs text-text-muted">{{ __('admin.ui.optional_max_4mb_falls_back_to_the_main_image_when_unset') }}</p>

                    @if ($existingMobileImagePath || $mobileImageUpload)
                        <button type="button" wire:click="removeMobileImage" class="mt-1 text-xs text-danger-600 hover:underline">{{ __('admin.ui.remove_mobile_image') }}</button>
                    @endif
                </div>
            </div>
        </div>

        {{-- Scheduling & placement --}}
        <div class="rounded-md border border-border-strong bg-surface-raised">
            <div class="border-b border-border bg-surface-subtle px-5 py-3">
                <h2 class="text-lg font-semibold text-text-primary">{{ __('admin.ui.scheduling_placement') }}</h2>
            </div>
            <div class="px-5 py-5">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="field-placement" class="mb-1 block text-sm font-medium text-text-primary">
                            {{ __('admin.ui.placement') }} <span class="text-danger-600">*</span>
                        </label>
                        <x-select id="field-placement" wire:model.blur="placement" :error="$errors->has('placement')">
                            @foreach (array_keys(\App\Livewire\Admin\Banners\Form::PLACEMENTS) as $value)
                                <option value="{{ $value }}">{{ __('admin.ui.placement_'.$value) }}</option>
                            @endforeach
                        </x-select>
                        @error('placement')
                            <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                        @enderror
                        <p class="mt-1 text-xs text-text-muted">{{ __('admin.ui.where_on_the_storefront_this_banner_appears') }}</p>
                    </div>

                    <div>
                        <label for="field-categoryId" class="mb-1 block text-sm font-medium text-text-primary">{{ __('admin.ui.category') }}</label>
                        <x-select id="field-categoryId" wire:model="categoryId" :error="$errors->has('categoryId')">
                            <option value="">{{ __('admin.ui.no_specific_category_generic') }}</option>
                            @foreach ($this->categories as $category)
                                <option value="{{ $category->id }}">{{ $category->name[app()->getLocale()] ?? $category->name[config('ribbon.locales')[0]] }}</option>
                            @endforeach
                        </x-select>
                        @error('categoryId')
                            <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                        @enderror
                        <p class="mt-1 text-xs text-text-muted">{{ __('admin.ui.only_meaningful_for_category_top_banners_leave_unset_for_a_s') }}</p>
                    </div>

                    <div>
                        <label for="field-sortOrder" class="mb-1 block text-sm font-medium text-text-primary">
                            {{ __('admin.ui.sort_order') }} <span class="text-danger-600">*</span>
                        </label>
                        <x-input id="field-sortOrder" type="number" min="0" wire:model.blur="sortOrder" :error="$errors->has('sortOrder')" />
                        @error('sortOrder')
                            <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="field-startsAt" class="mb-1 block text-sm font-medium text-text-primary">{{ __('admin.ui.starts_at') }}</label>
                        <x-input id="field-startsAt" type="datetime-local" wire:model.blur="startsAt" :error="$errors->has('startsAt')" />
                        @error('startsAt')
                            <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                        @enderror
                        <p class="mt-1 text-xs text-text-muted">{{ __('admin.ui.leave_blank_to_make_it_eligible_immediately') }}</p>
                    </div>

                    <div>
                        <label for="field-endsAt" class="mb-1 block text-sm font-medium text-text-primary">{{ __('admin.ui.ends_at') }}</label>
                        <x-input id="field-endsAt" type="datetime-local" wire:model.blur="endsAt" :error="$errors->has('endsAt')" />
                        @error('endsAt')
                            <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                        @enderror
                        <p class="mt-1 text-xs text-text-muted">{{ __('admin.ui.leave_blank_to_run_indefinitely') }}</p>
                    </div>
                </div>

                <div class="mt-5 border-t border-border pt-4">
                    <x-toggle wire:model="isActive" :label="__('admin.ui.active')" :caption="__('admin.ui.inactive_banners_are_never_shown_regardless_of_the_schedulin')" />
                </div>
            </div>
        </div>

        <div class="flex items-center justify-end gap-2">
            <x-button tag="a" href="{{ route('admin.banners.index') }}" wire:navigate variant="ghost">{{ __('admin.ui.cancel') }}</x-button>
            <x-button variant="primary" wire:click="save" wire:loading.attr="disabled" wire:target="save, imageUpload, mobileImageUpload">
                {{ __('admin.ui.save_banner') }}
            </x-button>
        </div>
    </div>
</div>
