<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\CategoryParameter;
use App\Models\CategoryParameterOption;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * One printer category instead of two (owner, 2026-12-30): "Desktop TT
 * printers" and "Industrial TT printers" become "Label printers" with a
 * required "Class" choice (Desktop / Industrial / Mobile). Products keep
 * their values; each gets the class of the category it came from, and the
 * old category addresses keep working (categories.old_slugs).
 *
 * Applied once by a migration and by CatalogSeeder on a fresh database;
 * afterwards it is edited in the admin. Finds things by their English
 * names and does nothing when the two old categories are not there.
 */
class PrinterCategoryMergeSeeder extends Seeder
{
    public const NAME = ['uz' => 'Yorliq printerlari', 'ru' => 'Принтеры этикеток', 'en' => 'Label printers'];

    private const DESKTOP = 'Desktop TT printers';

    private const INDUSTRIAL = 'Industrial TT printers';

    private const CLASS_NAME = ['uz' => 'Klassi', 'ru' => 'Класс', 'en' => 'Class'];

    private const CLASSES = [
        ['uz' => 'Stol usti', 'ru' => 'Настольный', 'en' => 'Desktop'],
        ['uz' => 'Sanoat', 'ru' => 'Промышленный', 'en' => 'Industrial'],
        ['uz' => 'Mobil', 'ru' => 'Мобильный', 'en' => 'Mobile'],
    ];

    public function run(): void
    {
        static::apply();
    }

    public static function apply(): void
    {
        DB::transaction(function () {
            $desktop = Category::where('name->en', self::DESKTOP)->first();
            $industrial = Category::where('name->en', self::INDUSTRIAL)->first();
            $keep = $desktop ?? $industrial;

            if (! $keep) {
                return;
            }

            $class = static::classParameter($keep);
            $option = fn (string $name) => CategoryParameterOption::where('category_parameter_id', $class->id)->where('value->en', $name)->value('id');

            // Products already in the kept category get its class.
            static::setClass($keep->id, $class->id, $option($desktop ? 'Desktop' : 'Industrial'));

            $oldSlugs = array_values($keep->slug ?? []);

            if ($desktop && $industrial) {
                $moved = DB::table('products')->where('category_id', $industrial->id)->pluck('id')->all();
                static::moveParameters($industrial, $keep);
                DB::table('products')->where('category_id', $industrial->id)->update(['category_id' => $keep->id]);
                static::setClass($keep->id, $class->id, $option('Industrial'), $moved);
                static::moveLinks($industrial->id, $keep->id);

                $oldSlugs = [...$oldSlugs, ...array_values($industrial->slug ?? [])];
                $industrial->delete();
            }

            $slug = array_map(fn (string $name) => Str::slug($name), self::NAME);

            $keep->forceFill([
                'name' => self::NAME,
                'slug' => $slug,
                'icon' => 'printer-desktop',
                'old_slugs' => array_values(array_unique(array_diff([...($keep->old_slugs ?? []), ...$oldSlugs], $slug))),
            ])->save();
        });
    }

    /** The required "Class" choice, first in the form. */
    private static function classParameter(Category $category): CategoryParameter
    {
        if ($existing = CategoryParameter::where('category_id', $category->id)->where('name->en', self::CLASS_NAME['en'])->first()) {
            return $existing;
        }

        CategoryParameter::where('category_id', $category->id)->increment('sort_order');

        $parameter = CategoryParameter::create([
            'category_id' => $category->id,
            'name' => self::CLASS_NAME,
            'type' => 'select_single',
            'is_required' => true,
            'is_filterable' => true,
            'sort_order' => 1,
            'input_style' => CategoryParameter::INPUT_BUTTONS,
        ]);

        foreach (self::CLASSES as $index => $value) {
            CategoryParameterOption::create(['category_parameter_id' => $parameter->id, 'value' => $value, 'sort_order' => $index]);
        }

        return $parameter;
    }

    /**
     * Gives the class to the category's products that have none yet
     * (only the listed ones when $productIds is given).
     *
     * @param  array<int, string>|null  $productIds
     */
    private static function setClass(int $categoryId, int $parameterId, ?int $optionId, ?array $productIds = null): void
    {
        if (! $optionId) {
            return;
        }

        $ids = DB::table('products')
            ->where('category_id', $categoryId)
            ->when($productIds !== null, fn ($query) => $query->whereIn('id', $productIds))
            ->whereNotIn('id', DB::table('product_parameter_values')->where('category_parameter_id', $parameterId)->select('product_id'))
            ->pluck('id');

        foreach ($ids as $productId) {
            $valueId = DB::table('product_parameter_values')->insertGetId([
                'product_id' => $productId, 'category_parameter_id' => $parameterId, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('product_parameter_value_options')->insert([
                'product_parameter_value_id' => $valueId, 'category_parameter_option_id' => $optionId, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /**
     * Points the products' values at the kept category's parameters and
     * options (matched by English name). A parameter or option the kept
     * category does not have is moved over as it is.
     */
    private static function moveParameters(Category $from, Category $to): void
    {
        $targets = CategoryParameter::where('category_id', $to->id)->with('options')->get()->keyBy(fn (CategoryParameter $p) => $p->name['en'] ?? '');
        $nextOrder = (int) $targets->max('sort_order');

        foreach (CategoryParameter::where('category_id', $from->id)->with('options')->get() as $parameter) {
            $target = $targets->get($parameter->name['en'] ?? '');

            if (! $target || $target->type !== $parameter->type) {
                $parameter->forceFill(['category_id' => $to->id, 'sort_order' => ++$nextOrder, 'code' => null])->save();

                continue;
            }

            $targetOptions = $target->options->keyBy(fn (CategoryParameterOption $o) => $o->value['en'] ?? '');

            foreach ($parameter->options as $option) {
                if ($match = $targetOptions->get($option->value['en'] ?? '')) {
                    DB::table('product_parameter_value_options')->where('category_parameter_option_id', $option->id)->update(['category_parameter_option_id' => $match->id]);
                } else {
                    $option->forceFill(['category_parameter_id' => $target->id, 'sort_order' => $target->options->count() + $option->sort_order, 'is_default' => false])->save();
                }
            }

            DB::table('product_parameter_values')->where('category_parameter_id', $parameter->id)->update(['category_parameter_id' => $target->id]);
        }
    }

    /** Brands, articles and banners linked to the old category follow the products. */
    private static function moveLinks(int $fromId, int $toId): void
    {
        foreach (['brand_category' => 'brand_id', 'article_category' => 'article_id'] as $table => $other) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $taken = DB::table($table)->where('category_id', $toId)->pluck($other);
            DB::table($table)->where('category_id', $fromId)->whereIn($other, $taken)->delete();
            DB::table($table)->where('category_id', $fromId)->update(['category_id' => $toId]);
        }

        if (Schema::hasColumn('banners', 'category_id')) {
            DB::table('banners')->where('category_id', $fromId)->update(['category_id' => $toId]);
        }
    }
}
