@props(['productId', 'name'])

{{-- Add-to-selection button of a product row or card; calls quickAdd on the surrounding Livewire component. --}}
<button
    type="button"
    wire:click="quickAdd('{{ $productId }}')"
    x-data="{ pending: false, added: false }"
    x-on:click="pending = true"
    x-on:selection-changed.window="if (pending) { pending = false; added = true; setTimeout(() => added = false, 1500) }"
    aria-label="{{ __('storefront.product_card.add_aria', ['name' => $name]) }}"
    x-bind:class="added ? 'border-accent-700 bg-accent-700 text-white' : 'border-border-input bg-surface text-text-primary hover:bg-surface-hover'"
    {{ $attributes->class(['relative z-10 inline-flex size-11 shrink-0 items-center justify-center rounded-sm border border-border-input bg-surface text-text-primary hover:bg-surface-hover dense:size-10']) }}
>
    <x-storefront.icon name="add" x-show="!added" class="size-5" stroke="2" />
    <x-storefront.icon name="check" x-show="added" x-cloak class="size-5" stroke="2" />
    <span class="sr-only" aria-live="polite" x-text="added ? @js(__('storefront.product_card.added')) : ''"></span>
</button>
