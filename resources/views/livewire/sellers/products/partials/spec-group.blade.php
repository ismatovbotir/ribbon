{{--
    One titled group of a category's fields. Expects $groupCode, $fields,
    $keyPrefix and $showLegend.
--}}
@php
    // Three fields to a row on a wide screen (owner, 2026-12-31). Four or five numbers in a
    // group (width, height, gap…) still share one line of their own.
    $numbers = min(5, $fields->where('type', 'number')->count());
    $oneLine = [4 => 'lg:grid-cols-4', 5 => 'lg:grid-cols-5'][$numbers] ?? null;
@endphp

<fieldset wire:key="{{ $keyPrefix }}-group-{{ $groupCode }}">
    @if ($showLegend)
        <legend class="mb-3 w-full border-b border-border pb-1 text-sm font-semibold text-text-primary">{{ __('sellers.products.groups.'.$groupCode) }}</legend>
    @endif
    {{-- In one line the names sit on the bottom of a shared height, so the inputs stay level however a name wraps. --}}
    <div @class(['grid grid-cols-1 gap-4 sm:grid-cols-2', $oneLine ?? 'lg:grid-cols-3', 'lg:[&_.field-name]:flex lg:[&_.field-name]:min-h-15 lg:[&_.field-name]:flex-wrap lg:[&_.field-name]:content-end lg:[&_.field-name]:gap-x-1' => $oneLine])>
        @foreach ($fields as $parameter)
            <div wire:key="{{ $keyPrefix }}-param-{{ $parameter->id }}" @class(['sm:col-span-2' => $parameter->type === 'select_multiple' || ($oneLine && $parameter->type !== 'number'), 'lg:col-span-1' => ! $oneLine, 'lg:col-span-full' => $oneLine && $parameter->type !== 'number'])>
                @include('livewire.sellers.products.partials.parameter-field', ['parameter' => $parameter])
            </div>
        @endforeach
    </div>
</fieldset>
