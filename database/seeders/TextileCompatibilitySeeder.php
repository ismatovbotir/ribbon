<?php

namespace Database\Seeders;

use App\Models\CategoryParameter;
use App\Services\RibbonLabelCompatibilityService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A starting point for ribbon ↔ textile label compatibility: Resin ribbons
 * with every textile material (care labels are washed, and only resin
 * holds). Applied only while no textile pair exists, so it never overrides
 * what the Super Admin ticked. Safe to run again.
 */
class TextileCompatibilitySeeder extends Seeder
{
    public function run(): void
    {
        static::apply();
    }

    public static function apply(): void
    {
        if (! Schema::hasTable(RibbonLabelCompatibilityService::TABLE)) {
            return;
        }

        $resin = RibbonLabelCompatibilityService::typeParameter()?->options->firstWhere(fn ($option) => ($option->value['en'] ?? null) === 'Resin');
        $materialIds = CategoryParameter::with('options')->where('code', CategoryParameter::CODE_TEXTILE_MATERIAL)->first()?->options->pluck('id')->all() ?? [];

        if (! $resin || $materialIds === [] || DB::table(RibbonLabelCompatibilityService::TABLE)->whereIn('label_material_option_id', $materialIds)->exists()) {
            return;
        }

        DB::table(RibbonLabelCompatibilityService::TABLE)->insert(array_map(fn (int $materialId) => [
            'ribbon_type_option_id' => $resin->id,
            'label_material_option_id' => $materialId,
            'created_at' => now(),
            'updated_at' => now(),
        ], $materialIds));
    }
}
