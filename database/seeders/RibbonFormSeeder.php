<?php

namespace Database\Seeders;

use App\Models\CategoryParameter;
use App\Services\RibbonLabelCompatibilityService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The ribbon form (owner, 2026-12-31):
 *  - a fourth ribbon type, "Wash care (resin)": the resin made for textile
 *    care labels, paired with every textile material;
 *  - ink side, core and printhead type are chosen from a list, notch and
 *    TTO with one tick box each, instead of buttons. The answers and the
 *    defaults stay as they are.
 * Safe to run again.
 */
class RibbonFormSeeder extends Seeder
{
    public const WASH_CARE = 'Wash care (resin)';

    public function run(): void
    {
        static::apply();
    }

    public static function apply(): void
    {
        $categoryId = DB::table('categories')->where('name->en', 'Thermal transfer ribbons')->value('id');

        if (! $categoryId) {
            return;
        }

        $ribbon = fn () => DB::table('category_parameters')->where('category_id', $categoryId)->where('type', 'select_single');

        $ribbon()->whereIn('name->en', ['Ink side', 'Core', 'Printhead type'])->update(['input_style' => CategoryParameter::INPUT_DROPDOWN]);
        // Ticked is the first answer: "Notched", "Yes".
        $ribbon()->whereIn('name->en', ['Notch', 'TTO'])->update(['input_style' => CategoryParameter::INPUT_CHECKBOX]);

        $typeId = $ribbon()->where('code', CategoryParameter::CODE_RIBBON_TYPE)->value('id');

        if (! $typeId) {
            return;
        }

        $washCareId = DB::table('category_parameter_options')->where('category_parameter_id', $typeId)->where('value->en', self::WASH_CARE)->value('id')
            ?? DB::table('category_parameter_options')->insertGetId([
                'category_parameter_id' => $typeId,
                'value' => json_encode(array_fill_keys(['uz', 'ru', 'en'], self::WASH_CARE)),
                'sort_order' => ((int) DB::table('category_parameter_options')->where('category_parameter_id', $typeId)->max('sort_order')) + 1,
                'is_default' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        if (! Schema::hasTable(RibbonLabelCompatibilityService::TABLE)) {
            return;
        }

        $materialIds = DB::table('category_parameter_options')
            ->whereIn('category_parameter_id', DB::table('category_parameters')->where('code', CategoryParameter::CODE_TEXTILE_MATERIAL)->select('id'))
            ->pluck('id');

        foreach ($materialIds as $materialId) {
            $pair = ['ribbon_type_option_id' => $washCareId, 'label_material_option_id' => $materialId];

            if (! DB::table(RibbonLabelCompatibilityService::TABLE)->where($pair)->exists()) {
                DB::table(RibbonLabelCompatibilityService::TABLE)->insert($pair + ['created_at' => now(), 'updated_at' => now()]);
            }
        }
    }
}
