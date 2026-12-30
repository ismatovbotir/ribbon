{{--
    A banner the site draws from text: cobalt field, a motif for its theme,
    headline, subline and a button label. Used where an uploaded banner
    picture would be; `shape` picks the same proportions as that slot.
    All texts are escaped; the motif is fixed markup from this file.
--}}
@props(['banner', 'locale', 'shape' => 'hero', 'tag' => 'p'])

@php
    $headline = $banner->designText('headline', $locale);
    $subline = $banner->designText('subline', $locale);
    $cta = $banner->designText('cta', $locale);
    $theme = $banner->designTheme();
    $shapes = [
        // Home hero: tall on phones, a wide strip from md up (same as the picture slot).
        'hero' => 'aspect-[16/9] md:aspect-[4/1]',
        'strip' => 'aspect-[16/9] md:aspect-[3/1]',
        // Home secondary cards: the same 16:9 as their pictures.
        'card' => 'aspect-[16/9]',
    ];
    $grounds = [
        'plain' => 'from-cobalt-800 to-cobalt-600',
        'new_arrival' => 'from-cobalt-800 to-cobalt-600',
        'holiday' => 'from-cobalt-900 to-cobalt-600',
        'new_year' => 'from-graphite-900 to-cobalt-700',
        'navruz' => 'from-cobalt-900 to-cobalt-700',
    ];
@endphp

<div data-designed-banner="{{ $theme }}" {{ $attributes->class([$shapes[$shape] ?? $shapes['hero'], 'relative flex w-full items-center overflow-hidden bg-linear-to-r text-white', $grounds[$theme]]) }}>
    {{-- Motif: decoration only. --}}
    <svg viewBox="0 0 400 200" preserveAspectRatio="xMaxYMid slice" class="pointer-events-none absolute inset-y-0 right-0 h-full w-1/2" aria-hidden="true" focusable="false">
        @switch($theme)
            @case('new_year')
                <g fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" opacity=".55">
                    @foreach ([[300, 60, 26], [230, 140, 16], [360, 150, 20], [170, 50, 10], [120, 160, 8]] as [$x, $y, $r])
                        <g transform="translate({{ $x }} {{ $y }})">
                            @foreach ([0, 60, 120] as $angle)
                                <path transform="rotate({{ $angle }})" d="M0 -{{ $r }}V{{ $r }}M-{{ $r * 0.3 }} -{{ $r * 0.7 }}L0 -{{ $r * 0.45 }}L{{ $r * 0.3 }} -{{ $r * 0.7 }}M-{{ $r * 0.3 }} {{ $r * 0.7 }}L0 {{ $r * 0.45 }}L{{ $r * 0.3 }} {{ $r * 0.7 }}"/>
                            @endforeach
                        </g>
                    @endforeach
                </g>
                @break
            @case('navruz')
                <g opacity=".6">
                    <circle cx="330" cy="50" r="26" fill="#FACC15"/>
                    @foreach ([[230, 200, 70], [290, 200, 95], [350, 200, 60]] as [$x, $y, $h])
                        <path d="M{{ $x }} {{ $y }}V{{ $y - $h }}" stroke="#86EFAC" stroke-width="3" fill="none"/>
                        <path d="M{{ $x }} {{ $y - $h * 0.45 }}q-22 -6 -26 -30q22 4 26 30" fill="#86EFAC"/>
                        <path d="M{{ $x - 13 }} {{ $y - $h - 4 }}q0 -22 13 -30q13 8 13 30q-13 10 -26 0" fill="#fff"/>
                    @endforeach
                </g>
                @break
            @case('holiday')
                <g opacity=".6">
                    @foreach ([[250, 40, '#FACC15', 20], [320, 80, '#fff', -15], [210, 110, '#fff', 40], [360, 30, '#FACC15', 60], [290, 150, '#FACC15', -30], [370, 140, '#fff', 10], [170, 60, '#fff', 75], [230, 170, '#FACC15', 5]] as [$x, $y, $fill, $angle])
                        <rect x="{{ $x }}" y="{{ $y }}" width="14" height="6" rx="1" fill="{{ $fill }}" transform="rotate({{ $angle }} {{ $x }} {{ $y }})"/>
                    @endforeach
                    @foreach ([[190, 150], [340, 110], [270, 90]] as [$x, $y])
                        <circle cx="{{ $x }}" cy="{{ $y }}" r="4" fill="#fff"/>
                    @endforeach
                </g>
                @break
            @case('new_arrival')
                <g fill="#fff" opacity=".5">
                    @foreach ([[300, 70, 34], [220, 130, 18], [360, 150, 22], [180, 50, 10]] as [$x, $y, $r])
                        <path transform="translate({{ $x }} {{ $y }})" d="M0 -{{ $r }}Q{{ $r * 0.15 }} -{{ $r * 0.15 }} {{ $r }} 0Q{{ $r * 0.15 }} {{ $r * 0.15 }} 0 {{ $r }}Q-{{ $r * 0.15 }} {{ $r * 0.15 }} -{{ $r }} 0Q-{{ $r * 0.15 }} -{{ $r * 0.15 }} 0 -{{ $r }}Z"/>
                    @endforeach
                </g>
                @break
            @default
                {{-- Rolls seen from the side: the brand's own shape. --}}
                <g fill="none" stroke="#fff" opacity=".35">
                    @foreach ([[310, 100, 70], [200, 170, 40], [390, 20, 46]] as [$x, $y, $r])
                        <circle cx="{{ $x }}" cy="{{ $y }}" r="{{ $r }}" stroke-width="2"/>
                        <circle cx="{{ $x }}" cy="{{ $y }}" r="{{ $r * 0.72 }}" stroke-width="1"/>
                        <circle cx="{{ $x }}" cy="{{ $y }}" r="{{ $r * 0.3 }}" stroke-width="3"/>
                    @endforeach
                </g>
        @endswitch
    </svg>

    <div @class(['relative z-10 flex max-w-[78%] flex-col items-start gap-1.5 px-5 py-4', 'md:max-w-[62%] md:gap-2 md:px-20' => $shape !== 'card'])>
        <{{ $tag }} @class(['font-display text-xl leading-tight font-bold text-balance text-white', 'sm:text-2xl md:text-3xl' => $shape !== 'card'])>{{ $headline }}</{{ $tag }}>
        @if ($subline !== '')
            <p class="text-sm leading-snug text-white/90 md:text-base">{{ $subline }}</p>
        @endif
        @if ($cta !== '')
            {{-- White, not yellow: the yellow button is kept for the page's one main action. --}}
            <span class="mt-1 inline-flex min-h-9 items-center rounded-sm bg-white px-4 text-sm font-semibold text-cobalt-800">{{ $cta }}</span>
        @endif
    </div>
</div>
