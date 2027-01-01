<?php

namespace App\Models;

use App\Models\Concerns\FlushesNavMenu;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

#[Fillable(['name', 'slug', 'is_active', 'requires_subscription', 'sort_order', 'image_path', 'icon', 'guide_article_id', 'old_slugs', 'sells_in_rolls', 'pcs_is_roll'])]
class Category extends Model
{
    use FlushesNavMenu;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            // JSON keyed by locale (config('ribbon.locales')); required in
            // all 3 locales, validated at the form-request layer.
            'name' => 'array',
            'slug' => 'array',
            'is_active' => 'boolean',
            'old_slugs' => 'array',
            'requires_subscription' => 'boolean',
            'sells_in_rolls' => 'boolean',
            'pcs_is_roll' => 'boolean',
            // Sellers may sell here under their own brand: see Seller::ownBrand().
            'allows_seller_brand' => 'boolean',
            'requires_article' => 'boolean',
            'requires_model' => 'boolean',
            // The model is shown but may stay empty (accessories).
            'asks_model' => 'boolean',
            // The seller may describe the product in free text.
            'asks_description' => 'boolean',
            'sort_order' => 'integer',
            'guide_article_id' => 'integer',
        ];
    }

    /**
     * The active categories for the storefront header nav / catalog
     * mega-menu, in admin-defined order, each carrying an
     * `approved_products_count` — the number of publicly visible
     * (moderation-approved) products, shown next to the category name in
     * the mega-menu. Single source of truth for every storefront page's
     * `$navCategories`, so the count logic can't drift between pages.
     *
     * @return Collection<int, static>
     */
    public static function navList(): Collection
    {
        return static::query()
            ->where('is_active', true)
            ->withCount([
                'products as approved_products_count' => fn ($query) => $query->visibleOnStorefront(),
            ])
            ->orderBy('sort_order')
            ->get();
    }

    /**
     * The admin-picked "How to choose" article for the mega menu (spec 22).
     * Only shown while that article is published.
     */
    public function guideArticle(): BelongsTo
    {
        return $this->belongsTo(Article::class, 'guide_article_id');
    }

    /**
     * The products listed under this category.
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * The category-specific parameters defined for this category (no
     * cross-category reuse — each category defines its own, in full).
     */
    /**
     * Changes the free/paid flag and records who did it. Callers must already
     * have checked the actor is a Super Admin: this flag decides which sellers
     * must pay and immediately changes storefront visibility.
     */
    public function setRequiresSubscription(bool $requiresSubscription, User $by): void
    {
        if ($this->requires_subscription === $requiresSubscription) {
            return;
        }

        DB::transaction(function () use ($requiresSubscription, $by) {
            CategorySubscriptionAudit::create([
                'category_id' => $this->id,
                'user_id' => $by->id,
                'old_requires_subscription' => $this->requires_subscription,
                'new_requires_subscription' => $requiresSubscription,
                'created_at' => now(),
            ]);

            $this->update(['requires_subscription' => $requiresSubscription]);
        });
    }

    /** The seller panel's list of this category: /seller/category/{uuid}. */
    public function sellerProductsUrl(): string
    {
        return route('seller.products.category', ['category' => $this->sellerUuid()]);
    }

    /** Every unit there is, smallest first. */
    public const ALL_UNITS = ['pcs', 'roll', 'pack', 'box'];

    /**
     * The units a seller may price in this category besides the mandatory
     * pcs: pack and box everywhere, plus roll where products are sold in
     * rolls of many pieces (TT labels).
     *
     * @return list<string>
     */
    public function extraUnits(): array
    {
        return $this->sells_in_rolls ? ['roll', 'pack', 'box'] : ['pack', 'box'];
    }

    /** "pcs", or "pcs (roll)" where one piece is a roll (textile labels). For seller forms. */
    public function pcsUnitName(): string
    {
        return __('sellers.products.unit.pcs').($this->pcs_is_roll ? ' ('.__('sellers.products.unit.roll').')' : '');
    }

    /** Where a seller adds a product to this category: /seller/category/{uuid}/create. */
    public function sellerCreateUrl(): string
    {
        return route('seller.products.category.create', ['category' => $this->sellerUuid()]);
    }

    /** The form shows a model box: required for devices, optional where the category only asks. */
    public function asksModel(): bool
    {
        return (bool) ($this->requires_model || $this->asks_model);
    }

    /**
     * The uuid of the seller panel's addresses. A category made without
     * model events (the database seeder, a bulk insert) has none yet, so it
     * gets one here, once.
     */
    public function sellerUuid(): string
    {
        if (! $this->uuid) {
            $this->uuid = static::query()->whereKey($this->getKey())->value('uuid') ?: (string) Str::uuid();
            static::query()->whereKey($this->getKey())->whereNull('uuid')->update(['uuid' => $this->uuid]);
            $this->syncOriginalAttribute('uuid');
        }

        return $this->uuid;
    }

    /** Found by the uuid the seller panel's addresses carry. */
    public static function findByUuid(string $uuid): ?self
    {
        return Str::isUuid($uuid) ? static::query()->where('uuid', $uuid)->first() : null;
    }

    /** The brands offered in this category. */
    public function brands(): BelongsToMany
    {
        return $this->belongsToMany(Brand::class, 'brand_category');
    }

    /** Every category gets its uuid when it is created. */
    protected static function booted(): void
    {
        // Companies' own brands are ticked for every category, a new one included.
        static::created(fn (Category $category) => Brand::tickSellerBrandsFor($category));

        static::creating(function (Category $category) {
            $category->uuid ??= (string) Str::uuid();
        });
    }

    /** The parameters sellers fill and buyers see. */
    /**
     * The category's fields as the seller's form shows them: by group (in
     * CategoryParameter::GROUPS order), then by position in the form.
     * `sort_order` is not used for this: it orders the product title.
     *
     * @return \Illuminate\Support\Collection<string, \Illuminate\Support\Collection<int, CategoryParameter>> group code => fields
     */
    public function formGroups(): \Illuminate\Support\Collection
    {
        $rank = array_flip(CategoryParameter::GROUPS);
        $group = fn (CategoryParameter $parameter): string => isset($rank[$parameter->group_code]) ? $parameter->group_code : 'extra';

        return $this->parameters
            ->sortBy(fn (CategoryParameter $parameter) => [$rank[$group($parameter)], $parameter->form_order ?? 10000, $parameter->sort_order, $parameter->id])
            // A plain collection: the keys are group codes, not model keys.
            ->toBase()
            ->groupBy($group);
    }

    public function parameters(): HasMany
    {
        return $this->hasMany(CategoryParameter::class)->where('is_active', true)->orderBy('sort_order');
    }

    /** Admin only: also the parameters removed from forms (is_active = false). */
    public function allParameters(): HasMany
    {
        return $this->hasMany(CategoryParameter::class)->orderBy('sort_order');
    }

    /**
     * Articles optionally tagged with this category (many-to-many — an
     * article can also relate to other categories) — used to surface
     * "related articles" on the category's storefront page. See
     * Article::categories()'s docblock for why this can be empty.
     */
    public function articles(): BelongsToMany
    {
        return $this->belongsToMany(Article::class);
    }

    /**
     * Derive a per-locale slug from a name, automatically disambiguating
     * against any existing collision for that locale by appending -2, -3,
     * etc. Slugs are fully system-generated (no admin-editable slug input
     * anywhere) — this is the single source of truth for that generation,
     * used both for the live preview shown while creating a category and
     * for the value actually persisted on save.
     *
     * Slugs are generated once at creation time and are never
     * regenerated on rename (they back URLs), so this is only ever called
     * without an $ignoreId — it has no legitimate "reslug an existing
     * category" caller today, but accepts one for forward-compatibility
     * with any future bulk-import/backfill tooling.
     */
    public static function generateUniqueSlug(string $name, string $locale, ?int $ignoreId = null): string
    {
        $base = Str::slug($name);
        $slug = $base;
        $suffix = 2;

        while (
            static::query()
                ->where("slug->{$locale}", $slug)
                ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }
}
