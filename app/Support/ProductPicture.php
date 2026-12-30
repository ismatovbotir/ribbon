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

    /** Whether products of this category get a drawing, so a photo is not asked for when adding one. */
    public static function drawsCategory(?Category $category): bool
    {
        return $category !== null && $category->parameters->whereIn('code', self::KEY_CODES)->isNotEmpty();
    }
}
