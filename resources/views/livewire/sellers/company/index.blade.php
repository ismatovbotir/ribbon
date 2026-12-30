{{-- The one page open before approval: see Livewire\Sellers\Company\Index. --}}
@php($localeName = fn ($place) => $place?->name[app()->getLocale()] ?? $place?->name[config('ribbon.locales')[0]] ?? '')
<div class="w-full">
    <x-page-header :title="__('sellers.company.title')" :subtitle="$seller ? null : __('sellers.company.subtitle')" />

    @if ($seller?->status === 'pending')
        <x-alert variant="info">{{ __('sellers.company.pending') }}</x-alert>
    @elseif ($seller?->status === 'rejected')
        <x-alert variant="warning">
            <p class="font-medium">{{ __('sellers.company.rejected') }}</p>
            @if ($seller->rejected_reason)
                <p class="mt-1 whitespace-pre-line">{{ $seller->rejected_reason }}</p>
            @endif
        </x-alert>
    @endif

    <x-section :title="__('sellers.nav.section_company')">
        @if (! $canEdit)
            <dl>
                <x-fact :label="__('sellers.vat_number_label')" :mono="true">{{ $seller->vat_number }}</x-fact>
                <x-fact :label="__('sellers.company_name_label')">{{ $seller->name }}</x-fact>
                @if ($seller->director)
                    <x-fact :label="__('sellers.company.director')">{{ $seller->director }}</x-fact>
                @endif
                <x-fact :label="__('sellers.address_label')">{{ $seller->address }}</x-fact>
                <x-fact :label="__('sellers.region_label')">{{ $localeName($seller->region) }}</x-fact>
                <x-fact :label="__('sellers.city_label')">{{ $localeName($seller->city) }}</x-fact>
                <x-fact :label="__('sellers.phone_label')" :mono="true">{{ $seller->phone }}</x-fact>
                @if ($seller->map_url)
                    <x-fact :label="__('sellers.map_url_label')"><a href="{{ $seller->map_url }}" target="_blank" rel="noopener nofollow" class="text-accent-700 hover:underline">{{ __('sellers.map_open') }}</a></x-fact>
                @endif
            </dl>
        @elseif (! $company)
            {{-- Step 1: INN --}}
            <form wire:key="inn-step" wire:submit="checkInn" class="max-w-lg" novalidate>
                <x-field :label="__('sellers.vat_number_label')" for="field-inn" :required="true" :hint="__('sellers.company.inn_hint')" :error="$errors->first('inn')">
                    <div class="flex flex-col gap-2 sm:flex-row">
                        <x-input id="field-inn" type="text" inputmode="numeric" maxlength="14" autocomplete="off" class="font-mono" wire:model="inn" :error="$errors->has('inn')" autofocus />
                        <x-button type="submit" variant="primary" class="shrink-0" wire:loading.attr="disabled" wire:target="checkInn">
                            <span wire:loading.remove wire:target="checkInn">{{ __('sellers.company.check') }}</span>
                            <span wire:loading wire:target="checkInn">{{ __('sellers.company.checking') }}</span>
                        </x-button>
                    </div>
                </x-field>
            </form>
        @else
            {{-- Step 2: register data (read-only) + what the register doesn't have --}}
            <div wire:key="company-step">
                <dl>
                    <x-fact :label="__('sellers.vat_number_label')">
                        <span class="font-mono">{{ $company['inn'] }}</span>
                        <button type="button" wire:click="changeInn" class="ml-3 text-sm text-accent-700 hover:underline">{{ __('sellers.company.change_inn') }}</button>
                    </x-fact>
                    <x-fact :label="__('sellers.company_name_label')">{{ $company['name'] }}</x-fact>
                    <x-fact :label="__('sellers.company.director')">{{ $company['director'] ?? '—' }}</x-fact>
                    <x-fact :label="__('sellers.address_label')">{{ $company['address'] ?? '—' }}</x-fact>
                    @if ($registryRegion)
                        <x-fact :label="__('sellers.region_label')">{{ $localeName($registryRegion) }}</x-fact>
                    @endif
                </dl>

                <form wire:submit="submit" class="mt-6 grid grid-cols-1 gap-5 border-t border-border pt-5 lg:grid-cols-2" novalidate>
                    @unless ($registryRegion)
                        <x-field :label="__('sellers.region_label')" for="field-regionId" :required="true" :error="$errors->first('regionId')">
                            <x-select id="field-regionId" wire:model.live="regionId" :error="$errors->has('regionId')">
                                <option value="">{{ __('sellers.region_placeholder') }}</option>
                                @foreach ($this->regions as $region)
                                    <option value="{{ $region->id }}">{{ $localeName($region) }}</option>
                                @endforeach
                            </x-select>
                        </x-field>
                    @endunless

                    <x-field :label="__('sellers.city_label')" for="field-cityId" :required="true" :error="$errors->first('cityId')">
                        <x-select id="field-cityId" wire:key="cities-{{ $registryRegion?->id ?? $regionId }}" wire:model="cityId" :error="$errors->has('cityId')" :disabled="$this->cities->isEmpty()">
                            <option value="">{{ $this->cities->isEmpty() ? __('sellers.city_placeholder_disabled') : __('sellers.city_placeholder') }}</option>
                            @foreach ($this->cities as $city)
                                <option value="{{ $city->id }}">{{ $localeName($city) }}</option>
                            @endforeach
                        </x-select>
                    </x-field>

                    <x-field :label="__('sellers.phone_label')" for="field-phone" :required="true" :hint="__('sellers.company.phone_hint')" :error="$errors->first('phone')">
                        <x-input id="field-phone" type="tel" autocomplete="tel" class="font-mono" wire:model="phone" :error="$errors->has('phone')" placeholder="{{ __('sellers.phone_placeholder') }}" />
                    </x-field>

                    <x-field :label="__('sellers.map_url_label')" for="field-mapUrl" :hint="__('sellers.map_url_hint')" :error="$errors->first('mapUrl')">
                        <x-input id="field-mapUrl" type="text" inputmode="url" autocomplete="off" wire:model="mapUrl" :error="$errors->has('mapUrl')" placeholder="https://yandex.uz/maps/..." />
                    </x-field>

                    <x-field :label="__('sellers.company_logo_label')" for="field-logo" :hint="__('sellers.company_logo_caption')" :error="$errors->first('logo')">
                        @if ($logo && ! $errors->has('logo') && $logo->isPreviewable())
                            <img src="{{ $logo->temporaryUrl() }}" alt="{{ __('sellers.company_logo_label') }}" class="mb-2 h-16 w-16 rounded-sm border border-border object-cover">
                        @elseif ($seller?->logo_path)
                            <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($seller->logo_path) }}" alt="{{ $seller->name }}" class="mb-2 h-16 w-16 rounded-sm border border-border object-cover">
                        @endif
                        <x-file-input id="field-logo" wire:model="logo" accept="image/jpeg,image/png" />
                        <div wire:loading wire:target="logo" class="mt-1 text-xs text-text-muted">{{ __('sellers.uploading') }}</div>
                        @if ($logo)
                            <button type="button" wire:click="removeLogo" class="mt-1 text-xs text-danger-600 hover:underline">{{ __('sellers.remove_logo') }}</button>
                        @endif
                    </x-field>

                    <div class="flex justify-end lg:col-span-2">
                        <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="submit, logo">
                            {{ $seller ? __('sellers.company.resubmit') : __('sellers.company.submit') }}
                        </x-button>
                    </div>
                </form>
            </div>
        @endif
    </x-section>

    @if ($seller)
        <livewire:sellers.telegram-connect />
    @endif
</div>
