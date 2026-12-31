<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * TT labels, textile labels, barcode scanners and PDAs get an "RFID"
 * question (owner, 2026-12-30). Label printers already have the same one:
 * two buttons, Yes / No, "No" by default. Optional, so labels already
 * listed stay valid; a storefront filter. Added last in each category;
 * skipped where the category is missing or already has it. Safe to run again.
 */
class LabelRfidSeeder extends Seeder
{
    private const CATEGORIES = ['TT labels', 'Textile labels', 'Barcode scanners', 'PDA / mobile computers'];

    public function run(): void
    {
        static::apply();
    }

    public static function apply(): void
    {
        foreach (self::CATEGORIES as $category) {
            $categoryId = DB::table('categories')->where('name->en', $category)->value('id');

            if (! $categoryId || DB::table('category_parameters')->where('category_id', $categoryId)->where('name->en', 'RFID')->exists()) {
                continue;
            }

            $parameterId = DB::table('category_parameters')->insertGetId([
                'category_id' => $categoryId,
                'name' => json_encode(['uz' => 'RFID', 'ru' => 'RFID', 'en' => 'RFID']),
                'type' => 'select_single',
                'is_required' => false,
                'is_filterable' => true,
                'sort_order' => ((int) DB::table('category_parameters')->where('category_id', $categoryId)->max('sort_order')) + 1,
                'input_style' => 'checkbox',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ([['uz' => 'Ha', 'ru' => 'Да', 'en' => 'Yes'], ['uz' => "Yo'q", 'ru' => 'Нет', 'en' => 'No']] as $index => $value) {
                DB::table('category_parameter_options')->insert([
                    'category_parameter_id' => $parameterId,
                    'value' => json_encode($value, JSON_UNESCAPED_UNICODE),
                    'sort_order' => $index,
                    'is_default' => $value['en'] === 'No',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }
}
