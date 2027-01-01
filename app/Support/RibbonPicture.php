<?php

namespace App\Support;

use App\Models\CategoryParameter;
use App\Models\Product;

/**
 * A schematic 3D drawing of a thermal transfer ribbon, built from the product's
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
    private const THICKNESS = 0.01;

    /** Ink colour by the colour option's English name: [fill, edge, is it a light colour]. */
    private const COLOURS = [
        'black' => ['#1D1F22', '#000000', false], 'white' => ['#F6F6F2', '#B9B6AA', true], 'red' => ['#C62828', '#8E1C1C', false],
        'blue' => ['#1F4FA3', '#163A78', false], 'green' => ['#2E7D32', '#1F5A23', false], 'yellow' => ['#E9C21B', '#A88A0E', true],
        'silver' => ['#B9BDC3', '#8A8F96', true], 'gold' => ['#C9A227', '#94761B', true],
    ];

    private const LINE = '#71717A';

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

        return self::fromSpecs($specs);
    }

    /**
     * From specs already read (a saved product, or a form being filled in).
     * Null until the width is known.
     *
     * @param  array<string, array{label: string, text: string, en: string, number: ?float}>  $specs  by parameter code
     */
    public static function fromSpecs(array $specs): ?self
    {
        $width = $specs[CategoryParameter::CODE_RIBBON_WIDTH]['number'] ?? null;

        return $width !== null && $width > 0 ? new self($specs) : null;
    }

    /** Small square for product lists: the roll in 3D, with "110 mm × 300 m" under it. */
    public function thumb(string $class = 'size-full'): string
    {
        $size = $this->spec(CategoryParameter::CODE_RIBBON_WIDTH)['text'];

        if ($length = $this->spec(CategoryParameter::CODE_RIBBON_LENGTH)) {
            $size .= ' × '.$length['text'];
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 96 96" class="'.e($class).'" aria-hidden="true" focusable="false">'
            .$this->scene([6, 6, 90, 72])['svg']
            .'<text x="48" y="89" text-anchor="middle" font-size="8.5" fill="'.self::TEXT.'" '.self::FONT.'>'.e($size).'</text>'
            .'</svg>';
    }

    /** Large square for the product page: the roll in 3D with its dimensions. */
    public function detail(string $title, string $class = 'size-full'): string
    {
        $text = fn (float $x, float $y, string $value, string $anchor = 'middle', float $size = 13): string => '<text x="'.round($x, 1).'" y="'.round($y, 1).'" text-anchor="'.$anchor.'" font-size="'.$size.'" fill="'.self::TEXT.'" '.self::FONT.'>'.e($value).'</text>';
        $line = fn (array $a, array $b): string => '<path d="M'.round($a[0], 1).' '.round($a[1], 1).'L'.round($b[0], 1).' '.round($b[1], 1).'" stroke="'.self::LINE.'" stroke-width="1" fill="none"/>';
        $dimension = fn (array $a, array $b, string $label, float $labelY): string => $line($a, $b)
            .$line([$a[0], $a[1] - 5], [$a[0], $a[1] + 5])
            .$line([$b[0], $b[1] - 5], [$b[0], $b[1] + 5])
            .$text(($a[0] + $b[0]) / 2, $labelY, $label);

        $scene = $this->scene([40, 150, 330, 380]);
        $at = $scene['at'];

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 480 480" class="'.e($class).'" role="img" aria-label="'.e($title).'">'.$scene['svg'];

        $width = $this->spec(CategoryParameter::CODE_RIBBON_WIDTH);
        $y = $at(0, $scene['top'])[1] - 14;
        $svg .= $dimension([$at($scene['left'], 0)[0], $y], [$at($scene['right'], 0)[0], $y], $width['label'].' '.$width['text'], $y - 10);

        if ($coreWidth = $this->spec(CategoryParameter::CODE_RIBBON_CORE_WIDTH)) {
            $y = $at(0, $scene['bottom'])[1] + 16;
            $svg .= $dimension([$at($scene['coreLeft'], 0)[0], $y], [$at($scene['coreRight'], 0)[0], $y], $coreWidth['label'].' '.$coreWidth['text'], $y + 20);
        }

        foreach (array_values(array_filter([$this->spec(CategoryParameter::CODE_RIBBON_LENGTH), $this->spec(CategoryParameter::CODE_RIBBON_TYPE), $this->spec(CategoryParameter::CODE_RIBBON_COLOUR)])) as $i => $spec) {
            $svg .= $text(16, 28 + $i * 18, $i === 0 ? $spec['label'].' '.$spec['text'] : $spec['text'], 'start', $i === 0 ? 13 : 12);
        }

        if ($core = $this->spec(CategoryParameter::CODE_RIBBON_CORE)) {
            $hole = $at($scene['coreRight'], $scene['axis']);
            $notch = $this->spec(CategoryParameter::CODE_RIBBON_NOTCH);
            $svg .= $line($hole, [352, $hole[1] - 22])
                .$text(356, $hole[1] - 18, $core['label'].' ⌀ '.$core['text'], 'start', 12)
                .($notch ? $text(356, $hole[1] - 2, $notch['text'], 'start', 12) : '');
        }

        if ($ink = $this->spec(CategoryParameter::CODE_RIBBON_INK_SIDE)) {
            $svg .= $text(464, 28, $ink['label'].': '.$ink['text'], 'end', 12);
        }

        return $svg.'</svg>';
    }

    /**
     * The roll in 3D, fitted into a box [left, top, right, bottom]: lying on
     * its side and seen at an angle, to scale, in the ribbon's colour, the
     * core sticking out of both ends with the notch slot cut into them.
     * Same drawing as LabelStock's ribbon picture, so both sites show a
     * ribbon the same way.
     *
     * @param  array{0: float, 1: float, 2: float, 3: float}  $box
     * @return array{svg: string, at: \Closure, left: float, right: float, coreLeft: float, coreRight: float, top: float, bottom: float, axis: float}
     */
    private function scene(array $box): array
    {
        [$outer, $coreOuter, $coreInner] = $this->diameters();
        [$r, $rCore, $rHole] = [$outer / 2, $coreOuter / 2, $coreInner / 2];
        $width = max(10.0, min(330.0, (float) $this->spec(CategoryParameter::CODE_RIBBON_WIDTH)['number']));
        $coreWidth = max($width, min(360.0, (float) ($this->spec(CategoryParameter::CODE_RIBBON_CORE_WIDTH)['number'] ?? 0)));
        // Core past the ribbon on the far (left) and near (right) side. In the centre both are
        // equal and drawn at least 3 mm; pushed to one side, that side is nearly flush.
        $extra = $coreWidth - $width;
        $position = $extra >= 6 ? ($this->spec(CategoryParameter::CODE_RIBBON_POSITION)['en'] ?? 'centre') : 'centre';
        [$overLeft, $overRight] = match ($position) {
            'left' => [0.8, $extra - 0.8],
            'right' => [$extra - 0.8, 0.8],
            default => [max($extra / 2, 3.0), max($extra / 2, 3.0)],
        };
        $k = 0.38;                                     // end faces seen at an angle: ellipse rx = r × k
        [$fill, $edge, $light] = $this->colour();
        $notched = ($this->spec(CategoryParameter::CODE_RIBBON_NOTCH)['en'] ?? null) === 'notched';

        // Millimetres: the core's far (left) end starts at x = rCore × k, the roll's top is y = 0.
        $coreLeft = max($rCore * $k, $r * $k - $overLeft);
        [$left, $axis] = [$coreLeft + $overLeft, $r];
        [$right, $coreRight] = [$left + $width, $left + $width + $overRight];
        $totalWidth = max($coreRight + $rCore * $k, $right + $r * $k);
        $scale = min(($box[2] - $box[0]) / $totalWidth, ($box[3] - $box[1]) / (2 * $r));
        $dx = ($box[0] + $box[2]) / 2 - $totalWidth * $scale / 2;
        $dy = ($box[1] + $box[3]) / 2 - $r * $scale;

        $n = fn (float $v): string => (string) round($v, 2);
        $id = 'rp'.substr(md5(implode('|', [$width, $coreWidth, $position, $r, $rHole, $fill, (int) $notched, $scale])), 0, 8);
        $thin = 'vector-effect="non-scaling-stroke"';
        $slot = max(3.0, $rCore * 0.3);                // slot width, mm
        $depth = min(5.0, max($overLeft, 2.5));            // slot depth along the core, mm
        $tube = fn (float $from, float $to, float $radius, int $sweep): string => 'M'.$n($from).' '.$n($axis - $radius).'L'.$n($to).' '.$n($axis - $radius)
            .'A'.$n($radius * $k).' '.$n($radius).' 0 0 '.$sweep.' '.$n($to).' '.$n($axis + $radius).'L'.$n($from).' '.$n($axis + $radius);
        $ellipse = fn (float $x, float $radius, string $attributes): string => '<ellipse cx="'.$n($x).'" cy="'.$n($axis).'" rx="'.$n($radius * $k).'" ry="'.$n($radius).'" '.$attributes.'/>';
        $core = 'fill="#D8B483" stroke="#A9824F" stroke-width="1" '.$thin;
        $cut = 'fill="#FAFAFA" stroke="none"';

        $svg = '<defs>'
            .'<linearGradient id="'.$id.'s" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#fff" stop-opacity=".32"/><stop offset=".28" stop-color="#fff" stop-opacity=".07"/><stop offset=".72" stop-color="#000" stop-opacity=".06"/><stop offset="1" stop-color="#000" stop-opacity=".34"/></linearGradient>'
            .'<linearGradient id="'.$id.'h" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#5A4226"/><stop offset=".6" stop-color="#8A683C"/><stop offset="1" stop-color="#A9824F"/></linearGradient>'
            .'<radialGradient id="'.$id.'f" cx=".45" cy=".4" r=".7"><stop offset="0" stop-color="#fff" stop-opacity=".1"/><stop offset="1" stop-color="#000" stop-opacity=".12"/></radialGradient>'
            .'</defs>'
            .'<g transform="translate('.$n($dx).' '.$n($dy).') scale('.round($scale, 4).')">';

        // Core, far end (behind the ribbon).
        $far = $tube($left, $coreLeft, $rCore, 0).'Z';
        $svg .= '<path d="'.$far.'" '.$core.'/><path d="'.$far.'" fill="url(#'.$id.'s)"/>';

        if ($notched) {
            $svg .= '<rect x="'.$n($coreLeft - $rCore * $k - 0.3).'" y="'.$n($axis - $slot / 2).'" width="'.$n($depth + 0.3).'" height="'.$n($slot).'" '.$cut.'/>';
        }

        // The wound ribbon: body, then the near end face with its layers.
        $body = $tube($left, $right, $r, 1).'A'.$n($r * $k).' '.$n($r).' 0 0 1 '.$n($left).' '.$n($axis - $r).'Z';
        $svg .= '<path d="'.$body.'" fill="'.$fill.'" stroke="'.$edge.'" stroke-width="1" '.$thin.'/><path d="'.$body.'" fill="url(#'.$id.'s)"/>'
            .$ellipse($right, $r, 'fill="'.$fill.'" stroke="'.$edge.'" stroke-width="1" '.$thin)
            .$ellipse($right, $r, 'fill="url(#'.$id.'f)"');

        for ($i = 1; $i <= 4; $i++) {
            $svg .= $ellipse($right, $rCore + ($r - $rCore) * $i / 5, 'fill="none" stroke="'.($light ? 'rgba(0,0,0,.12)' : 'rgba(255,255,255,.16)').'" stroke-width=".8" '.$thin);
        }

        // Core, near end (in front of the ribbon face): tube, end ring, hole, slot.
        $near = $tube($right, $coreRight, $rCore, 1).'A'.$n($rCore * $k).' '.$n($rCore).' 0 0 1 '.$n($right).' '.$n($axis - $rCore).'Z';
        $svg .= '<path d="'.$near.'" '.$core.'/><path d="'.$near.'" fill="url(#'.$id.'s)"/>'
            .$ellipse($coreRight, $rCore, $core)
            .$ellipse($coreRight, $rHole, 'fill="url(#'.$id.'h)" stroke="#6E5230" stroke-width=".8" '.$thin);

        if ($notched) {
            // The slot runs along the horizontal diameter: the ring is cut at 3 o'clock (open) and at 9 o'clock (dark inside).
            $svg .= '<rect data-notch x="'.$n($coreRight + $rHole * $k - 0.1).'" y="'.$n($axis - $slot / 2).'" width="'.$n(($rCore - $rHole) * $k + 0.6).'" height="'.$n($slot).'" '.$cut.'/>'
                .'<rect data-notch x="'.$n($coreRight - $rCore * $k - 0.2).'" y="'.$n($axis - $slot / 2).'" width="'.$n(($rCore - $rHole) * $k + 0.3).'" height="'.$n($slot).'" fill="rgba(0,0,0,.45)"/>';
        }

        return [
            'svg' => $svg.'</g>',
            'at' => fn (float $x, float $y): array => [$x * $scale + $dx, $y * $scale + $dy],
            'left' => $left, 'right' => $right, 'coreLeft' => $coreLeft, 'coreRight' => $coreRight, 'top' => 0.0, 'bottom' => 2 * $r, 'axis' => $axis,
        ];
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
        $coreOuter = $inner + 5;   // core wall 2.5 mm
        $length = (float) ($this->spec(CategoryParameter::CODE_RIBBON_LENGTH)['number'] ?? 300);
        $length = max(10, min(1500, $length));

        return [sqrt(4 * $length * 1000 * self::THICKNESS / M_PI + $coreOuter ** 2), $coreOuter, $inner];
    }

    /**
     * @return array{0: string, 1: string, 2: bool}
     */
    private function colour(): array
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
