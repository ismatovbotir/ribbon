<?php

namespace Database\Seeders;

use App\Models\CategoryParameter;
use App\Services\RibbonLabelCompatibilityService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ribbon type × label material pairs as ribbon and printer makers recommend
 * them (Zebra, Ricoh, TSC selection guides): wax for paper, wax-resin for
 * coated paper and polypropylene, resin for films and for every textile
 * (care labels are washed and ironed). Materials are found by their English
 * names. Only adds pairs that are missing: nothing the Super Admin ticked is
 * removed, and it is safe to run again.
 */
class RecommendedCompatibilitySeeder extends Seeder
{
    /** Material parameter code => material (English) => ribbon types (English). */
    public const PAIRS = [
        CategoryParameter::CODE_LABEL_MATERIAL => [
            'Vellum' => ['Wax', 'Wax-resin'],
            'Coated paper (semi-gloss)' => ['Wax', 'Wax-resin'],
            'PP' => ['Wax-resin', 'Resin'],
            'PET' => ['Resin'],
            'Polyimide' => ['Resin'],
        ],
        CategoryParameter::CODE_TEXTILE_MATERIAL => [
            'Nylon taffeta' => ['Resin'],
            'Polyester satin' => ['Resin'],
            'Polyester taffeta' => ['Resin'],
            'Acetate satin' => ['Resin'],
            'Cotton' => ['Resin'],
            'Non-woven' => ['Resin'],
            'Tyvek' => ['Resin'],
            'TPU / silicone-feel' => ['Resin'],
        ],
    ];

    public function run(): void
    {
        static::apply();
    }

    public static function apply(): void
    {
        if (! Schema::hasTable(RibbonLabelCompatibilityService::TABLE)) {
            return;
        }

        $types = RibbonLabelCompatibilityService::typeParameter()?->options->keyBy(fn ($option) => $option->value['en'] ?? '');

        if (! $types) {
            return;
        }

        foreach (self::PAIRS as $code => $materials) {
            $options = CategoryParameter::with('options')->where('code', $code)->first()?->options->keyBy(fn ($option) => $option->value['en'] ?? '');

            foreach ($materials as $material => $typeNames) {
                foreach ($typeNames as $typeName) {
                    if (! isset($options[$material], $types[$typeName])) {
                        continue;
                    }

                    $pair = ['ribbon_type_option_id' => $types[$typeName]->id, 'label_material_option_id' => $options[$material]->id];

                    if (! DB::table(RibbonLabelCompatibilityService::TABLE)->where($pair)->exists()) {
                        DB::table(RibbonLabelCompatibilityService::TABLE)->insert($pair + ['created_at' => now(), 'updated_at' => now()]);
                    }
                }
            }
        }
    }
}
