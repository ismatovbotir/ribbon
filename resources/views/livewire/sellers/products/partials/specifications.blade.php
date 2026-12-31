{{--
    The category's fields in titled groups (Category::formGroups()), shared by
    the Create and Edit screens. For a drawn category (ribbons, labels) the
    picture is shown above the fields and redrawn as they are filled in.
    Expects $category, a $keyPrefix for wire:key, and the component's
    `picturePreview` and `previewName` computed properties.
--}}
@php
    $groups = $category->formGroups();
    $draws = \App\Support\ProductPicture::drawsCategory($category);
@endphp

<div class="space-y-6">
    {{-- The picture sits above the fields and is redrawn as they are filled in. --}}
    @if ($draws)
        <aside class="mx-auto w-2/3 text-center sm:w-[30%]" aria-live="polite">
            <p class="mb-2 text-sm font-semibold text-text-primary">{{ __('sellers.products.preview.title') }}</p>
            <div class="flex aspect-square items-center justify-center rounded-md border border-border bg-surface p-2">
                @if ($picture = $this->picturePreview)
                    {{-- Drawn by the server from the form's numbers and admin-made option names; every text in it is escaped. --}}
                    {!! $picture->detail($this->previewName) !!}
                @else
                    <p class="px-4 text-center text-sm text-text-muted">{{ __('sellers.products.preview.empty') }}</p>
                @endif
            </div>
            <p class="mt-2 text-xs text-text-muted">{{ __('sellers.products.preview.caption') }}</p>
        </aside>
    @endif
    {{-- A choice changed: the picture is drawn on the server, so ask for it again. --}}
    <div class="space-y-6" @if ($draws) x-on:change="$wire.$refresh()" @endif>
        @foreach ($groups as $groupCode => $fields)
            <fieldset wire:key="{{ $keyPrefix }}-group-{{ $groupCode }}">
                @if ($groups->count() > 1)
                    <legend class="mb-3 w-full border-b border-border pb-1 text-sm font-semibold text-text-primary">{{ __('sellers.products.groups.'.$groupCode) }}</legend>
                @endif
                @php
                    // Three or more numbers in a group (width, height, gap…) sit in one line on a wide screen.
                    $numbers = min(5, $fields->where('type', 'number')->count());
                    $oneLine = [3 => 'lg:grid-cols-3', 4 => 'lg:grid-cols-4', 5 => 'lg:grid-cols-5'][$numbers] ?? null;
                @endphp
                {{-- Labels get room for two lines there, so the inputs of one line stay level. --}}
                <div @class(['grid grid-cols-1 gap-4 sm:grid-cols-2', $oneLine, 'lg:[&_label]:min-h-10' => $oneLine])>
                    @foreach ($fields as $parameter)
                        <div wire:key="{{ $keyPrefix }}-param-{{ $parameter->id }}" @class(['sm:col-span-2' => $parameter->type === 'select_multiple' || ($oneLine && $parameter->type !== 'number'), 'lg:col-span-full' => $oneLine && $parameter->type !== 'number'])>
                            @include('livewire.sellers.products.partials.parameter-field', ['parameter' => $parameter])
                        </div>
                    @endforeach
                </div>
            </fieldset>
        @endforeach
    </div>

</div>
