<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Categories where a seller may sell under their own brand (owner,
 * 2026-12-31): ribbons and both label categories, where rolls are usually
 * slit or converted by the seller. Found by English name; safe to run again.
 */
class SellerBrandCategorySeeder extends Seeder
{
    public const CATEGORIES = ['Thermal transfer ribbons', 'TT labels', 'Textile labels'];

    public function run(): void
    {
        static::apply();
    }

    public static function apply(): void
    {
        if (Schema::hasColumn('categories', 'allows_seller_brand')) {
            DB::table('categories')->whereIn('name->en', self::CATEGORIES)->update(['allows_seller_brand' => true]);
        }
    }
}
