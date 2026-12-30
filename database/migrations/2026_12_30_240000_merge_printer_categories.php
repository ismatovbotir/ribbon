<?php

use Database\Seeders\PrinterCategoryMergeSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Desktop and industrial printers become one "Label printers" category with
 * a "Class" choice (owner, 2026-12-30). `old_slugs` keeps a category's
 * earlier addresses so old links are redirected. On an empty database
 * (tests, first install) the catalog seeder does the merge.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->json('old_slugs')->nullable();
        });

        if (DB::table('categories')->exists()) {
            PrinterCategoryMergeSeeder::apply();
        }
    }

    public function down(): void
    {
        // The merge is left in place: products can't be told apart again.
        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('old_slugs');
        });
    }
};
