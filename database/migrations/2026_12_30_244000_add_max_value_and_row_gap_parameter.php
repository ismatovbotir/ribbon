<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Number parameters get an optional largest allowed value, and TT labels
 * get "Gap between labels in a row" (owner, 2026-12-30): mm, 0 by default,
 * at most 5, placed right after "Labels across". Optional, so labels already
 * listed stay valid. The parameter is skipped when the label category is
 * missing or it already exists.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('category_parameters', 'max_value')) {
            Schema::table('category_parameters', function (Blueprint $table) {
                $table->decimal('max_value', 12, 3)->nullable();
            });
        }

        $categoryId = DB::table('categories')->where('name->en', 'TT labels')->value('id');

        if (! $categoryId || DB::table('category_parameters')->where('category_id', $categoryId)->where('name->en', 'Gap between labels in a row')->exists()) {
            return;
        }

        $acrossOrder = DB::table('category_parameters')->where('category_id', $categoryId)->where('name->en', 'Labels across')->value('sort_order');
        $sortOrder = $acrossOrder !== null
            ? $acrossOrder + 1
            : ((int) DB::table('category_parameters')->where('category_id', $categoryId)->max('sort_order')) + 1;

        DB::table('category_parameters')->where('category_id', $categoryId)->where('sort_order', '>=', $sortOrder)->increment('sort_order');

        DB::table('category_parameters')->insert([
            'category_id' => $categoryId,
            'name' => json_encode(['uz' => 'Qatordagi yorliqlar orasidagi oraliq', 'ru' => 'Зазор между этикетками в ряду', 'en' => 'Gap between labels in a row'], JSON_UNESCAPED_UNICODE),
            'type' => 'number',
            'unit' => 'mm',
            'is_required' => false,
            'is_filterable' => false,
            'sort_order' => $sortOrder,
            'default_number' => 0,
            'min_value' => 0,
            'max_value' => 5,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // The parameter is left in place; only the column is removed.
        if (Schema::hasColumn('category_parameters', 'max_value')) {
            Schema::table('category_parameters', function (Blueprint $table) {
                $table->dropColumn('max_value');
            });
        }
    }
};
