<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The "Printheads & spare parts" category is gone (owner, 2026-12-31):
 * Ribbon does not list printheads or spare parts. The category is deleted
 * with its fields, brand links and every product in it (their prices,
 * answers, pictures and request lines go with them); its address answers
 * "not found". Safe to run again.
 */
class SparePartsRemovalSeeder extends Seeder
{
    public const CATEGORY = 'Printheads & spare parts';

    public function run(): void
    {
        static::apply();
    }

    public static function apply(): void
    {
        static::remove(self::CATEGORY);
    }

    /** Deletes one category, found by its English name, with everything in it. */
    public static function remove(string $category): void
    {
        $categoryId = DB::table('categories')->where('name->en', $category)->value('id');

        if (! $categoryId) {
            return;
        }

        $pictures = [];

        DB::transaction(function () use ($categoryId, &$pictures) {
            $productIds = DB::table('products')->where('category_id', $categoryId)->pluck('id');
            $pictures = DB::table('product_images')->whereIn('product_id', $productIds)->pluck('path')->all();

            // Rows that hang on a product or a category leave with it (cascade).
            DB::table('products')->whereIn('id', $productIds)->delete();
            DB::table('categories')->where('id', $categoryId)->delete();
        });

        // Files only once the rows are really gone.
        Storage::disk('public')->delete(array_filter($pictures));
    }
}
