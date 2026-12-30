<div class="mt-6" @if ($available && $canConnect && ! $connected && ! $editingMobile) wire:poll.5s @endif>
    @if ($available)
        <x-section :title="__('sellers.connect.dashboard_title')">
            @if ($connected)
                <x-badge variant="success" :dot="true">{{ __('sellers.telegram.connected') }}</x-badge>
                <p class="mt-2 text-sm text-text-secondary">{{ __('sellers.connect.dashboard_done_hint') }}</p>
            @elseif ($canConnect)
                <x-badge variant="warning" :dot="true">{{ __('sellers.connect.dashboard_not_connected') }}</x-badge>
                <p class="mt-2 text-sm text-text-secondary">{{ __('sellers.connect.dashboard_why') }} @unless (request()->routeIs('seller.telegram'))<a href="{{ route('seller.telegram') }}" wire:navigate class="font-medium text-accent-700 hover:underline">{{ __('sellers.bot.more') }}</a>@endunless</p>

                @if ($editingMobile)
                    <form wire:submit="saveMobile" class="mt-4 max-w-lg" novalidate>
                        <x-field :label="__('sellers.mobile_label')" for="field-mobile" :required="true" :hint="__('sellers.connect.mobile_hint')" :error="$errors->first('mobile')">
                            <div class="flex flex-col gap-2 sm:flex-row">
                                <x-input id="field-mobile" type="tel" autocomplete="tel" class="font-mono" wire:model="mobile" :error="$errors->has('mobile')" placeholder="{{ __('sellers.phone_placeholder') }}" />
                                <x-button type="submit" variant="primary" class="shrink-0" wire:loading.attr="disabled" wire:target="saveMobile">{{ __('sellers.connect.save') }}</x-button>
                            </div>
                        </x-field>
                    </form>
                @else
                    <p class="mt-3 text-sm text-text-primary">
                        {{ __('sellers.connect.your_number') }} <span class="font-mono">{{ $savedMobile }}</span>
                        <button type="button" wire:click="editMobile" class="ml-2 text-accent-700 hover:underline">{{ __('sellers.company.change_inn') }}</button>
                    </p>
                    <x-button tag="a" variant="primary" class="mt-3" href="{{ $botUrl }}" target="_blank" rel="noopener">{{ __('sellers.connect.open') }}</x-button>
                    <p class="mt-2 text-xs text-text-muted">{{ __('sellers.connect.one_tap_hint') }}</p>
                @endif
            @endif
        </x-section>
    @endif
</div>
