{{--
    The category's fields in titled groups (Category::formGroups()), shared by
    the Create and Edit screens. For a drawn category (ribbons, labels) the
    form has two columns: the picture, and beside it every field of the
    category; the picture is redrawn as the fields are filled in.
    Expects $category, a $keyPrefix for wire:key, and the component's
    `picturePreview` and `previewName` computed properties.
--}}
@php
    $groups = $category->formGroups();
    $draws = \App\Support\ProductPicture::drawsCategory($category);
    $showLegend = $groups->count() > 1;
@endphp

{{-- A choice changed: the picture is drawn on the server, so ask for it again. --}}
<div @class(['grid grid-cols-1 gap-6', 'lg:grid-cols-[30%_minmax(0,1fr)]' => $draws]) @if ($draws) x-on:change.debounce.150ms="$wire.$refresh()" @endif>
    @if ($draws)
        {{-- Stays in view while the seller works down the fields beside it. --}}
        <aside class="mx-auto w-2/3 text-center sm:w-1/2 lg:sticky lg:top-4 lg:w-full lg:self-start" aria-live="polite">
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

    @if ($draws)
        {{-- Beside the picture each group is one line of fields, without a title, so the whole
             form is about as tall as the picture. A group's sizes (width, height, gap, labels in
             a row and their gap) keep a line to themselves; what is left of that group joins the
             next line. Names sit on the bottom of a shared height, so the inputs of a line stay
             level however a name wraps. --}}
        @php
            [$tickBoxes, $others] = $groups->flatten(1)->partition(fn ($parameter) => $parameter->isTickBox());
            $lines = [];
            $carry = collect();

            foreach ($groups as $fields) {
                $fields = $fields->reject(fn ($parameter) => $parameter->isTickBox());
                $numbers = $fields->where('type', 'number');

                if ($numbers->count() >= 4) {
                    $lines[] = $carry->concat($numbers)->values();
                    $carry = $fields->where('type', '!=', 'number')->values();
                } elseif ($carry->concat($fields)->isNotEmpty()) {
                    $lines[] = $carry->concat($fields)->values();
                    $carry = collect();
                }
            }

            if ($carry->isNotEmpty()) {
                $lines[] = $carry;
            }

            $columns = [1 => 'lg:grid-cols-4', 2 => 'lg:grid-cols-4', 3 => 'lg:grid-cols-4', 4 => 'lg:grid-cols-4', 5 => 'lg:grid-cols-5', 6 => 'lg:grid-cols-6'];
        @endphp

        <div class="space-y-2">
            @foreach ($lines as $line)
                <div @class(['grid grid-cols-2 gap-x-3 gap-y-2 sm:grid-cols-3', $columns[min(6, $line->count())], 'lg:[&_.field-name]:flex lg:[&_.field-name]:flex-wrap lg:[&_.field-name]:content-end lg:[&_.field-name]:gap-x-1',
                    // Five or six to a line are narrow: a long name takes three lines there.
                    $line->count() >= 5 ? 'lg:[&_.field-name]:min-h-15' : 'lg:[&_.field-name]:min-h-10'])>
                    @foreach ($line as $parameter)
                        <div wire:key="{{ $keyPrefix }}-param-{{ $parameter->id }}" @class(['col-span-full' => $parameter->type === 'select_multiple'])>
                            @include('livewire.sellers.products.partials.parameter-field', ['parameter' => $parameter])
                        </div>
                    @endforeach
                </div>
            @endforeach

            {{-- Every tick box, together on the last line. --}}
            @if ($tickBoxes->isNotEmpty())
                <div class="flex flex-wrap gap-x-10 gap-y-2">
                    @foreach ($tickBoxes as $parameter)
                        <div wire:key="{{ $keyPrefix }}-param-{{ $parameter->id }}">
                            @include('livewire.sellers.products.partials.parameter-field', ['parameter' => $parameter])
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    @else
        <div class="space-y-6">
            @foreach ($groups as $groupCode => $fields)
                @include('livewire.sellers.products.partials.spec-group', ['groupCode' => $groupCode, 'fields' => $fields])
            @endforeach
        </div>
    @endif
</div>
