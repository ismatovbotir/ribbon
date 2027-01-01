{{-- The request window. Closed it is an empty element; see Storefront\OfferRequest\Modal. --}}
<div>
    @if ($open)
        <div
            wire:key="offer-request-window"
            x-data="{
                show: false,
                opener: window.ribbonLastActivator ?? null,
                destroy() {
                    const opener = this.opener;
                    setTimeout(() => { if (opener?.isConnected) opener.focus({ preventScroll: true }) });
                },
            }"
            x-init="$nextTick(() => show = true)"
            x-on:keydown.escape.window="$wire.closeModal()"
        >
            <div x-show="show" x-transition.opacity class="fixed inset-0 z-(--z-modal-backdrop) bg-scrim" x-on:click="$wire.closeModal()"></div>
            <div class="pointer-events-none fixed inset-0 z-(--z-modal) flex md:items-center md:justify-center md:p-4">
                <div
                    x-show="show"
                    x-trap.noscroll.inert="show"
                    x-transition.opacity.duration.150ms
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="offer-request-title"
                    class="modal-surface pointer-events-auto flex h-full w-full flex-col border border-border-strong bg-surface-overlay md:h-auto md:max-h-[90dvh] md:max-w-5xl md:rounded-lg"
                >
                    <div class="flex h-14 shrink-0 items-center justify-between border-b border-border-strong pr-1 pl-4">
                        <h2 id="offer-request-title" class="truncate text-lg font-semibold text-text-primary">{{ __('storefront.offer_request.title') }}</h2>
                        <button type="button" wire:click="closeModal" class="flex size-11 items-center justify-center rounded-sm text-text-secondary hover:bg-surface-hover hover:text-text-primary" aria-label="{{ __('storefront.offer_request.close') }}">
                            <x-storefront.icon name="close" class="size-5" />
                        </button>
                    </div>
                    <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain p-4 pb-[calc(1rem+env(safe-area-inset-bottom))] md:p-6">
                        @include('livewire.storefront.offer-request.partials.body', ['inModal' => true])
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
