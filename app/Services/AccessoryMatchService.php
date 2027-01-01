<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\Category;
use App\Models\CategoryParameter;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Accessory type ↔ device category, decided by the Super Admin, never by
 * sellers: the answers of the Accessory type field × the device categories
 * (those that ask for a model), in the table `accessory_type_category`.
 *
 * A device's page shows an accessory when:
 *  - the table allows the accessory's type with the device's category, and
 *  - the accessory has the device's brand, or no brand (a universal one).
 *
 * The type field is found by its stable code, device categories by their
 * flag, never by name. Every product query uses visibleOnStorefront().
 */
class AccessoryMatchService
{
    public const TABLE = 'accessory_type_category';

    public static function typeParameter(): ?CategoryParameter
    {
        return CategoryParameter::with('options')->where('code', CategoryParameter::CODE_ACCESSORY_TYPE)->first();
    }

    /**
     * Devices: active categories whose products carry a model name.
     *
     * @return Collection<int, Category>
     */
    public static function deviceCategories(): Collection
    {
        return Category::where('requires_model', true)->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();
    }

    /**
     * Allowed pairs as "typeOptionId:categoryId" strings.
     *
     * @return array<int, string>
     */
    public static function pairKeys(): array
    {
        return DB::table(self::TABLE)
            ->get(['accessory_type_option_id', 'category_id'])
            ->map(fn ($row) => $row->accessory_type_option_id.':'.$row->category_id)
            ->all();
    }

    /**
     * Replaces the whole table. Pairs that are not an answer of the type
     * field with a device category are dropped, so a tampered request
     * cannot link anything else.
     *
     * @param  array<int, string>  $pairKeys  "typeOptionId:categoryId"
     */
    public static function sync(array $pairKeys): void
    {
        $typeIds = self::typeParameter()?->options->pluck('id')->all() ?? [];
        $categoryIds = self::deviceCategories()->pluck('id')->all();
        $now = now();

        $rows = collect($pairKeys)
            ->filter(fn ($key) => is_string($key) && preg_match('/^\d+:\d+$/', $key))
            ->unique()
            ->map(fn (string $key) => array_map('intval', explode(':', $key)))
            ->filter(fn (array $pair) => in_array($pair[0], $typeIds, true) && in_array($pair[1], $categoryIds, true))
            ->map(fn (array $pair) => [
                'accessory_type_option_id' => $pair[0],
                'category_id' => $pair[1],
                'created_at' => $now,
                'updated_at' => $now,
            ])
            ->values()
            ->all();

        DB::transaction(function () use ($rows) {
            DB::table(self::TABLE)->delete();

            if ($rows !== []) {
                DB::table(self::TABLE)->insert($rows);
            }
        });
    }

    /**
     * Visible accessories for this device: matched types, the device's own
     * brand first, then unbranded ones. Empty for a product that is not in
     * a matched category.
     *
     * @return Collection<int, Product>
     */
    public static function accessoriesFor(Product $device, int $limit = 6): Collection
    {
        $type = self::typeParameter();

        if (! $type || $device->category_id === $type->category_id) {
            return collect();
        }

        $typeOptionIds = DB::table(self::TABLE)->where('category_id', $device->category_id)->pluck('accessory_type_option_id')->all();

        if ($typeOptionIds === []) {
            return collect();
        }

        $noBrandId = Brand::noBrandId();
        $brandIds = array_values(array_unique(array_filter([(int) $device->brand_id, $noBrandId])));

        return Product::query()
            ->visibleOnStorefront()
            ->where('category_id', $type->category_id)
            ->whereIn('brand_id', $brandIds)
            ->whereHas('parameterValues', fn (Builder $value) => $value
                ->where('category_parameter_id', $type->id)
                ->whereHas('options', fn (Builder $option) => $option->whereIn('category_parameter_option_id', $typeOptionIds)))
            ->with([
                'category',
                'brand',
                'seller',
                'parameterValues.categoryParameter',
                'parameterValues.options.categoryParameterOption',
                'images',
                'prices' => fn ($query) => $query->where('is_vitrin', true),
            ])
            // The device's own brand before unbranded accessories.
            ->orderByRaw('case when brand_id = ? then 1 else 0 end', [$noBrandId])
            ->orderByDesc('moderated_at')
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();
    }

    /**
     * The device categories this accessory's type is matched with.
     *
     * @return Collection<int, Category>
     */
    public static function categoriesFor(Product $accessory): Collection
    {
        $type = self::typeParameter();

        if (! $type || $accessory->category_id !== $type->category_id) {
            return collect();
        }

        $accessory->loadMissing('parameterValues.options');

        $optionIds = $accessory->parameterValues
            ->where('category_parameter_id', $type->id)
            ->flatMap(fn ($value) => $value->options->pluck('category_parameter_option_id'))
            ->all();

        $categoryIds = DB::table(self::TABLE)->whereIn('accessory_type_option_id', $optionIds)->pluck('category_id')->all();

        return self::deviceCategories()->whereIn('id', $categoryIds)->values();
    }
}
