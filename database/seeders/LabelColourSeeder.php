<?php

namespace Database\Seeders;

use App\Models\CategoryParameter;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The colour of a TT label's face (owner, 2026-12-31): picked with a colour
 * picker and stored as its code (#RRGGBB). Optional: a label without it is
 * white. The drawing uses it; it stays out of the product's title. Safe to
 * run again.
 */
class LabelColourSeeder extends Seeder
{
    public function run(): void
    {
        static::apply();
    }

    public static function apply(): void
    {
        $categoryId = DB::table('categories')->where('name->en', 'TT labels')->value('id');

        if (! $categoryId || DB::table('category_parameters')->where('category_id', $categoryId)->where('code', CategoryParameter::CODE_LABEL_COLOUR)->exists()) {
            return;
        }

        // In the form it follows the material.
        $material = DB::table('category_parameters')->where('category_id', $categoryId)->where('code', CategoryParameter::CODE_LABEL_MATERIAL)->first();

        DB::table('category_parameters')->insert([
            'category_id' => $categoryId,
            'code' => CategoryParameter::CODE_LABEL_COLOUR,
            'name' => json_encode(['uz' => 'Yorliq rangi', 'ru' => 'Цвет этикетки', 'en' => 'Label colour'], JSON_UNESCAPED_UNICODE),
            'type' => 'text',
            'is_required' => false,
            'is_filterable' => false,
            'sort_order' => ((int) DB::table('category_parameters')->where('category_id', $categoryId)->max('sort_order')) + 1,
            'input_style' => CategoryParameter::INPUT_COLOUR,
            'group_code' => 'main',
            'form_order' => $material->form_order ?? null,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
