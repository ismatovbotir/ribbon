<div class="mt-6" @if ($qr) wire:poll.4s @endif>
    @if ($available)
        <x-section :title="$onDashboard ? __('sellers.connect.dashboard_title') : __('sellers.connect.title')">
            @if ($connected)
                <x-badge variant="success" :dot="true">{{ $verified ? __('sellers.connect.done') : __('sellers.telegram.connected') }}</x-badge>
                <p class="mt-2 text-sm text-text-secondary">{{ $onDashboard ? __('sellers.connect.dashboard_done_hint') : __('sellers.connect.done_hint') }}</p>
            @else
                @if ($onDashboard)
                    <x-badge variant="warning" :dot="true">{{ __('sellers.connect.dashboard_not_connected') }}</x-badge>
                    <p class="mt-2 text-sm text-text-secondary">{{ __('sellers.connect.dashboard_why') }} @unless (request()->routeIs('seller.telegram'))<a href="{{ route('seller.telegram') }}" wire:navigate class="font-medium text-accent-700 hover:underline">{{ __('sellers.bot.more') }}</a>@endunless</p>
                @else
                    <p class="text-sm text-text-secondary">{{ __('sellers.connect.why') }}</p>
                @endif

                @if ($editingMobile)
                    <form wire:submit="saveMobile" class="mt-4 max-w-lg" novalidate>
                        <x-field :label="__('sellers.mobile_label')" for="field-mobile" :required="true" :hint="__('sellers.mobile_hint')" :error="$errors->first('mobile')">
                            <div class="flex flex-col gap-2 sm:flex-row">
                                <x-input id="field-mobile" type="tel" autocomplete="tel" class="font-mono" wire:model="mobile" :error="$errors->has('mobile')" placeholder="{{ __('sellers.phone_placeholder') }}" />
                                <x-button type="submit" variant="primary" class="shrink-0" wire:loading.attr="disabled" wire:target="saveMobile">{{ __('sellers.connect.save') }}</x-button>
                            </div>
                        </x-field>
                    </form>
                @else
                    <p class="mt-3 text-sm text-text-primary">
                        {{ __('sellers.mobile_label') }}: <span class="font-mono">{{ $savedMobile }}</span>
                        @unless ($verified)
                            <button type="button" wire:click="editMobile" class="ml-2 text-accent-700 hover:underline">{{ __('sellers.company.change_inn') }}</button>
                        @endunless
                    </p>

                    @if ($qr)
                        <div class="mt-4 flex flex-col gap-5 md:flex-row md:items-center">
                            {{-- Built by our own QR library from our own URL, no user input. --}}
                            <div class="w-fit shrink-0 border border-border bg-white p-2" role="img" aria-label="{{ __('sellers.connect.qr_label') }}">{!! $qr !!}</div>
                            <div>
                                <ol class="list-decimal space-y-1 pl-5 text-sm text-text-primary">
                                    <li>{{ __('sellers.connect.step_open') }}</li>
                                    <li>{{ __('sellers.connect.step_start') }}</li>
                                    <li>{{ __('sellers.connect.step_share') }}</li>
                                </ol>
                                <x-button tag="a" variant="primary" class="mt-4" href="{{ $linkUrl }}" target="_blank" rel="noopener">{{ __('sellers.connect.open') }}</x-button>
                                <p class="mt-2 text-xs text-text-muted">{{ __('sellers.telegram.open_hint') }}</p>
                                <button type="button" wire:click="connect" class="mt-1 text-xs text-accent-700 hover:underline">{{ __('sellers.connect.new_link') }}</button>
                            </div>
                        </div>
                    @else
                        <x-button type="button" variant="primary" class="mt-4" wire:click="connect" wire:loading.attr="disabled" wire:target="connect">{{ __('sellers.telegram.connect') }}</x-button>
                    @endif
                @endif
            @endif
        </x-section>
    @endif
</div>
