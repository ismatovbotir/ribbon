<?php

namespace App\Models;

use App\Models\Concerns\FlushesNavMenu;
use Illuminate\Database\Eloquent\Attributes\Boot;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

#[Fillable(['name', 'logo_path', 'seller_id'])]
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
     * Brands a seller may pick for a product of this category: "No Brand"
     * first, then the brands matched to the category in the admin and the
     * brands matched to no category at all (those fit everywhere). $keepId
     * keeps a product's current brand selectable after the matching changed.
     *
     * @return Collection<int, Brand>
     */
    public static function forCategory(?int $categoryId, ?int $keepId = null, ?int $ownBrandId = null): Collection
    {
        return static::query()
            ->where(function ($query) use ($categoryId, $keepId, $ownBrandId) {
                $query->where('name', self::NO_BRAND)
                    // Shared brands. A company's own brand is never offered to another company.
                    ->orWhere(fn ($shared) => $shared->whereNull('seller_id')->where(fn ($q) => $q
                        ->whereDoesntHave('categories')
                        ->when($categoryId, fn ($q) => $q->orWhereHas('categories', fn ($c) => $c->whereKey($categoryId)))))
                    ->when($ownBrandId, fn ($q) => $q->orWhere('id', $ownBrandId))
                    ->when($keepId, fn ($q) => $q->orWhere('id', $keepId));
            })
            // "No brand", then the company's own brand, then the rest by name.
            ->orderByRaw('name = ? desc', [self::NO_BRAND])
            ->orderByRaw('id = ? desc', [$ownBrandId ?? 0])
            ->orderBy('name')
            ->get();
    }

    /** The company that owns this brand, when it is a seller's own brand. */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }

    /** The categories this brand is offered in (none = every category). */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'brand_category');
    }

    /**
     * The products assigned to this brand.
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
