{{--
    Shared dynamic parameter-value field, reused by both the Create and
    Edit (Specifications section) screens — renders one input per
    CategoryParameter.type, bound to `parameterValues.{parameterId}`.
    Caller wraps each field in its own `wire:key`.
--}}
@php
    use App\Models\CategoryParameter;
    use App\Models\CategoryParameterOption;

    $locale = app()->getLocale();
    $fallbackLocale = config('ribbon.locales')[0];
    $label = $parameter->name[$locale] ?? $parameter->name[$fallbackLocale] ?? '';
    $errorKey = 'parameterValues.'.$parameter->id;
    $fieldId = 'param-'.$parameter->id;
    $model = 'parameterValues.'.$parameter->id;
    $optionLabel = fn ($option) => $option->value[$locale] ?? $option->value[$fallbackLocale] ?? '';
    $swatchOf = fn ($option) => preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $option->swatch) ? $option->swatch : null;

    // How this parameter is asked: set per parameter in the admin.
    $asButtons = $parameter->type === 'select_single' && $parameter->input_style === CategoryParameter::INPUT_BUTTONS;
    // A yes/no choice as one tick box: ticked is the first answer, empty the second.
    $asCheckbox = $parameter->isTickBox();
    // The tick box setting on anything but two answers falls back to buttons.
    $asButtons = $asButtons || ($parameter->type === 'select_single' && $parameter->input_style === CategoryParameter::INPUT_CHECKBOX && ! $asCheckbox);
    $asColourList = $parameter->type === 'select_single' && ! $asButtons && ! $asCheckbox && $parameter->options->contains(fn ($option) => $swatchOf($option) !== null);
    $isGroup = $parameter->type === 'select_multiple' || $asButtons || $asColourList || $asCheckbox || $parameter->isColour();
    $selectPlaceholder = \Illuminate\Support\Str::ucfirst(__('sellers.products.select_named', ['name' => mb_strtolower($label)]));

    $isCoreWidth = $parameter->code === CategoryParameter::CODE_RIBBON_CORE_WIDTH;
    $hint = $isCoreWidth ? __('sellers.products.core_width_hint') : null;
    // The core is never narrower than the ribbon, so the ribbon's width is shown in the empty field.
    $ribbonWidthId = $isCoreWidth
        ? CategoryParameter::where('category_id', $parameter->category_id)->where('code', CategoryParameter::CODE_RIBBON_WIDTH)->value('id')
        : null;
    // Ribbon position: always shown, but a choice only when the core is wider than the ribbon; otherwise Centre.
    $positionLock = null;
    if ($parameter->code === CategoryParameter::CODE_RIBBON_POSITION) {
        $sizeIds = CategoryParameter::where('category_id', $parameter->category_id)
            ->whereIn('code', [CategoryParameter::CODE_RIBBON_WIDTH, CategoryParameter::CODE_RIBBON_CORE_WIDTH])->pluck('id', 'code');
        $positionLock = 'Number($wire.parameterValues['.(int) $sizeIds[CategoryParameter::CODE_RIBBON_CORE_WIDTH].'] || 0) > Number($wire.parameterValues['.(int) $sizeIds[CategoryParameter::CODE_RIBBON_WIDTH].'] || 0)';
    }
    $textExample = $parameter->placeholder[$locale] ?? $parameter->placeholder[$fallbackLocale] ?? null;

    // Shown only when another answer is chosen (e.g. model names only for "Specific printer models").
    $dependsOn = $parameter->show_when_option_id
        ? CategoryParameterOption::whereKey($parameter->show_when_option_id)->value('category_parameter_id')
        : null;
@endphp

<div @if ($dependsOn) x-show="[].concat($wire.parameterValues[{{ $dependsOn }}] ?? []).map(String).includes('{{ $parameter->show_when_option_id }}')" x-cloak @endif>
    {{-- A group of controls gets a plain heading referenced by aria-labelledby.
         Single controls get a <label for>. --}}
    <{{ $isGroup ? 'p' : 'label' }} id="{{ $fieldId }}-label" @unless ($isGroup) for="{{ $fieldId }}" @endunless class="field-name mb-1 block text-sm font-medium text-text-primary">
        {{ $label }}
        @if ($parameter->is_required)
            <span class="text-danger-600">*</span>
        @endif
        @if ($parameter->type === 'number' && $parameter->unit)
            <span class="text-xs font-normal text-text-muted">({{ $parameter->unit }})</span>
        @endif
    </{{ $isGroup ? 'p' : 'label' }}>

    @if ($parameter->isColour())
        {{-- Our own colour picker: a click picks, a double click picks and closes.
             The code it gives (#RRGGBB) is what is saved. --}}
        <div class="relative flex h-control items-center gap-2"
            x-data="colourPicker(() => $wire.parameterValues[{{ $parameter->id }}], (code) => { $wire.parameterValues[{{ $parameter->id }}] = code; $dispatch('change') })"
            x-on:keydown.escape.stop="close(); $refs.trigger.focus()"
            x-on:click.outside="close()">
            <button type="button" x-ref="trigger" id="{{ $fieldId }}" aria-labelledby="{{ $fieldId }}-label" aria-haspopup="dialog" x-bind:aria-expanded="open"
                x-on:click="toggle()"
                @class(['h-9 w-12 shrink-0 cursor-pointer rounded-sm border bg-surface p-0.5', 'border-danger-500' => $errors->has($errorKey), 'border-border-input' => ! $errors->has($errorKey)])>
                <span class="block h-full w-full rounded-xs border border-border" x-bind:style="{ backgroundColor: $wire.parameterValues[{{ $parameter->id }}] || '#FFFFFF' }"></span>
            </button>
            <span class="font-mono text-xs text-text-secondary" x-text="$wire.parameterValues[{{ $parameter->id }}] || ''"></span>
            @unless ($parameter->is_required)
                <button type="button" x-show="$wire.parameterValues[{{ $parameter->id }}]" x-cloak x-on:click="$wire.parameterValues[{{ $parameter->id }}] = null; $dispatch('change')" class="text-xs text-text-secondary underline hover:text-text-primary">{{ __('sellers.products.clear_choice') }}</button>
            @endunless

            <div x-show="open" x-cloak x-transition.opacity role="dialog" aria-labelledby="{{ $fieldId }}-label"
                class="absolute left-0 top-full z-dropdown mt-1 w-56 rounded-md border border-border bg-surface p-3 shadow-lg">
                {{-- Saturation left to right, brightness top to bottom. --}}
                <div x-ref="area" tabindex="0" role="slider" aria-label="{{ __('sellers.products.colour_shade') }}" x-bind:aria-valuetext="hex"
                    class="relative h-36 w-full cursor-crosshair touch-none rounded-sm border border-border"
                    x-bind:style="{ background: `linear-gradient(to top, #000, transparent), linear-gradient(to right, #fff, ${hueColour})` }"
                    x-on:pointerdown="dragging = true; $el.setPointerCapture($event.pointerId); pick($event)"
                    x-on:pointermove="dragging && pick($event)"
                    x-on:pointerup="dragging = false; done()"
                    x-on:pointercancel="dragging = false"
                    x-on:dblclick="pick($event); close(); $refs.trigger.focus()"
                    x-on:keydown.left.prevent="nudge(-0.02, 0)" x-on:keydown.right.prevent="nudge(0.02, 0)"
                    x-on:keydown.up.prevent="nudge(0, 0.02)" x-on:keydown.down.prevent="nudge(0, -0.02)"
                    x-on:keydown.enter.prevent="commit(); done(); close(); $refs.trigger.focus()">
                    <span class="pointer-events-none absolute h-3 w-3 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-white ring-1 ring-black/60"
                        x-bind:style="{ left: (s * 100) + '%', top: ((1 - v) * 100) + '%', backgroundColor: hex }"></span>
                </div>
                <input type="range" min="0" max="359" step="1" aria-label="{{ __('sellers.products.colour_hue') }}"
                    x-model.number="h" x-on:input="commit()" x-on:dblclick="commit(); close(); $refs.trigger.focus()"
                    class="colour-hue mt-3 block h-3 w-full cursor-pointer appearance-none rounded-full">
                <input type="text" inputmode="text" maxlength="7" spellcheck="false" aria-label="{{ __('sellers.products.colour_code') }}"
                    x-bind:value="hex" x-on:change.stop="typed($event.target.value); done()" x-on:keydown.enter.prevent="typed($event.target.value); done(); close(); $refs.trigger.focus()"
                    class="mt-3 block h-8 w-full rounded-sm border border-border-input bg-surface px-2 font-mono text-xs text-text-primary">
                <p class="mt-2 text-xs text-text-muted">{{ __('sellers.products.colour_double_click') }}</p>
            </div>
        </div>
    @elseif ($parameter->type === 'text')
        <x-input id="{{ $fieldId }}" type="text" wire:model.blur="{{ $model }}" :placeholder="$textExample" :error="$errors->has($errorKey)" />
    @elseif ($parameter->type === 'number')
        <x-input id="{{ $fieldId }}" type="number" step="any" wire:model.blur="{{ $model }}" :error="$errors->has($errorKey)"
            :min="$parameter->minimum()"
            :max="$parameter->max_value !== null ? $parameter->max_value + 0 : null"
            :x-bind:placeholder="$ribbonWidthId ? '$wire.parameterValues['.$ribbonWidthId.'] || \'\'' : null"
            :x-bind:min="$ribbonWidthId ? '$wire.parameterValues['.$ribbonWidthId.'] || null' : null"
            :aria-describedby="$hint ? $fieldId.'-hint' : null" />
        @if ($hint)
            <p id="{{ $fieldId }}-hint" class="mt-1 text-xs text-text-muted">{{ $hint }}</p>
        @elseif ($parameter->min_value !== null && $parameter->max_value !== null)
            <p class="mt-1 text-xs text-text-muted">{{ str_replace(' .', '.', __('sellers.products.range_value_hint', ['min' => $parameter->min_value + 0, 'max' => $parameter->max_value + 0, 'unit' => $parameter->unit])) }}</p>
        @elseif ($parameter->max_value !== null)
            <p class="mt-1 text-xs text-text-muted">{{ __('sellers.products.max_value_hint', ['max' => $parameter->max_value + 0, 'unit' => $parameter->unit]) }}</p>
        @elseif ($parameter->min_value !== null)
            <p class="mt-1 text-xs text-text-muted">{{ __('sellers.products.min_value_hint', ['min' => $parameter->min_value + 0, 'unit' => $parameter->unit]) }}</p>
        @endif
    @elseif ($asCheckbox)
        @php [$yes, $no] = [$parameter->options->values()[0]->id, $parameter->options->values()[1]->id]; @endphp
        {{-- The box itself carries the field's name; the answer beside it says what a tick means. --}}
        <label class="flex min-h-10 items-center gap-2 text-sm text-text-primary">
            <input type="checkbox" id="{{ $fieldId }}" aria-labelledby="{{ $fieldId }}-label"
                x-bind:checked="String($wire.parameterValues[{{ $parameter->id }}] ?? '') === '{{ $yes }}'"
                x-on:change="$wire.parameterValues[{{ $parameter->id }}] = $event.target.checked ? {{ $yes }} : {{ $no }}"
                class="h-4 w-4 rounded-xs border-border-strong accent-accent-600">
            {{ $optionLabel($parameter->options->values()[0]) }}
        </label>
    @elseif ($asButtons)
        {{-- Real radio inputs, drawn as buttons: all answers visible, one click. --}}
        <div role="radiogroup" aria-labelledby="{{ $fieldId }}-label" class="flex flex-wrap gap-2">
            @foreach ($parameter->options as $option)
                <label class="relative">
                    <input type="radio" name="{{ $fieldId }}" value="{{ $option->id }}" wire:model="{{ $model }}" class="peer sr-only">
                    <span @class([
                        'flex min-h-10 cursor-pointer items-center gap-2 rounded-sm border px-3 text-sm font-medium text-text-primary',
                        'peer-checked:border-accent-700 peer-checked:bg-accent-50 peer-checked:text-accent-800 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-accent-700 hover:bg-surface-hover',
                        'border-danger-500' => $errors->has($errorKey),
                        'border-border-input' => ! $errors->has($errorKey),
                    ])>
                        @if ($swatchOf($option))
                            <span class="size-3.5 shrink-0 rounded-full border border-border-strong" style="background-color: {{ $swatchOf($option) }}"></span>
                        @endif
                        {{ $optionLabel($option) }}
                    </span>
                </label>
            @endforeach
            @unless ($parameter->is_required)
                <button type="button" x-show="$wire.parameterValues[{{ $parameter->id }}]" x-on:click="$wire.parameterValues[{{ $parameter->id }}] = null; $dispatch('change')" class="min-h-10 px-2 text-xs text-text-secondary underline hover:text-text-primary">{{ __('sellers.products.clear_choice') }}</button>
            @endunless
        </div>
    @elseif ($asColourList)
        {{-- A list with a colour dot next to each name (a native select can't draw one). --}}
        @php
            $colourOptions = $parameter->options->map(fn ($option) => ['id' => (string) $option->id, 'label' => $optionLabel($option), 'swatch' => $swatchOf($option)])->values();
        @endphp
        <div class="relative" x-data="{ open: false, options: @js($colourOptions), get current() { return this.options.find(o => o.id === String($wire.parameterValues[{{ $parameter->id }}] ?? '')) } }" x-on:keydown.escape="open = false" x-on:click.outside="open = false">
            <button type="button" id="{{ $fieldId }}" aria-haspopup="listbox" aria-labelledby="{{ $fieldId }}-label {{ $fieldId }}" x-bind:aria-expanded="open" x-on:click="open = ! open"
                @class(['flex h-control w-full items-center gap-2 rounded-sm border bg-surface px-3 text-left text-sm text-text-primary', 'border-danger-500' => $errors->has($errorKey), 'border-border-input' => ! $errors->has($errorKey)])>
                <span class="size-3.5 shrink-0 rounded-full border border-border-strong" x-show="current && current.swatch" x-bind:style="current && current.swatch ? 'background-color:' + current.swatch : ''"></span>
                <span class="min-w-0 flex-1 truncate" x-text="current ? current.label : @js($selectPlaceholder)" x-bind:class="current ? '' : 'text-text-muted'">{{ $selectPlaceholder }}</span>
                <span aria-hidden="true" class="text-text-secondary">▾</span>
            </button>
            <ul x-show="open" x-cloak role="listbox" aria-labelledby="{{ $fieldId }}-label" class="absolute z-(--z-dropdown) mt-1 max-h-72 w-full overflow-y-auto rounded-sm border border-border-strong bg-surface py-1 shadow-md">
                <template x-for="option in options" x-bind:key="option.id">
                    <li role="option" x-bind:aria-selected="current && current.id === option.id">
                        <button type="button" x-on:click="$wire.parameterValues[{{ $parameter->id }}] = option.id; open = false; $dispatch('change')" class="flex min-h-10 w-full items-center gap-2 px-3 text-left text-sm text-text-primary hover:bg-surface-hover" x-bind:class="current && current.id === option.id ? 'bg-accent-50 font-semibold' : ''">
                            <span class="size-3.5 shrink-0 rounded-full border border-border-strong" x-bind:style="option.swatch ? 'background-color:' + option.swatch : 'background: repeating-linear-gradient(45deg, #fff 0 3px, #d4d4d8 3px 6px)'"></span>
                            <span x-text="option.label"></span>
                        </button>
                    </li>
                </template>
            </ul>
        </div>
    @elseif ($parameter->type === 'select_single')
        <x-select id="{{ $fieldId }}" wire:model="{{ $model }}" :error="$errors->has($errorKey)"
            :x-bind:disabled="$positionLock ? '! ('.$positionLock.')' : null"
            :x-effect="$positionLock ? 'if (! ('.$positionLock.') && String($wire.parameterValues['.$parameter->id.'] ?? \'\') !== \''.$parameter->centreOptionId().'\') { $wire.parameterValues['.$parameter->id.'] = \''.(int) $parameter->centreOptionId().'\'; $nextTick(() => { $el.value = \''.(int) $parameter->centreOptionId().'\' }); $dispatch(\'change\') }' : null">
            {{-- The position has exactly its three choices, no empty one. --}}
            @unless ($positionLock)
                <option value="">{{ $selectPlaceholder }}</option>
            @endunless
            @foreach ($parameter->options as $option)
                <option value="{{ $option->id }}">{{ $optionLabel($option) }}</option>
            @endforeach
        </x-select>
    @elseif ($parameter->type === 'select_multiple')
        <div role="group" aria-labelledby="{{ $fieldId }}-label" class="flex flex-wrap gap-x-4 gap-y-2 rounded-sm border border-border p-3">
            @foreach ($parameter->options as $option)
                <label class="flex items-center gap-2 text-sm text-text-primary">
                    <input
                        type="checkbox"
                        value="{{ $option->id }}"
                        wire:model="{{ $model }}"
                        class="h-4 w-4 rounded-xs border-border-strong accent-accent-600"
                    >
                    {{ $optionLabel($option) }}
                </label>
            @endforeach
        </div>
    @endif

    @error($errorKey)
        <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
    @enderror
    @error($errorKey.'.*')
        <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
    @enderror
</div>
