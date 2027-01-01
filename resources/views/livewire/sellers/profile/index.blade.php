<div>
    <x-page-header :title="__('sellers.nav.profile')" :subtitle="$isOwner ? __('sellers.profile.subtitle_owner') : __('sellers.profile.subtitle')" />

    @if (session('status'))
        <div class="mb-6 rounded-md border border-success-200 bg-success-50 p-3 text-sm text-success-700">
            {{ session('status') }}
        </div>
    @endif

    <div class="rounded-md border border-border bg-surface-raised">
        <div class="border-b border-border bg-surface-subtle px-5 py-3">
            <h2 class="text-lg font-semibold text-text-primary">{{ __('sellers.profile.section_company') }}</h2>
        </div>

        <div class="p-5">
            <div>
                <p class="text-sm font-medium text-text-primary">{{ $seller->name }}</p>
            </div>

            <div class="mt-5">
                <label @if ($isOwner) for="logoUpload" @endif class="mb-1 block text-sm font-medium text-text-primary">{{ __('sellers.profile.logo_label') }}</label>

                <div class="flex items-start gap-4">
                    @if ($logoUpload)
                        <img src="{{ $logoUpload->temporaryUrl() }}" alt="{{ __('sellers.profile.logo_label') }}" class="h-20 w-20 rounded-sm border border-border object-cover">
                    @elseif ($existingLogoPath)
                        <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($existingLogoPath) }}" alt="{{ $seller->name }}" class="h-20 w-20 rounded-sm border border-border object-cover">
                    @else
                        <span class="flex h-20 w-20 items-center justify-center rounded-sm border border-dashed border-border-strong text-xs text-text-muted">{{ __('sellers.profile.no_logo') }}</span>
                    @endif

                    <div class="flex-1">
                        @if ($isOwner)
                            <x-file-input id="logoUpload" wire:model="logoUpload" accept="image/jpeg,image/png" :label="__('sellers.profile.logo_label')" />

                            <div wire:loading wire:target="logoUpload" class="mt-1 text-xs text-text-muted">{{ __('sellers.uploading') }}</div>

                            @error('logoUpload')
                                <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                            @enderror
                            <p class="mt-1 text-xs text-text-muted">{{ __('sellers.company_logo_caption') }}</p>

                            <div class="mt-2 flex items-center gap-3">
                                @if ($logoUpload)
                                    <x-button type="button" variant="primary" size="sm" wire:click="saveLogo" wire:loading.attr="disabled" wire:target="saveLogo, logoUpload">
                                        {{ __('sellers.profile.save_logo') }}
                                    </x-button>
                                @endif
                                @if ($existingLogoPath && ! $logoUpload)
                                    <button type="button" wire:click="removeLogo" class="text-xs text-danger-600 hover:underline">{{ __('sellers.remove_logo') }}</button>
                                @endif
                            </div>
                        @else
                            {{-- Employees can see the logo but not change it — the
                                 control stays visible (disabled + captioned), it
                                 isn't hidden, so an Employee still knows the
                                 capability exists and who to ask. --}}
                            <input type="file" disabled class="block w-full max-w-xs cursor-not-allowed text-sm text-text-disabled file:mr-3 file:cursor-not-allowed file:rounded-sm file:border file:border-border file:bg-surface-subtle file:px-3 file:py-1.5 file:text-sm file:font-medium file:text-text-disabled">
                            <p class="mt-1 text-xs text-text-muted">{{ __('sellers.profile.owner_only_caption') }}</p>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Matched with the Owner only. An Employee can still remove a link made earlier. Polls only while a link is open. --}}
    <div class="mt-6 rounded-md border border-border bg-surface-raised" @if ($telegramLinkUrl && ! $telegramLink) wire:poll.4s @endif>
        <div class="border-b border-border bg-surface-subtle px-5 py-3">
            <h2 class="text-lg font-semibold text-text-primary">{{ __('sellers.telegram.section') }}</h2>
        </div>
        <div class="space-y-3 p-5">
            <p class="text-sm text-text-secondary">{{ $fullAlerts ? __('sellers.telegram.tier_full') : __('sellers.telegram.tier_free') }}</p>
            @if ($telegramLink)
                <div class="flex flex-wrap items-center gap-3">
                    <x-badge variant="success" :dot="true">{{ $telegramLink->username ? __('sellers.telegram.connected_as', ['username' => $telegramLink->username]) : __('sellers.telegram.connected') }}</x-badge>
                    <x-button type="button" variant="secondary" size="sm" wire:click="disconnectTelegram" wire:loading.attr="disabled" wire:target="disconnectTelegram">{{ __('sellers.telegram.disconnect') }}</x-button>
                </div>
            @elseif (! $isOwner)
                <p class="text-sm text-text-muted">{{ __('sellers.connect.dashboard_owner_only') }}</p>
            @elseif (! $botConnected)
                <p class="text-sm text-text-muted">{{ __('sellers.telegram.unavailable') }}</p>
            @elseif ($telegramLinkUrl)
                <x-button tag="a" variant="primary" href="{{ $telegramLinkUrl }}" target="_blank" rel="noopener">{{ __('sellers.telegram.open') }}</x-button>
                <p class="text-xs text-text-muted">{{ __('sellers.telegram.open_hint') }}</p>
            @else
                <x-button type="button" variant="primary" wire:click="connectTelegram" wire:loading.attr="disabled" wire:target="connectTelegram">{{ __('sellers.telegram.connect') }}</x-button>
            @endif
        </div>
    </div>

    <div class="mt-6 rounded-md border border-border bg-surface-raised">
        <div class="border-b border-border bg-surface-subtle px-5 py-3">
            <h2 class="text-lg font-semibold text-text-primary">{{ __('sellers.profile.section_business') }}</h2>
        </div>
        <form wire:submit="saveBusinessInfo" class="space-y-5 p-5">
            <p class="text-xs text-text-muted">{{ __('sellers.profile.business_caption') }}</p>
            <fieldset @disabled(! $isOwner) class="space-y-5">
                {{-- Set by the Super Admin only. The Owner may ask for a re-check, one open request at a time. --}}
                @php
                    $vatOpen = $seller->openVatRequest();
                    $vatLast = $vatOpen ? null : $seller->lastVatAnswer();
                @endphp
                <div>
                    <p class="mb-1 text-sm font-medium text-text-primary">{{ __('storefront.seller.vat_payer') }}</p>
                    <p class="text-sm text-text-primary">{{ $seller->is_vat_payer === null ? __('sellers.profile.vat_payer_unset') : ($seller->is_vat_payer ? __('sellers.profile.vat_payer_yes') : __('sellers.company.not_vat_payer')) }}@if ($seller->vat_reg_code) <span class="font-mono text-text-secondary">· {{ $seller->vat_reg_code }}</span>@endif</p>
                    <p class="mt-1 text-xs text-text-muted">{{ __('sellers.profile.vat_set_by_staff') }}</p>
                    @if ($vatOpen)
                        <p class="mt-2 text-sm text-text-secondary" role="status">{{ __('sellers.profile.vat_request_open', ['date' => $vatOpen->created_at->format('d.m.Y')]) }}</p>
                    @else
                        @if ($vatLast)
                            <p class="mt-2 text-sm text-text-secondary">{{ __('sellers.profile.vat_answer_'.$vatLast->decision, ['date' => $vatLast->answered_at->format('d.m.Y')]) }}@if ($vatLast->reason) {{ __('sellers.telegram.vat_reason', ['reason' => $vatLast->reason]) }}@endif</p>
                        @endif
                        @if ($isOwner)
                            <x-button type="button" variant="secondary" size="sm" class="mt-2" wire:click="requestVatCheck" wire:loading.attr="disabled" wire:target="requestVatCheck">{{ __('sellers.profile.vat_request_button') }}</x-button>
                        @endif
                    @endif
                </div>

                <fieldset>
                    <legend class="mb-1.5 text-sm font-medium text-text-primary">{{ __('sellers.profile.payment_methods_label') }}</legend>
                    <div class="flex flex-wrap gap-x-6 gap-y-2">
                        @foreach (\App\Models\Seller::PAYMENT_METHODS as $method)
                            <label class="inline-flex min-h-11 items-center gap-2 text-sm text-text-primary">
                                <input type="checkbox" wire:model="paymentMethods" value="{{ $method }}" class="size-4 accent-accent-700">
                                {{ __('storefront.seller.payment_method.'.$method) }}
                            </label>
                        @endforeach
                    </div>
                    @error('paymentMethods.*')
                        <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                    @enderror
                </fieldset>

                <x-field :label="__('sellers.company.phone_optional')" for="field-phone" :hint="__('sellers.company.phone_hint')" :error="$errors->first('phone')">
                    <x-input id="field-phone" type="tel" autocomplete="tel" class="font-mono" wire:model="phone" :error="$errors->has('phone')" placeholder="{{ __('sellers.phone_placeholder') }}" />
                </x-field>

                <x-field :label="__('sellers.map_url_label')" for="field-mapUrl" :hint="__('sellers.map_url_hint')" :error="$errors->first('mapUrl')">
                    <x-input id="field-mapUrl" type="text" inputmode="url" autocomplete="off" wire:model="mapUrl" :error="$errors->has('mapUrl')" placeholder="https://yandex.uz/maps/..." />
                </x-field>

                <x-field :label="__('sellers.profile.warranty_label')" for="warranty-info" :hint="__('sellers.profile.warranty_caption')" :error="$errors->first('warrantyInfo')">
                    <x-textarea id="warranty-info" rows="3" wire:model="warrantyInfo" :error="$errors->has('warrantyInfo')" />
                </x-field>
            </fieldset>

            @if ($isOwner)
                <div class="flex justify-end">
                    <x-button type="submit" variant="primary" size="sm" wire:loading.attr="disabled" wire:target="saveBusinessInfo">{{ __('sellers.profile.save_business') }}</x-button>
                </div>
            @else
                <p class="text-xs text-text-muted">{{ __('sellers.profile.business_owner_only') }}</p>
            @endif
        </form>
    </div>


    {{-- Own brand: the name the company's ribbons and labels are sold under. --}}
    <div class="mb-6 rounded-md border border-border-strong bg-surface-raised">
        <div class="border-b border-border bg-surface-subtle px-5 py-3">
            <h2 class="text-lg font-semibold text-text-primary">{{ __('sellers.brand.section') }}</h2>
        </div>
        <form wire:submit="saveBrandName" class="space-y-4 px-5 py-5">
            <fieldset @disabled(! $isOwner) class="space-y-4">
                <x-field :label="__('sellers.brand.label')" for="brand-name" :hint="__('sellers.brand.hint', ['company' => $seller->name])" :error="$errors->first('brandName')">
                    <x-input id="brand-name" type="text" maxlength="{{ \App\Models\Seller::BRAND_NAME_MAX }}" wire:model="brandName" :error="$errors->has('brandName')" />
                </x-field>
                @if ($isOwner)
                    <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="saveBrandName">{{ __('sellers.brand.save') }}</x-button>
                @endif
            </fieldset>
        </form>
    </div>

    {{-- Public page: its address and the "about" text, which staff check before it is shown. --}}
    <div class="mt-6 rounded-md border border-border bg-surface-raised">
        <div class="border-b border-border bg-surface-subtle px-5 py-3">
            <h2 class="text-lg font-semibold text-text-primary">{{ __('sellers.about.section') }}</h2>
        </div>
        <form wire:submit="saveAbout" class="space-y-4 p-5">
            @if ($publicUrl = $seller->publicUrl())
                <p class="text-sm text-text-secondary">{{ __('sellers.about.page_link') }} <a href="{{ $publicUrl }}" target="_blank" rel="noopener" class="font-mono text-accent-700 hover:underline">{{ $publicUrl }}</a></p>
            @endif
            @if ($seller->about_pending)
                <x-badge variant="info" :dot="true">{{ __('sellers.about.waiting') }}</x-badge>
            @elseif ($seller->about_rejected_reason)
                <x-alert variant="warning">
                    <p class="font-medium">{{ __('sellers.about.rejected') }}</p>
                    <p class="mt-1 whitespace-pre-line">{{ $seller->about_rejected_reason }}</p>
                </x-alert>
            @elseif ($seller->about)
                <x-badge variant="success" :dot="true">{{ __('sellers.about.published') }}</x-badge>
            @endif
            <fieldset @disabled(! $isOwner) class="space-y-4">
                <x-field :label="__('sellers.about.label')" for="about-text" :hint="__('sellers.about.hint', ['max' => \App\Models\Seller::ABOUT_MAX])" :error="$errors->first('about')">
                    <x-textarea id="about-text" rows="6" maxlength="{{ \App\Models\Seller::ABOUT_MAX }}" wire:model="about" :error="$errors->has('about')" />
                </x-field>
                @if ($isOwner)
                    <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="saveAbout">{{ __('sellers.about.send') }}</x-button>
                @endif
            </fieldset>
        </form>
    </div>
</div>
