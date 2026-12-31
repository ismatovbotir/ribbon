<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Ribbons and both kinds of labels must carry the seller's own article
 * (owner, 2026-12-31): many are the seller's own brand or no-name, so the
 * article is what tells two of them apart. Safe to run again.
 */
class ArticleCategorySeeder extends Seeder
{
    public const CATEGORIES = ['Thermal transfer ribbons', 'TT labels', 'Textile labels'];

    public function run(): void
    {
        static::apply();
    }

    public static function apply(): void
    {
        DB::table('categories')->whereIn('name->en', self::CATEGORIES)->update(['requires_article' => true]);
    }
}
