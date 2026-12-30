<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Stable codes for the ribbon parameters the automatic ribbon drawing reads
 * (App\Support\RibbonPicture). Same approach as the ribbon/label
 * compatibility migration: found by English name inside the ribbon category,
 * skipped when missing or already coded.
 */
return new class extends Migration
{
    private const CODES = [
        'Length' => 'ribbon_length',
        'Ink side' => 'ribbon_ink_side',
        'Core' => 'ribbon_core',
        'Notch' => 'ribbon_notch',
        'Colour' => 'ribbon_colour',
    ];

    public function up(): void
    {
        $categoryId = DB::table('category_parameters')->where('code', 'ribbon_width')->value('category_id');

        if (! $categoryId) {
            return;
        }

        foreach (self::CODES as $name => $code) {
            if (DB::table('category_parameters')->where('category_id', $categoryId)->where('code', $code)->exists()) {
                continue;
            }

            $id = DB::table('category_parameters')->where('category_id', $categoryId)->whereNull('code')->where('name->en', $name)->value('id');

            if ($id) {
                DB::table('category_parameters')->where('id', $id)->update(['code' => $code]);
            }
        }
    }

    public function down(): void
    {
        DB::table('category_parameters')->whereIn('code', array_values(self::CODES))->update(['code' => null]);
    }
};
