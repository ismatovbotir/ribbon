<?php

namespace App\Support;

use App\Models\CategoryParameter;
use App\Models\Product;

/**
 * A schematic 3D drawing of a roll of labels, built from the product's own
 * parameters. Two kinds:
 *
 *  - TT labels: the roll with a strip of liner coming off it, the labels on
 *    the strip to scale (width, height, gap, labels in a row and the gap
 *    between them, black mark, liner colour).
 *  - Textile labels: the roll with a plain strip of the tape in its colour.
 *
 * Used only when the seller uploaded no photo. It is a drawing, never a
 * photo: the product page says so under it. Parameters are found by their
 * stable code, options by their English value, so anything unknown is
 * simply left out of the drawing.
 */
class LabelPicture
{
    /** Liner plus label, in mm: only for the roll's drawn diameter, never shown as a number. */
    private const THICKNESS = 0.15;

    /**
     * Typical thickness of one wound layer in mm, by the material's English
     * name: face stock, adhesive and liner for labels, the tape alone for
     * textile. Averages from makers' data sheets; they only size the drawing.
     */
    private const THICKNESSES = [
        'vellum' => 0.16, 'coated paper (semi-gloss)' => 0.15, 'pp' => 0.14, 'pet' => 0.12, 'polyimide' => 0.11,
        'nylon taffeta' => 0.11, 'polyester satin' => 0.16, 'polyester taffeta' => 0.12, 'acetate satin' => 0.15,
        'cotton' => 0.25, 'non-woven' => 0.2, 'tyvek' => 0.17, 'tpu / silicone-feel' => 0.3,
    ];

    /** A roll is never wound solid: winding tension leaves about this much air between layers. */
    private const WINDING_SLACK = 1.06;

    /** Liner colour by the option's English name: [fill, edge]. */
    private const LINERS = [
        'white' => ['#F4F2EA', '#BDB8A8'], 'yellow' => ['#F2D64B', '#B79C1F'], 'blue' => ['#7FA8D9', '#4F7DB3'],
        'transparent' => ['#E8EEF2', '#A9B6C0'],
    ];

    /** Textile tape colour by the option's English name: [fill, edge]. */
    private const TAPES = [
        'white' => ['#F7F7F4', '#BDBDB4'], 'black' => ['#26282B', '#000000'], 'ivory' => ['#F1E9D2', '#BFB48F'],
        'cream' => ['#F1E9D2', '#BFB48F'], 'beige' => ['#E3D3B4', '#AE9B73'], 'red' => ['#C62828', '#8E1C1C'],
        'blue' => ['#1F4FA3', '#163A78'], 'green' => ['#2E7D32', '#1F5A23'], 'yellow' => ['#E9C21B', '#A88A0E'],
        'silver' => ['#B9BDC3', '#8A8F96'], 'gold' => ['#C9A227', '#94761B'],
    ];

    private const LINE = '#71717A';

    private const TEXT = '#3F3F46';

    private const FONT = "font-family=\"'IBM Plex Mono', ui-monospace, monospace\"";

    /**
     * @param  array<string, array{label: string, text: string, en: string, number: ?float}>  $specs  by parameter code
     */
    private function __construct(private array $specs, private bool $textile) {}

    /**
     * Null when the product has photos, or isn't a label with a known width
     * (and, for TT labels, height). Expects images and parameterValues (with
     * categoryParameter and options.categoryParameterOption) to be loaded.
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

            if (! $parameter || ! in_array($parameter->code, CategoryParameter::LABEL_PICTURE_CODES, true)) {
                continue;
            }

            $option = $value->options->first()?->categoryParameterOption;
            $number = $value->value_number !== null ? (float) $value->value_number : null;
            $text = $number !== null
                ? ((string) ($number + 0)).($parameter->unit ? ' '.$parameter->unit : '')
                : (string) ($option?->value[$locale] ?? $option?->value[$fallback] ?? '');

            // A picked colour: only a well-formed code ever reaches the drawing.
            if ($parameter->isColour() && preg_match(CategoryParameter::COLOUR_PATTERN, (string) $value->value_text)) {
                $text = (string) $value->value_text;
            }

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
     * Null until the width is known (and, for TT labels, the height).
     *
     * @param  array<string, array{label: string, text: string, en: string, number: ?float}>  $specs  by parameter code
     */
    public static function fromSpecs(array $specs): ?self
    {
        if (($specs[CategoryParameter::CODE_TEXTILE_WIDTH]['number'] ?? 0) > 0) {
            return new self($specs, true);
        }

        $width = $specs[CategoryParameter::CODE_LABEL_WIDTH]['number'] ?? 0;
        $height = $specs[CategoryParameter::CODE_LABEL_HEIGHT]['number'] ?? 0;

        return $width > 0 && $height > 0 ? new self($specs, false) : null;
    }

    /** "100 × 150 mm" for labels, "25 mm × 200 m" for textile tape. */
    private function sizeText(): string
    {
        if ($this->textile) {
            $length = $this->spec(CategoryParameter::CODE_TEXTILE_LENGTH);

            return $this->spec(CategoryParameter::CODE_TEXTILE_WIDTH)['text'].($length ? ' × '.$length['text'] : '');
        }

        return ($this->spec(CategoryParameter::CODE_LABEL_WIDTH)['number'] + 0).' × '.$this->spec(CategoryParameter::CODE_LABEL_HEIGHT)['text'];
    }

    /** Small square for product lists: the roll, with its size under it. */
    public function thumb(string $class = 'size-full'): string
    {
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 96 96" class="'.e($class).'" aria-hidden="true" focusable="false">'
            .$this->scene([8, 5, 88, 74])['svg']
            .($this->rfid() ? $this->rfidSign(3, 3, 0.5) : '')
            .'<text x="48" y="89" text-anchor="middle" font-size="8.5" fill="'.self::TEXT.'" '.self::FONT.'>'.e($this->sizeText()).'</text>'
            .'</svg>';
    }

    /** Large square for the product page: the roll with its dimensions. */
    public function detail(string $title, string $class = 'size-full'): string
    {
        $text = fn (float $x, float $y, string $value, string $anchor = 'middle', float $size = 13): string => '<text x="'.round($x, 1).'" y="'.round($y, 1).'" text-anchor="'.$anchor.'" font-size="'.$size.'" fill="'.self::TEXT.'" '.self::FONT.'>'.e($value).'</text>';
        $line = fn (array $a, array $b): string => '<path d="M'.round($a[0], 1).' '.round($a[1], 1).'L'.round($b[0], 1).' '.round($b[1], 1).'" stroke="'.self::LINE.'" stroke-width="1" fill="none"/>';

        $scene = $this->scene([70, 118, 330, 440]);
        $at = $scene['at'];

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 480 480" class="'.e($class).'" role="img" aria-label="'.e($title).'">'.$scene['svg'];

        // Width: across the top of the roll.
        $width = $this->spec($this->textile ? CategoryParameter::CODE_TEXTILE_WIDTH : CategoryParameter::CODE_LABEL_WIDTH);
        [$from, $to] = $this->textile ? [$scene['left'], $scene['right']] : [$scene['labelLeft'], $scene['labelLeft'] + $width['number']];
        $y = $at(0, 0)[1] - 14;
        [$a, $b] = [[$at($from, 0)[0], $y], [$at($to, 0)[0], $y]];
        $svg .= $line($a, $b).$line([$a[0], $y - 5], [$a[0], $y + 5]).$line([$b[0], $y - 5], [$b[0], $y + 5])
            .$text(($a[0] + $b[0]) / 2, $y - 10, $width['label'].' '.$width['text']);

        // Height: beside the row of labels that faces the viewer.
        if (! $this->textile && $scene['labelTop'] !== null) {
            $height = $this->spec(CategoryParameter::CODE_LABEL_HEIGHT);
            // Left of the whole roll, so the text never lies on it.
            $x = $at(0, 0)[0] - 12;
            [$a, $b] = [[$x, $at(0, $scene['labelTop'])[1]], [$x, $at(0, $scene['labelBottom'])[1]]];
            $svg .= $line($a, $b).$line([$x - 5, $a[1]], [$x + 5, $a[1]]).$line([$x - 5, $b[1]], [$x + 5, $b[1]])
                .'<text x="'.round($x - 8, 1).'" y="'.round(($a[1] + $b[1]) / 2, 1).'" text-anchor="middle" font-size="13" fill="'.self::TEXT.'" '.self::FONT.' transform="rotate(-90 '.round($x - 8, 1).' '.round(($a[1] + $b[1]) / 2, 1).')">'.e($height['label'].' '.$height['text']).'</text>';
        }

        // Facts, top left: what the roll holds and what it is made of.
        $facts = $this->textile
            ? [CategoryParameter::CODE_TEXTILE_LENGTH, CategoryParameter::CODE_TEXTILE_MATERIAL, CategoryParameter::CODE_TEXTILE_COLOUR]
            : [CategoryParameter::CODE_LABEL_PER_ROLL, CategoryParameter::CODE_LABEL_MATERIAL, CategoryParameter::CODE_LABEL_BLACK_MARK];

        // A colour code is shown by the drawing itself, not written out.
        $facts = array_filter(array_map(fn (string $code) => $this->spec($code), $facts), fn (?array $spec) => $spec && ! preg_match(CategoryParameter::COLOUR_PATTERN, $spec['text']));

        foreach (array_values($facts) as $i => $spec) {
            $svg .= $text(16, 28 + $i * 18, $i === 0 ? $spec['label'].' '.$spec['text'] : $spec['text'], 'start', $i === 0 ? 13 : 12);
        }

        // Right side: core, then the row and gap facts.
        $notes = [];

        if ($core = $this->spec($this->textile ? CategoryParameter::CODE_TEXTILE_CORE : CategoryParameter::CODE_LABEL_CORE)) {
            $hole = $at($scene['right'], $scene['axis']);
            $svg .= $line($hole, [352, $hole[1] - 22]).$text(356, $hole[1] - 18, $core['label'].' ⌀ '.$core['text'], 'start', 12);
        }

        if (! $this->textile) {
            foreach ([CategoryParameter::CODE_LABEL_GAP, CategoryParameter::CODE_LABEL_ACROSS, CategoryParameter::CODE_LABEL_ROW_GAP] as $code) {
                $spec = $this->spec($code);

                // The gap in a row only matters with two or more labels across.
                if ($spec && ($code !== CategoryParameter::CODE_LABEL_ROW_GAP || $this->across() > 1)) {
                    $notes[] = $spec['label'].': '.$spec['text'];
                }
            }
        }

        foreach ($notes as $i => $note) {
            $svg .= $text(464, 28 + $i * 18, $note, 'end', 12);
        }

        if ($this->rfid()) {
            $svg .= $this->rfidSign(396, 430, 1.0);
        }

        return $svg.'</svg>';
    }

    private function rfid(): bool
    {
        return ($this->spec($this->textile ? CategoryParameter::CODE_TEXTILE_RFID : CategoryParameter::CODE_LABEL_RFID)['en'] ?? null) === 'yes';
    }

    /** The RFID sign: radio waves and the word, in a rounded frame. 68 × 30 at scale 1. */
    private function rfidSign(float $x, float $y, float $scale): string
    {
        return '<g data-rfid transform="translate('.round($x, 1).' '.round($y, 1).') scale('.$scale.')">'
            .'<rect x=".5" y=".5" width="67" height="29" rx="5" fill="#FFFFFF" stroke="#1D4ED8" stroke-width="1.5"/>'
            .'<circle cx="11" cy="20" r="2.2" fill="#1D4ED8"/>'
            .'<path d="M11 14a6 6 0 0 1 6 6M11 9.5a10.5 10.5 0 0 1 10.5 10.5M11 5a15 15 0 0 1 15 15" fill="none" stroke="#1D4ED8" stroke-width="1.8" stroke-linecap="round"/>'
            .'<text x="47" y="20" text-anchor="middle" font-size="12" font-weight="700" fill="#1D4ED8" '.self::FONT.'>RFID</text>'
            .'</g>';
    }

    /**
     * The inlay inside one label: a chip between two antenna arms, in
     * millimetres, centred in the label.
     */
    private function inlay(float $x, float $y, float $width, float $height): string
    {
        $w = min($width * 0.62, 46.0);
        $h = min($height * 0.3, $w * 0.3);
        [$cx, $cy] = [$x + $width / 2, $y + $height / 2];
        $n = fn (float $v): string => (string) round($v, 2);
        $chip = max(0.8, $h * 0.3);
        $arm = '';

        // Each arm: out from the chip, then a meander of three turns.
        foreach ([-1, 1] as $side) {
            $from = $cx + $side * $chip / 2;
            $step = ($w / 2 - $chip / 2) / 4;
            $arm .= 'M'.$n($from).' '.$n($cy).'h'.$n($side * $step);

            foreach ([-1, 1, -1] as $turn) {
                $arm .= 'v'.$n($turn * $h / 2).'h'.$n($side * $step).'v'.$n(-$turn * $h / 2);
            }
        }

        return '<path d="'.$arm.'" fill="none" stroke="#B7791F" stroke-width="1" stroke-linejoin="round" vector-effect="non-scaling-stroke"/>'
            .'<rect x="'.$n($cx - $chip / 2).'" y="'.$n($cy - $chip / 2).'" width="'.$n($chip).'" height="'.$n($chip).'" fill="#3F3F46"/>';
    }

    /**
     * The roll in 3D, fitted into a box [left, top, right, bottom]: lying on
     * its side and seen at an angle, with a strip coming off the front and
     * hanging down, to scale. Drawn in the same style as the ribbon picture.
     *
     * @param  array{0: float, 1: float, 2: float, 3: float}  $box
     * @return array{svg: string, at: \Closure, left: float, right: float, axis: float, labelLeft: float, labelTop: ?float, labelBottom: ?float}
     */
    private function scene(array $box): array
    {
        $across = $this->across();
        $labelWidth = max(5.0, min(330.0, (float) $this->spec($this->textile ? CategoryParameter::CODE_TEXTILE_WIDTH : CategoryParameter::CODE_LABEL_WIDTH)['number']));
        $labelHeight = $this->textile ? 0.0 : max(3.0, min(600.0, (float) $this->spec(CategoryParameter::CODE_LABEL_HEIGHT)['number']));
        $gap = $this->textile ? 0.0 : max(0.0, min(20.0, (float) ($this->spec(CategoryParameter::CODE_LABEL_GAP)['number'] ?? 3)));
        $rowGap = $across > 1 ? max(0.0, min(5.0, (float) ($this->spec(CategoryParameter::CODE_LABEL_ROW_GAP)['number'] ?? 0))) : 0.0;
        $edge = $this->textile ? 0.0 : 1.5;            // liner past the labels on each side, mm
        // "Width" is the whole row: with several labels across, each one is the
        // width less the gaps between them, divided by their number.
        $rowWidth = $labelWidth;
        $labelWidth = max(1.0, ($rowWidth - ($across - 1) * $rowGap) / $across);
        $width = $rowWidth + 2 * $edge;

        [$outer, $coreOuter, $coreInner] = $this->diameters($labelHeight + $gap, $across);
        [$r, $rCore, $rHole] = [$outer / 2, $coreOuter / 2, $coreInner / 2];
        $k = 0.38;                                     // end face seen at an angle: ellipse rx = r × k
        [$fill, $stroke] = $this->colour();
        // A dark tape gets light lines on it.
        [$red, $green, $blue] = array_map('hexdec', str_split(substr($fill, 1), 2));
        $dark = $this->textile && (0.299 * $red + 0.587 * $green + 0.114 * $blue) < 110;

        // Millimetres: the roll's far (left) end starts at x = r × k, its top is y = 0.
        [$left, $axis] = [$r * $k, $r];
        $right = $left + $width;
        // The strip leaves the front of the roll and hangs below it: about two labels' worth.
        $pitch = $labelHeight + $gap;
        // The roll alone is drawn, for textile tape too (owner, 2026-12-31): nothing hangs from it.
        $hang = 0.0;
        [$stripTop, $stripBottom] = [$axis + $r * 0.35, 2 * $r + $hang];
        $totalWidth = $right + $r * $k;
        $scale = min(($box[2] - $box[0]) / $totalWidth, ($box[3] - $box[1]) / $stripBottom);
        $dx = ($box[0] + $box[2]) / 2 - $totalWidth * $scale / 2;
        $dy = ($box[1] + $box[3]) / 2 - $stripBottom * $scale / 2;

        $n = fn (float $v): string => (string) round($v, 2);
        $id = 'lp'.substr(md5(implode('|', [$width, $labelHeight, $gap, $across, $rowGap, $r, $fill, (int) $this->blackMark(), (int) $this->rfid(), $scale])), 0, 8);
        $thin = 'vector-effect="non-scaling-stroke"';
        $ellipse = fn (float $x, float $radius, string $attributes): string => '<ellipse cx="'.$n($x).'" cy="'.$n($axis).'" rx="'.$n($radius * $k).'" ry="'.$n($radius).'" '.$attributes.'/>';

        $svg = '<defs>'
            .'<linearGradient id="'.$id.'s" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#fff" stop-opacity=".32"/><stop offset=".28" stop-color="#fff" stop-opacity=".07"/><stop offset=".72" stop-color="#000" stop-opacity=".06"/><stop offset="1" stop-color="#000" stop-opacity=".22"/></linearGradient>'
            .'<linearGradient id="'.$id.'h" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#5A4226"/><stop offset=".6" stop-color="#8A683C"/><stop offset="1" stop-color="#A9824F"/></linearGradient>'
            .'<radialGradient id="'.$id.'f" cx=".45" cy=".4" r=".7"><stop offset="0" stop-color="#fff" stop-opacity=".1"/><stop offset="1" stop-color="#000" stop-opacity=".12"/></radialGradient>'
            .'<linearGradient id="'.$id.'h" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#000" stop-opacity=".16"/><stop offset=".12" stop-color="#000" stop-opacity="0"/></linearGradient>'
            .'<clipPath id="'.$id.'c"><rect x="'.$n($left).'" y="'.$n($stripTop).'" width="'.$n($width).'" height="'.$n($stripBottom - $stripTop).'"/></clipPath>'
            .'</defs>'
            .'<g transform="translate('.$n($dx).' '.$n($dy).') scale('.round($scale, 4).')">';

        // The wound roll: body, then the near end face with its layers and the core.
        // A label roll shows its labels on the outer turn and has no loose strip.
        $body = 'M'.$n($left).' 0L'.$n($right).' 0A'.$n($r * $k).' '.$n($r).' 0 0 1 '.$n($right).' '.$n(2 * $r)
            .'L'.$n($left).' '.$n(2 * $r).'A'.$n($r * $k).' '.$n($r).' 0 0 1 '.$n($left).' 0Z';
        $wound = $this->textile ? ['', 0.0, 0.0] : $this->woundLabels($body, $id, $left, $edge, $width, $axis, $r, $k, $labelWidth, $labelHeight, $gap, $rowGap, $across);
        $svg .= '<path d="'.$body.'" fill="'.$fill.'" stroke="'.$stroke.'" stroke-width="1" '.$thin.'/>'
            .$wound[0]
            .'<path d="'.$body.'" fill="url(#'.$id.'s)"/>'
            .$ellipse($right, $r, 'fill="'.$fill.'" stroke="'.$stroke.'" stroke-width="1" '.$thin)
            .$ellipse($right, $r, 'fill="url(#'.$id.'f)"');

        for ($i = 1; $i <= 4; $i++) {
            $svg .= $ellipse($right, $rCore + ($r - $rCore) * $i / 5, 'fill="none" stroke="'.($dark ? 'rgba(255,255,255,.16)' : 'rgba(0,0,0,.12)').'" stroke-width=".8" '.$thin);
        }

        $svg .= $ellipse($right, $rCore, 'fill="#D8B483" stroke="#A9824F" stroke-width="1" '.$thin)
            .$ellipse($right, $rHole, 'fill="url(#'.$id.'h)" stroke="#6E5230" stroke-width=".8" '.$thin);

        $labelLeft = $left + $edge;
        [$labelTop, $labelBottom] = $this->textile ? [null, null] : [$wound[1], $wound[2]];

        return [
            'svg' => $svg.'</g>',
            'at' => fn (float $x, float $y): array => [$x * $scale + $dx, $y * $scale + $dy],
            'left' => $left, 'right' => $right, 'axis' => $axis, 'labelLeft' => $labelLeft, 'labelTop' => $labelTop, 'labelBottom' => $labelBottom,
        ];
    }

    /**
     * Labels on the roll itself: rolls are wound face out, so the outer turn
     * shows its labels. Each one follows the curve of the roll, so rows near
     * the top and bottom edges look shorter, as on a real roll. One row faces
     * the viewer squarely; its top and bottom are returned for the height line.
     *
     * @return array{0: string, 1: float, 2: float} svg, top and bottom of the front row
     */
    private function woundLabels(string $body, string $id, float $left, float $edge, float $width, float $axis, float $r, float $k, float $labelWidth, float $labelHeight, float $gap, float $rowGap, int $across): array
    {
        $n = fn (float $v): string => (string) round($v, 2);
        // A point of the visible half: angle from the top of the roll, position along it.
        $point = fn (float $x, float $angle): string => $n($x - $k * $r * sin($angle)).' '.$n($axis - $r * cos($angle));
        // A patch of the surface between two angles and two positions along the roll.
        $patch = function (float $x1, float $x2, float $a, float $b) use ($point): string {
            $steps = max(2, (int) ceil(($b - $a) / 0.2));
            $path = '';

            for ($i = 0; $i <= $steps; $i++) {
                $path .= ($i ? 'L' : 'M').$point($x1, $a + ($b - $a) * $i / $steps);
            }

            for ($i = $steps; $i >= 0; $i--) {
                $path .= 'L'.$point($x2, $a + ($b - $a) * $i / $steps);
            }

            return $path.'Z';
        };

        $span = min(M_PI, $labelHeight / $r);
        // A round label: an ellipse across the label's width and along its height, bent round the roll.
        $round = ($this->spec(CategoryParameter::CODE_LABEL_SHAPE)['en'] ?? '') === 'round';
        // The label's own colour, white unless the seller picked one (checked again here: it goes into the drawing).
        $picked = (string) ($this->spec(CategoryParameter::CODE_LABEL_COLOUR)['text'] ?? '');
        $face = preg_match(CategoryParameter::COLOUR_PATTERN, $picked) ? $picked : '#FFFFFF';
        $disc = function (float $cx, float $centre) use ($point, $labelWidth, $span): string {
            $path = '';

            for ($i = 0; $i < 28; $i++) {
                $t = 2 * M_PI * $i / 28;
                $path .= ($i ? 'L' : 'M').$point($cx + $labelWidth / 2 * cos($t), max(0.0, min(M_PI, $centre + $span / 2 * sin($t))));
            }

            return $path.'Z';
        };
        $pitch = max(0.02, ($labelHeight + $gap) / $r);
        $front = M_PI / 2 - $span / 2;
        $first = $front - $pitch * ceil(($front + $span) / $pitch);
        $mark = max(1.5, min(3.0, $gap ?: 3.0)) / $r;
        $svg = '<defs><clipPath id="'.$id.'b"><path d="'.$body.'"/></clipPath></defs><g clip-path="url(#'.$id.'b)">';

        for ($from = $first, $rows = 0; $from < M_PI && $rows < 80; $from += $pitch, $rows++) {
            [$a, $b] = [max(0.0, $from), min(M_PI, $from + $span)];

            if ($b > $a) {
                for ($column = 0; $column < $across; $column++) {
                    $x = $left + $edge + $column * ($labelWidth + $rowGap);
                    $svg .= '<path data-label'.($round ? ' data-round' : '').' d="'.($round ? $disc($x + $labelWidth / 2, $from + $span / 2) : $patch($x, $x + $labelWidth, $a, $b)).'" fill="'.$face.'" stroke="rgba(21,24,27,.28)" stroke-width=".8" vector-effect="non-scaling-stroke"/>';
                }
            }

            // The mark sits in the gap before the row, across the whole liner.
            $middle = $from - $gap / $r / 2;
            [$a, $b] = [max(0.0, $middle - $mark / 2), min(M_PI, $middle + $mark / 2)];

            if ($this->blackMark() && $b > $a) {
                $svg .= '<path data-black-mark d="'.$patch($left, $left + $width, $a, $b).'" fill="#1D1F22"/>';
            }
        }

        return [$svg.'</g>', $axis - $r * cos($front), $axis - $r * cos($front + $span)];
    }

    /** Labels side by side: 1 unless the product says more (the form allows up to 10). */
    private function across(): int
    {
        if ($this->textile) {
            return 1;
        }

        $across = $this->spec(CategoryParameter::CODE_LABEL_ACROSS);

        // A typed number; older data may still hold it as a chosen option.
        return max(1, min(10, (int) ($across['number'] ?? $across['en'] ?? 1)));
    }

    private function blackMark(): bool
    {
        return ! $this->textile && ($this->spec(CategoryParameter::CODE_LABEL_BLACK_MARK)['en'] ?? null) === 'with black mark';
    }

    /**
     * Outer, core outer and core inner diameters in mm. The outer one is an
     * estimate from the wound length, only to draw a fuller roll bigger.
     *
     * @return array{0: float, 1: float, 2: float}
     */
    private function diameters(float $pitch, int $across): array
    {
        $inner = (float) ($this->spec($this->textile ? CategoryParameter::CODE_TEXTILE_CORE : CategoryParameter::CODE_LABEL_CORE)['en'] ?? 0);
        // Cores are given in mm (25, 40, 76); a small number is inches.
        $inner = $inner > 0 && $inner <= 3 ? $inner * 25.4 : $inner;
        $inner = $inner >= 10 && $inner <= 80 ? $inner : 40.0;
        $coreOuter = $inner + 6;   // core wall 3 mm

        $metres = $this->textile
            ? (float) ($this->spec(CategoryParameter::CODE_TEXTILE_LENGTH)['number'] ?? 100)
            // "Labels per roll" counts rows: a row of three across is one step of the roll.
            : (float) ($this->spec(CategoryParameter::CODE_LABEL_PER_ROLL)['number'] ?? 1000) * $pitch / 1000;
        $metres = max(5, min(600, $metres));

        $material = $this->spec($this->textile ? CategoryParameter::CODE_TEXTILE_MATERIAL : CategoryParameter::CODE_LABEL_MATERIAL)['en'] ?? '';
        $layer = (self::THICKNESSES[$material] ?? self::THICKNESS) * self::WINDING_SLACK;

        return [sqrt(4 * $metres * 1000 * $layer / M_PI + $coreOuter ** 2), $coreOuter, $inner];
    }

    /**
     * The colour of the roll and strip: the liner for labels, the tape for textile.
     *
     * @return array{0: string, 1: string}
     */
    private function colour(): array
    {
        if ($this->textile) {
            // A picked colour (checked again here: it goes into the drawing), with a darker edge of its own.
            $picked = (string) ($this->spec(CategoryParameter::CODE_TEXTILE_COLOUR)['text'] ?? '');

            if (preg_match(CategoryParameter::COLOUR_PATTERN, $picked)) {
                [$red, $green, $blue] = array_map('hexdec', str_split(substr($picked, 1), 2));

                return [$picked, sprintf('#%02X%02X%02X', (int) ($red * 0.72), (int) ($green * 0.72), (int) ($blue * 0.72))];
            }

            return self::TAPES[$this->spec(CategoryParameter::CODE_TEXTILE_COLOUR)['en'] ?? 'white'] ?? self::TAPES['white'];
        }

        return self::LINERS[$this->spec(CategoryParameter::CODE_LABEL_LINER)['en'] ?? 'white'] ?? self::LINERS['white'];
    }

    /**
     * @return array{label: string, text: string, en: string, number: ?float}|null
     */
    private function spec(string $code): ?array
    {
        return $this->specs[$code] ?? null;
    }
}
