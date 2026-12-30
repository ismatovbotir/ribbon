<?php

namespace App\Models;

use App\Models\Concerns\FlushesNavMenu;
use Illuminate\Database\Eloquent\Attributes\Boot;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

#[Fillable(['name', 'logo_path'])]
class Brand extends Model
{
    use FlushesNavMenu;

    #[Boot]
    protected static function bootBrand(): void
    {
        // The "No Brand" placeholder is the products.brand_id default
        // (see the create_products_table migration) — it must never be
        // deletable, regardless of whether the DB's FK constraint would
        // also happen to block it via existing product references.
        static::deleting(function (Brand $brand) {
            if ($brand->name === 'No Brand') {
                throw new LogicException('The "No Brand" placeholder cannot be deleted; it is the default brand for every product.');
            }
        });
    }

    public const NO_BRAND = 'No Brand';

    /** The id of the "No Brand" placeholder (1 on a seeded database). */
    public static function noBrandId(): int
    {
        return (int) (static::where('name', self::NO_BRAND)->value('id') ?? 1);
    }

    /**
     * Brands for a select: "No Brand" first, the rest by name.
     *
     * @return Collection<int, Brand>
     */
    public static function forSelect(): Collection
    {
        return static::orderByRaw('name = ? desc', [self::NO_BRAND])->orderBy('name')->get();
    }

    /**
     * The products assigned to this brand.
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
