<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The categories whose products need a model name (owner, 2026-12-31).
 * Devices listed before the field existed kept their model in the free
 * "Extra" text, so it moves over. Their stored title and address stay as
 * they are until the seller next saves the product. Safe to run again.
 */
class ProductModelSeeder extends Seeder
{
    public const CATEGORIES = ['Label printers', 'Barcode scanners', 'PDA / mobile computers'];

    public function run(): void
    {
        static::apply();
    }

    public static function apply(): void
    {
        if (! Schema::hasColumn('categories', 'requires_model')) {
            return;
        }

        DB::table('categories')->whereIn('name->en', self::CATEGORIES)->update(['requires_model' => true]);

        $moved = DB::table('products')
            ->whereIn('category_id', DB::table('categories')->where('requires_model', true)->select('id'))
            ->whereNull('model')
            ->whereNotNull('name_extra')
            ->where('name_extra', '!=', '')
            ->get(['id', 'name_extra']);

        foreach ($moved as $product) {
            DB::table('products')->where('id', $product->id)->update(['model' => mb_substr(trim($product->name_extra), 0, 80), 'name_extra' => null]);
        }
    }
}
