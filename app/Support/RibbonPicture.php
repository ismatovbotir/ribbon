<?php

namespace App\Support;

use App\Models\CategoryParameter;
use App\Models\Product;

/**
 * A schematic drawing of a thermal transfer ribbon, built from the product's
 * own parameters: width, length, core, core width, notch, ink side, colour.
 * Used only when the seller uploaded no photo. It is a drawing, never a
 * photo: the product page says so under it.
 *
 * Parameters are found by their stable code, options by their English value,
 * so anything unknown is simply left out of the drawing.
 */
class RibbonPicture
{
    /** Film plus ink, in mm: only for the roll's drawn diameter, never shown as a number. */
    private const THICKNESS = 0.0075;

    private const COLOURS = [
        'black' => '#27272A', 'white' => '#F4F4F5', 'red' => '#DC2626', 'blue' => '#2563EB', 'green' => '#16A34A',
        'yellow' => '#FACC15', 'silver' => '#A1A1AA', 'gold' => '#CA8A04',
    ];

    private const LINE = '#71717A';

    private const CORE = '#E4E4E7';

    private const TEXT = '#3F3F46';

    private const FONT = "font-family=\"'IBM Plex Mono', ui-monospace, monospace\"";

    /**
     * @param  array<string, array{label: string, text: string, en: string, number: ?float}>  $specs  by parameter code
     */
    private function __construct(private array $specs) {}

    /**
     * Null when the product has photos, or isn't a ribbon with a known width.
     * Expects images and parameterValues (with categoryParameter and
     * options.categoryParameterOption) to be loaded, as every storefront list does.
     */
    public static function for(Product $product): ?self
    {
        if ($product->images->isNotEmpty()) {
            return null;
        }

        $locale = app()->getLocale();
        $fallback = config('ribbon.locales')[0];
        $specs = [];

        foreach ($product->parameterValues as $value) {
            $parameter = $value->categoryParameter;

            if (! $parameter || ! in_array($parameter->code, CategoryParameter::RIBBON_PICTURE_CODES, true)) {
                continue;
            }

            $option = $value->options->first()?->categoryParameterOption;
            $number = $value->value_number !== null ? (float) $value->value_number : null;
            $text = $number !== null
                ? ((string) ($number + 0)).($parameter->unit ? ' '.$parameter->unit : '')
                : (string) ($option?->value[$locale] ?? $option?->value[$fallback] ?? '');

            if ($text === '') {
                continue;
            }

            $specs[$parameter->code] = [
                'label' => (string) ($parameter->name[$locale] ?? $parameter->name[$fallback] ?? ''),
                'text' => $text,
                'en' => mb_strtolower(trim((string) ($option?->value['en'] ?? ''))),
                'number' => $number,
            ];
        }

        $width = $specs[CategoryParameter::CODE_RIBBON_WIDTH]['number'] ?? null;

        return $width !== null && $width > 0 ? new self($specs) : null;
    }

    /** Small square for product lists: the roll, with "110 mm × 300 m" under it. */
    public function thumb(string $class = 'size-full'): string
    {
        [$outer, $coreOuter, $coreInner] = $this->diameters();
        $scale = 0.95;
        $r = max(14, min(32, $outer / 2 * $scale));
        $size = $this->spec(CategoryParameter::CODE_RIBBON_WIDTH)['text'];

        if ($length = $this->spec(CategoryParameter::CODE_RIBBON_LENGTH)) {
            $size .= ' × '.$length['text'];
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 96 96" class="'.e($class).'" aria-hidden="true" focusable="false">'
            .$this->roll(46, 40, $r, max(4.5, min($r * 0.6, $coreOuter / 2 * $scale)), max(3, min($r * 0.45, $coreInner / 2 * $scale)), 12, 1.4)
            .'<text x="48" y="89" text-anchor="middle" font-size="8.5" fill="'.self::TEXT.'" '.self::FONT.'>'.e($size).'</text>'
            .'</svg>';
    }

    /** Large square for the product page: side view and front view with dimensions. */
    public function detail(string $title, string $class = 'size-full'): string
    {
        [$outer, $coreOuter, $coreInner] = $this->diameters();
        $width = $this->spec(CategoryParameter::CODE_RIBBON_WIDTH);
        $coreWidth = $this->spec(CategoryParameter::CODE_RIBBON_CORE_WIDTH);
        $shownCoreWidth = max($width['number'], $coreWidth['number'] ?? 0);

        $scale = min(300 / $shownCoreWidth, 150 / $outer, 3);
        $r = $outer * $scale / 2;
        $rCoreOuter = $coreOuter * $scale / 2;
        $rCoreInner = $coreInner * $scale / 2;
        [$cx, $sideY, $frontY] = [240, 125, 345];
        $text = fn (float $x, float $y, string $value, string $anchor = 'middle', float $size = 13): string => '<text x="'.round($x, 1).'" y="'.round($y, 1).'" text-anchor="'.$anchor.'" font-size="'.$size.'" fill="'.self::TEXT.'" '.self::FONT.'>'.e($value).'</text>';
        $line = fn (float $x1, float $y1, float $x2, float $y2): string => '<path d="M'.round($x1, 1).' '.round($y1, 1).'L'.round($x2, 1).' '.round($y2, 1).'" stroke="'.self::LINE.'" stroke-width="1" fill="none"/>';

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 480 480" class="'.e($class).'" role="img" aria-label="'.e($title).'">';

        // Side view: the roll, its core and notches, and the tail that shows the ink side.
        $svg .= $this->roll($cx, $sideY, $r, $rCoreOuter, $rCoreInner, 70, 2.5);

        if ($core = $this->spec(CategoryParameter::CODE_RIBBON_CORE)) {
            $notch = $this->spec(CategoryParameter::CODE_RIBBON_NOTCH);
            $svg .= $line($cx - $rCoreInner * 0.7, $sideY - $rCoreInner * 0.7, $cx - $r - 18, $sideY - $r + 4)
                .$text($cx - $r - 22, $sideY - $r + 2, $core['label'].' ⌀ '.$core['text'], 'end')
                .($notch ? $text($cx - $r - 22, $sideY - $r + 19, $notch['text'], 'end', 12) : '');
        }

        $rightLabels = array_filter([$this->spec(CategoryParameter::CODE_RIBBON_LENGTH), $this->spec(CategoryParameter::CODE_RIBBON_TYPE), $this->spec(CategoryParameter::CODE_RIBBON_COLOUR)]);

        if ($rightLabels) {
            $svg .= $line($cx + ($r + $rCoreOuter) / 2 * 0.7, $sideY - ($r + $rCoreOuter) / 2 * 0.7, $cx + $r + 18, $sideY - $r + 4);

            foreach (array_values($rightLabels) as $i => $spec) {
                $svg .= $text($cx + $r + 22, $sideY - $r + 2 + $i * 17, $i === 0 ? $spec['label'].' '.$spec['text'] : $spec['text'], 'start', $i === 0 ? 13 : 12);
            }
        }

        if ($ink = $this->spec(CategoryParameter::CODE_RIBBON_INK_SIDE)) {
            $svg .= $text($cx + $r + 74, $sideY + $r + 20, $ink['label'].': '.$ink['text'], 'end', 12);
        }

        // Front view: ribbon width against the core width.
        $half = $width['number'] * $scale / 2;
        $coreHalf = $shownCoreWidth * $scale / 2;
        $svg .= '<rect x="'.round($cx - $coreHalf, 1).'" y="'.round($frontY - $rCoreOuter, 1).'" width="'.round($coreHalf * 2, 1).'" height="'.round($rCoreOuter * 2, 1).'" fill="'.self::CORE.'" stroke="'.self::LINE.'" stroke-width="1"/>'
            .'<rect x="'.round($cx - $half, 1).'" y="'.round($frontY - $r, 1).'" width="'.round($half * 2, 1).'" height="'.round($r * 2, 1).'" rx="2" fill="'.$this->colour().'" stroke="'.self::LINE.'" stroke-width="1"/>'
            .'<rect x="'.round($cx - $half, 1).'" y="'.round($frontY - $r * 0.72, 1).'" width="'.round($half * 2, 1).'" height="'.round($r * 0.2, 1).'" fill="#FFFFFF" opacity="0.14"/>';

        $dimension = function (float $y, float $halfWidth, string $label, float $labelY) use ($cx, $line, $text): string {
            return $line($cx - $halfWidth, $y, $cx + $halfWidth, $y)
                .$line($cx - $halfWidth, $y - 5, $cx - $halfWidth, $y + 5)
                .$line($cx + $halfWidth, $y - 5, $cx + $halfWidth, $y + 5)
                .$text($cx, $labelY, $label);
        };

        $svg .= $dimension($frontY + $r + 16, $half, $width['label'].' '.$width['text'], $frontY + $r + 36);

        if ($coreWidth) {
            $svg .= $dimension($frontY - $r - 14, $coreHalf, $coreWidth['label'].' '.$coreWidth['text'], $frontY - $r - 22);
        }

        return $svg.'</svg>';
    }

    /**
     * The roll seen from the side, with a tail leaving at the bottom to the right.
     * The ink line runs under the film for OUT (ink on the outside) and over it for IN.
     */
    private function roll(float $cx, float $cy, float $r, float $rCoreOuter, float $rCoreInner, float $tail, float $stroke): string
    {
        $colour = $this->colour();
        $ink = $this->spec(CategoryParameter::CODE_RIBBON_INK_SIDE)['en'] ?? null;
        $n = fn (float $v): float => round($v, 1);
        $y = $cy + $r;

        $svg = '<path d="M'.$n($cx).' '.$n($y - $stroke / 2).'H'.$n($cx + $r + $tail).'" stroke="'.self::LINE.'" stroke-width="'.$stroke.'" fill="none"/>';

        if ($ink === 'in' || $ink === 'out') {
            $inkY = $ink === 'out' ? $y + $stroke / 2 : $y - $stroke * 1.5;
            $svg .= '<path d="M'.$n($cx).' '.$n($inkY).'H'.$n($cx + $r + $tail).'" stroke="'.$colour.'" stroke-width="'.$stroke.'" fill="none"/>';
        }

        $svg .= '<circle cx="'.$n($cx).'" cy="'.$n($cy).'" r="'.$n($r).'" fill="'.$colour.'" stroke="'.self::LINE.'" stroke-width="1"/>';

        foreach ([0.86, 0.72] as $ring) {
            $ringR = $rCoreOuter + ($r - $rCoreOuter) * $ring;
            $svg .= '<circle cx="'.$n($cx).'" cy="'.$n($cy).'" r="'.$n($ringR).'" fill="none" stroke="#FFFFFF" stroke-opacity="0.22" stroke-width="1"/>';
        }

        $svg .= '<circle cx="'.$n($cx).'" cy="'.$n($cy).'" r="'.$n($rCoreOuter).'" fill="'.self::CORE.'" stroke="'.self::LINE.'" stroke-width="1"/>'
            .'<circle cx="'.$n($cx).'" cy="'.$n($cy).'" r="'.$n($rCoreInner).'" fill="#FFFFFF" stroke="'.self::LINE.'" stroke-width="1"/>';

        if (($this->spec(CategoryParameter::CODE_RIBBON_NOTCH)['en'] ?? null) === 'notched') {
            $wall = $rCoreOuter - $rCoreInner;
            $h = max(2, $rCoreInner * 0.5);

            foreach ([-1, 1] as $side) {
                $x = $side < 0 ? $cx - $rCoreOuter - 0.5 : $cx + $rCoreInner - 0.5;
                $svg .= '<rect x="'.$n($x).'" y="'.$n($cy - $h / 2).'" width="'.$n($wall + 1).'" height="'.$n($h).'" fill="#FFFFFF" stroke="'.self::LINE.'" stroke-width="0.8"/>';
            }
        }

        return $svg;
    }

    /**
     * Outer, core outer and core inner diameters in mm. The outer one is an
     * estimate from the length, only to draw a longer roll bigger.
     *
     * @return array{0: float, 1: float, 2: float}
     */
    private function diameters(): array
    {
        $inches = (float) ($this->spec(CategoryParameter::CODE_RIBBON_CORE)['en'] ?? 0);
        $inches = $inches > 0 && $inches <= 3 ? $inches : 1.0;
        $inner = $inches * 25.4;
        $coreOuter = $inner + ($inches < 1 ? 6 : 8);
        $length = (float) ($this->spec(CategoryParameter::CODE_RIBBON_LENGTH)['number'] ?? 300);
        $length = max(10, min(1500, $length));

        return [sqrt(4 * $length * 1000 * self::THICKNESS / M_PI + $coreOuter ** 2), $coreOuter, $inner];
    }

    private function colour(): string
    {
        return self::COLOURS[$this->spec(CategoryParameter::CODE_RIBBON_COLOUR)['en'] ?? 'black'] ?? self::COLOURS['black'];
    }

    /**
     * @return array{label: string, text: string, en: string, number: ?float}|null
     */
    private function spec(string $code): ?array
    {
        return $this->specs[$code] ?? null;
    }
}
