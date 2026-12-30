<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Gives the TT label and textile label parameters the stable codes their
 * drawing is made from (App\Support\LabelPicture). Found by English name
 * inside each category; a parameter that already has a code, or a code
 * already used in the category, is left alone. Safe to run again.
 */
class LabelPictureCodeSeeder extends Seeder
{
    private const CODES = [
        'TT labels' => [
            'Height' => 'label_height', 'Labels per roll' => 'label_per_roll', 'Gap' => 'label_gap', 'Black mark' => 'label_black_mark',
            'Core' => 'label_core', 'Liner colour' => 'label_liner', 'Labels across' => 'label_across', 'Gap between labels in a row' => 'label_row_gap',
            'RFID' => 'label_rfid',
        ],
        'Textile labels' => [
            'Material' => 'textile_material', 'Width' => 'textile_width', 'Length' => 'textile_length', 'Core' => 'textile_core', 'Colour' => 'textile_colour',
            'RFID' => 'textile_rfid',
        ],
    ];

    public function run(): void
    {
        static::apply();
    }

    public static function apply(): void
    {
        foreach (self::CODES as $category => $codes) {
            $categoryId = DB::table('categories')->where('name->en', $category)->value('id');

            if (! $categoryId) {
                continue;
            }

            foreach ($codes as $name => $code) {
                if (DB::table('category_parameters')->where('category_id', $categoryId)->where('code', $code)->exists()) {
                    continue;
                }

                $id = DB::table('category_parameters')->where('category_id', $categoryId)->whereNull('code')->where('name->en', $name)->value('id');

                if ($id) {
                    DB::table('category_parameters')->where('id', $id)->update(['code' => $code]);
                }
            }
        }
    }
}
