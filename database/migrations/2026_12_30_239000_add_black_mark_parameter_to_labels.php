<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Data only: labels get a "Black mark" question (owner, 2026-12-30), placed
 * right after "Gap": two buttons, "No black mark" by default. Optional, so
 * labels already listed stay valid. Skipped when the label category is
 * missing or the parameter already exists.
 */
return new class extends Migration
{
    public function up(): void
    {
        $categoryId = DB::table('categories')->where('name->en', 'TT labels')->value('id');

        if (! $categoryId || DB::table('category_parameters')->where('category_id', $categoryId)->where('name->en', 'Black mark')->exists()) {
            return;
        }

        $gapOrder = DB::table('category_parameters')->where('category_id', $categoryId)->where('name->en', 'Gap')->value('sort_order');
        $sortOrder = $gapOrder !== null
            ? $gapOrder + 1
            : ((int) DB::table('category_parameters')->where('category_id', $categoryId)->max('sort_order')) + 1;

        DB::table('category_parameters')->where('category_id', $categoryId)->where('sort_order', '>=', $sortOrder)->increment('sort_order');

        $parameterId = DB::table('category_parameters')->insertGetId([
            'category_id' => $categoryId,
            'name' => json_encode(['uz' => 'Qora belgi', 'ru' => 'Чёрная метка', 'en' => 'Black mark'], JSON_UNESCAPED_UNICODE),
            'type' => 'select_single',
            'is_required' => false,
            'is_filterable' => true,
            'sort_order' => $sortOrder,
            'input_style' => 'buttons',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $options = [
            ['uz' => 'Qora belgili', 'ru' => 'С чёрной меткой', 'en' => 'With black mark'],
            ['uz' => 'Qora belgisiz', 'ru' => 'Без чёрной метки', 'en' => 'No black mark'],
        ];

        foreach ($options as $index => $value) {
            DB::table('category_parameter_options')->insert([
                'category_parameter_id' => $parameterId,
                'value' => json_encode($value, JSON_UNESCAPED_UNICODE),
                'sort_order' => $index,
                'is_default' => $value['en'] === 'No black mark',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Data addition: left in place.
    }
};
