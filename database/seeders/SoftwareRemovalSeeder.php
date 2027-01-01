<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * The "Label design & printing software" category is gone (owner,
 * 2027-01-01). It is deleted with its fields, brand links and every
 * product in it, the same way as the spare parts category; its address
 * answers "not found". Brands stay. Safe to run again.
 */
class SoftwareRemovalSeeder extends Seeder
{
    public const CATEGORY = 'Label design & printing software';

    public function run(): void
    {
        static::apply();
    }

    public static function apply(): void
    {
        SparePartsRemovalSeeder::remove(self::CATEGORY);
    }
}
