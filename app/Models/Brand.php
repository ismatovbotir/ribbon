<?php

namespace App\Models;

use App\Models\Concerns\FlushesNavMenu;
use Illuminate\Database\Eloquent\Attributes\Boot;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LogicException;

#[Fillable(['name', 'logo_path', 'seller_id', 'slug', 'website', 'description', 'is_active'])]
class Brand extends Model
{
    use FlushesNavMenu;

    /** Characters per language of a brand page description. */
    public const DESCRIPTION_MAX = 2000;

    protected function casts(): array
    {
        return ['description' => 'array', 'is_active' => 'boolean'];
    }

    #[Boot]
    protected static function bootBrand(): void
    {
        // A company's own brand is ticked for every category (owner, 2027-01-01).
        static::saved(function (Brand $brand) {
            if ($brand->seller_id) {
                $brand->categories()->sync(Category::query()->pluck('id')->all());
            }
        });

        static::saving(function (Brand $brand) {
            if (blank($brand->slug) && filled($brand->name)) {
                $brand->slug = static::uniqueSlug($brand->name, $brand->id);
            }

            if ($brand->isDirty('description')) {
                $brand->description = static::cleanDescription($brand->description);
            }
        });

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

    public static function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'brand';
        $slug = $base;

        for ($n = 2; static::where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists(); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }

    /** For seeders run without model events, where the saving hook never fires. */
    public static function fillMissingSlugs(): void
    {
        static::whereNull('slug')->orderBy('id')->get()
            ->each(fn (Brand $brand) => $brand->forceFill(['slug' => static::uniqueSlug($brand->name, $brand->id)])->saveQuietly());
    }

    /** Plain text with paragraphs: tags stripped, blank lines collapsed. */
    public static function cleanText(?string $text): string
    {
        $text = strip_tags(str_replace(["\r\n", "\r"], "\n", (string) $text));

        return trim(preg_replace('/\n{3,}/', "\n\n", $text) ?? '');
    }

    /**
     * @param  array<string, mixed>|null  $description
     * @return array<string, string>|null one entry per locale, or null when all are empty
     */
    public static function cleanDescription(?array $description): ?array
    {
        $clean = [];

        foreach (config('ribbon.locales') as $locale) {
            $clean[$locale] = mb_substr(static::cleanText($description[$locale] ?? ''), 0, self::DESCRIPTION_MAX);
        }

        return array_filter($clean, fn (string $text) => $text !== '') === [] ? null : $clean;
    }

    /**
     * Rules for the brand page fields: the description is empty in every
     * language or filled in every language; the website is optional.
     *
     * @return array<string, list<mixed>>
     */
    public static function pageRules(): array
    {
        $locales = config('ribbon.locales');
        $rules = ['website' => ['nullable', 'string', 'max:255', 'url:http,https']];

        foreach ($locales as $locale) {
            $others = implode(',', array_map(fn (string $other) => "description.{$other}", array_diff($locales, [$locale])));
            $rules["description.{$locale}"] = ['nullable', "required_with:{$others}", 'string', 'max:'.self::DESCRIPTION_MAX];
        }

        return $rules;
    }

    /** Only a shared, real brand can ever have a public page. */
    public function canHavePage(): bool
    {
        return $this->seller_id === null && $this->name !== self::NO_BRAND;
    }

    /** The one rule for who has a public page; scopeWithPage() is its query form. */
    public function hasPage(): bool
    {
        if (! $this->canHavePage() || blank($this->slug) || $this->is_active === false) {
            return false;
        }

        foreach (config('ribbon.locales') as $locale) {
            if (blank($this->description[$locale] ?? null)) {
                return false;
            }
        }

        return true;
    }

    public function scopeWithPage(Builder $query): Builder
    {
        $query->whereNull($query->qualifyColumn('seller_id'))
            ->where($query->qualifyColumn('name'), '!=', self::NO_BRAND)
            ->where($query->qualifyColumn('is_active'), true)
            ->whereNotNull($query->qualifyColumn('slug'));

        foreach (config('ribbon.locales') as $locale) {
            $column = $query->qualifyColumn('description')."->{$locale}";
            $query->whereNotNull($column)->where($column, '!=', '');
        }

        return $query;
    }

    public function pageUrl(): ?string
    {
        return $this->hasPage() ? route('storefront.brands.show', ['brandSlug' => $this->slug]) : null;
    }

    /** @return list<string> the description's paragraphs, to be printed escaped */
    public function paragraphs(string $locale): array
    {
        return array_values(array_filter(array_map(trim(...), explode("\n", $this->description[$locale] ?? ''))));
    }

    /** The official site, only when it is an ordinary web address. */
    public function websiteUrl(): ?string
    {
        return preg_match('#^https?://#i', (string) $this->website) && $this->websiteHost() ? $this->website : null;
    }

    public function websiteHost(): ?string
    {
        return parse_url((string) $this->website, PHP_URL_HOST) ?: null;
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path ? Storage::disk('public')->url($this->logo_path) : null;
    }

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
     * first, then the brands matched to the category in the admin. A brand
     * matched to no category is offered nowhere. $keepId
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
                    // A brand matched to no category is offered nowhere (owner, 2027-01-01),
                    // and neither is a brand that is switched off.
                    ->when($categoryId, fn ($q) => $q->orWhere(fn ($shared) => $shared->whereNull('seller_id')->where('is_active', true)
                        ->whereHas('categories', fn ($c) => $c->whereKey($categoryId))))
                    ->when($ownBrandId, fn ($q) => $q->orWhere(fn ($own) => $own->where('id', $ownBrandId)->where('is_active', true)))
                    ->when($keepId, fn ($q) => $q->orWhere('id', $keepId));
            })
            // "No brand", then the company's own brand, then the rest by name.
            ->orderByRaw('name = ? desc', [self::NO_BRAND])
            ->orderByRaw('id = ? desc', [$ownBrandId ?? 0])
            ->orderBy('name')
            ->get();
    }

    /** A new category is ticked for every company's own brand. */
    public static function tickSellerBrandsFor(Category $category): void
    {
        $category->brands()->syncWithoutDetaching(static::query()->whereNotNull('seller_id')->pluck('id')->all());
    }

    /** The company that owns this brand, when it is a seller's own brand. */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }

    /** The categories this brand is offered in (none = offered nowhere). */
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
