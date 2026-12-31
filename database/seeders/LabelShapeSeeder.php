<?php

namespace Database\Seeders;

use App\Models\CategoryParameter;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The shape of a TT label (owner, 2026-12-31): rectangular by default, or
 * round. Optional, so labels already listed stay valid; the drawing shows
 * round labels as round. Safe to run again.
 */
class LabelShapeSeeder extends Seeder
{
    public function run(): void
    {
        static::apply();
    }

    public static function apply(): void
    {
        $categoryId = DB::table('categories')->where('name->en', 'TT labels')->value('id');

        if (! $categoryId || DB::table('category_parameters')->where('category_id', $categoryId)->where('code', CategoryParameter::CODE_LABEL_SHAPE)->exists()) {
            return;
        }

        // In the form it follows the black mark, at the end of the sizes.
        $blackMark = DB::table('category_parameters')->where('category_id', $categoryId)->where('code', CategoryParameter::CODE_LABEL_BLACK_MARK)->first();

        $parameterId = DB::table('category_parameters')->insertGetId([
            'category_id' => $categoryId,
            'code' => CategoryParameter::CODE_LABEL_SHAPE,
            'name' => json_encode(['uz' => 'Shakli', 'ru' => 'Форма', 'en' => 'Shape'], JSON_UNESCAPED_UNICODE),
            'type' => 'select_single',
            'is_required' => false,
            'is_filterable' => true,
            'sort_order' => ((int) DB::table('category_parameters')->where('category_id', $categoryId)->max('sort_order')) + 1,
            'input_style' => 'dropdown',
            'group_code' => 'size',
            'form_order' => $blackMark->form_order ?? null,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $options = [
            ['uz' => "To'rtburchak", 'ru' => 'Прямоугольная', 'en' => 'Rectangular'],
            ['uz' => 'Dumaloq', 'ru' => 'Круглая', 'en' => 'Round'],
        ];

        foreach ($options as $index => $value) {
            DB::table('category_parameter_options')->insert([
                'category_parameter_id' => $parameterId,
                'value' => json_encode($value, JSON_UNESCAPED_UNICODE),
                'sort_order' => $index,
                'is_default' => $index === 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
