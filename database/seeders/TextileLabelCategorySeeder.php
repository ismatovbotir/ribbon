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
 * The "Textile labels" category (care-label tapes in rolls), as the owner
 * decided on 2026-12-30: paid, placed right after TT labels, and the old
 * "Textile / satin" material leaves TT labels. Applied once by a migration
 * and by CatalogSeeder on a fresh database; afterwards it is edited in the
 * admin. Creates only what is missing.
 */
class TextileLabelCategorySeeder extends Seeder
{
    private const NAME = ['uz' => 'Tekstil yorliqlar', 'ru' => 'Текстильные этикетки', 'en' => 'Textile labels'];

    public function run(): void
    {
        static::apply();
    }

    /**
     * [en, ru, uz] name, type, required, filterable, then per type:
     * unit / minimum / default for numbers; options, input, default and
     * colour dots for choices.
     *
     * @return array<int, array<string, mixed>>
     */
    private static function parameters(): array
    {
        return [
            ['name' => ['Material', 'Материал', 'Material'], 'type' => 'select_single', 'required' => true, 'filterable' => true, 'input' => 'dropdown', 'options' => [
                ['Nylon taffeta', 'Нейлон (тафта)', 'Neylon (tafta)'],
                ['Polyester satin', 'Полиэстер сатин', 'Poliester atlas'],
                ['Polyester taffeta', 'Полиэстер (тафта)', 'Poliester (tafta)'],
                ['Cotton', 'Хлопок', 'Paxta'],
                ['Acetate satin', 'Ацетатный сатин', 'Atsetat atlas'],
                ['Non-woven', 'Нетканый материал', "Noto'qima material"],
                ['Tyvek', 'Tyvek', 'Tyvek'],
                ['TPU / silicone-feel', 'TPU / «силикон»', 'TPU / silikonsimon'],
            ]],
            ['name' => ['Width', 'Ширина', 'Kengligi'], 'type' => 'number', 'required' => true, 'filterable' => true, 'unit' => 'mm', 'min' => 5],
            ['name' => ['Length', 'Длина', 'Uzunligi'], 'type' => 'number', 'required' => true, 'filterable' => true, 'unit' => 'm', 'min' => 1],
            ['name' => ['Core', 'Втулка', 'Vtulka'], 'type' => 'select_single', 'required' => true, 'filterable' => true, 'input' => 'dropdown', 'options' => [
                ['25 mm', '25 mm', '25 mm'], ['40 mm', '40 mm', '40 mm'], ['76 mm', '76 mm', '76 mm'],
            ]],
            ['name' => ['Colour', 'Цвет', 'Rangi'], 'type' => 'select_single', 'required' => true, 'filterable' => true, 'input' => 'dropdown', 'default' => ['White'],
                'swatches' => ['White' => '#FFFFFF', 'Black' => '#1D1F22', 'Cream' => '#F3E9D2'], 'options' => [
                    ['White', 'Белый', 'Oq'], ['Black', 'Чёрный', 'Qora'], ['Cream', 'Кремовый', 'Krem'], ['Other', 'Другой', 'Boshqa'],
                ]],
            ['name' => ['Edge', 'Край', 'Chet'], 'type' => 'select_single', 'required' => false, 'filterable' => true, 'input' => 'dropdown', 'options' => [
                ['Slit edge', 'Резаный край', 'Kesilgan chet'], ['Woven edge', 'Тканый край', "To'qilgan chet"],
            ]],
            ['name' => ['Printable sides', 'Печать на сторонах', 'Bosiladigan tomonlar'], 'type' => 'select_single', 'required' => false, 'filterable' => true, 'input' => 'dropdown', 'options' => [
                ['One side', 'Одна сторона', 'Bir tomon'], ['Both sides', 'Обе стороны', 'Ikki tomon'],
            ]],
            ['name' => ['Wash resistance', 'Стойкость к стирке', 'Yuvishga chidamlilik'], 'type' => 'select_single', 'required' => false, 'filterable' => true, 'input' => 'dropdown', 'options' => [
                ['Washable', 'Стирка', 'Yuviladigan'], ['Dry-clean resistant', 'Химчистка', 'Kimyoviy tozalashga chidamli'], ['Not washable', 'Не для стирки', 'Yuvilmaydigan'],
            ]],
            ['name' => ['Recommended ribbon type', 'Рекомендуемый тип риббона', 'Tavsiya etilgan ribbon turi'], 'type' => 'select_multiple', 'required' => false, 'filterable' => true, 'options' => [
                ['Wax-resin', 'Wax-resin', 'Wax-resin'], ['Resin', 'Resin', 'Resin'],
            ]],
            ['name' => ['Weight', 'Плотность', 'Zichligi'], 'type' => 'number', 'required' => false, 'filterable' => false, 'unit' => 'g/m²'],
        ];
    }

    public static function apply(): void
    {
        DB::transaction(function () {
            $category = static::category();

            foreach (static::parameters() as $order => $definition) {
                static::parameter($category, $definition, $order + 1);
            }

            static::removeTextileFromLabels();
        });
    }

    private static function category(): Category
    {
        if ($existing = Category::where('name->en', self::NAME['en'])->first()) {
            return $existing;
        }

        // Right after TT labels when that category exists, otherwise last.
        $labelsOrder = Category::where('name->en', 'TT labels')->value('sort_order');
        $sortOrder = $labelsOrder !== null ? $labelsOrder + 1 : ((int) Category::max('sort_order')) + 1;
        Category::where('sort_order', '>=', $sortOrder)->increment('sort_order');

        return Category::create([
            'name' => self::NAME,
            'slug' => array_map(fn (string $name) => Str::slug($name), self::NAME),
            'is_active' => true,
            'requires_subscription' => true,
            'sort_order' => $sortOrder,
            'icon' => 'label-roll',
            // One piece is a roll here: shown as "pcs (roll)" in seller forms.
            // An older migration runs this before the one that adds the column
            // (which then sets it itself).
            ...(Schema::hasColumn('categories', 'pcs_is_roll') ? ['pcs_is_roll' => true] : []),
        ]);
    }

    /** @param  array<string, mixed>  $definition */
    private static function parameter(Category $category, array $definition, int $sortOrder): void
    {
        $t = fn (array $label) => ['uz' => $label[2], 'ru' => $label[1], 'en' => $label[0]];
        $name = $t($definition['name']);

        if (CategoryParameter::where('category_id', $category->id)->where('name->en', $name['en'])->exists()) {
            return;
        }

        $parameter = CategoryParameter::create([
            'category_id' => $category->id,
            'name' => $name,
            'type' => $definition['type'],
            'unit' => $definition['unit'] ?? null,
            'is_required' => $definition['required'],
            'is_filterable' => $definition['filterable'],
            'sort_order' => $sortOrder,
            'input_style' => $definition['input'] ?? null,
            'min_value' => $definition['min'] ?? null,
        ]);

        foreach ($definition['options'] ?? [] as $index => $option) {
            $value = $t($option);

            CategoryParameterOption::create([
                'category_parameter_id' => $parameter->id,
                'value' => $value,
                'sort_order' => $index,
                'is_default' => in_array($value['en'], $definition['default'] ?? [], true),
                'swatch' => $definition['swatches'][$value['en']] ?? null,
            ]);
        }
    }

    /**
     * Textile now has its own category, so TT labels lose the "Textile /
     * satin" material. Kept when a product still uses it: its seller has
     * to move that product first.
     */
    private static function removeTextileFromLabels(): void
    {
        $option = CategoryParameterOption::where('value->en', 'Textile / satin')
            ->whereIn('category_parameter_id', CategoryParameter::where('name->en', 'Material')
                ->whereIn('category_id', Category::where('name->en', 'TT labels')->select('id'))->select('id'))
            ->first();

        if (! $option || DB::table('product_parameter_value_options')->where('category_parameter_option_id', $option->id)->exists()) {
            return;
        }

        if (Schema::hasTable('ribbon_label_compatibility')) {
            DB::table('ribbon_label_compatibility')->where('label_material_option_id', $option->id)->delete();
        }

        $option->delete();
    }
}
