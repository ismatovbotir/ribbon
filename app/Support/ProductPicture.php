<?php

namespace App\Support;

use App\Models\Category;
use App\Models\CategoryParameter;
use App\Models\Product;

/**
 * The drawing shown for a product without a photo: ribbons, TT labels and
 * textile labels are drawn from their own parameters. Null for everything
 * else, and for any product that has a photo.
 */
class ProductPicture
{
    /** The parameter whose presence means the category's products are drawn. */
    private const KEY_CODES = [
        CategoryParameter::CODE_RIBBON_WIDTH,
        CategoryParameter::CODE_LABEL_HEIGHT,
        CategoryParameter::CODE_TEXTILE_WIDTH,
    ];

    public static function for(Product $product): RibbonPicture|LabelPicture|null
    {
        return RibbonPicture::for($product) ?? LabelPicture::for($product);
    }

    /**
     * The drawing for a product still being typed in the seller's form, from
     * the form's own values (keyed by parameter id: a number, or an option
     * id). Null until the key sizes are filled in.
     *
     * @param  array<int, mixed>  $values
     */
    public static function preview(?Category $category, array $values): RibbonPicture|LabelPicture|null
    {
        if (! static::drawsCategory($category)) {
            return null;
        }

        $locale = app()->getLocale();
        $fallback = config('ribbon.locales')[0];
        $specs = [];

        foreach ($category->parameters as $parameter) {
            $raw = $values[$parameter->id] ?? null;

            if ($parameter->code === null || $raw === null || $raw === '' || is_array($raw)) {
                continue;
            }

            $number = $parameter->type === 'number' && is_numeric($raw) ? (float) $raw : null;
            $option = $parameter->type === 'select_single' ? $parameter->options->firstWhere('id', (int) $raw) : null;
            $text = $number !== null
                ? ((string) ($number + 0)).($parameter->unit ? ' '.$parameter->unit : '')
                : (string) ($option?->value[$locale] ?? $option?->value[$fallback] ?? '');

            // A picked colour: only a well-formed code ever reaches the drawing.
            if ($parameter->isColour() && preg_match(CategoryParameter::COLOUR_PATTERN, (string) $raw)) {
                $text = (string) $raw;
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

        return RibbonPicture::fromSpecs(array_intersect_key($specs, array_flip(CategoryParameter::RIBBON_PICTURE_CODES)))
            ?? LabelPicture::fromSpecs(array_intersect_key($specs, array_flip(CategoryParameter::LABEL_PICTURE_CODES)));
    }

    /** Whether products of this category get a drawing, so a photo is not asked for when adding one. */
    public static function drawsCategory(?Category $category): bool
    {
        return $category !== null && $category->parameters->whereIn('code', self::KEY_CODES)->isNotEmpty();
    }
}
