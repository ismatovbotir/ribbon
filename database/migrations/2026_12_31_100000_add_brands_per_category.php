<?php

use Database\Seeders\BrandCategorySeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adds the agreed brand list and matches each brand to its categories
 * (owner, 2026-12-31). Only adds what is missing; nothing is removed.
 */
return new class extends Migration
{
    public function up(): void
    {
        // A fresh install has no categories yet: there CatalogSeeder applies the list after creating them.
        if (DB::table('categories')->exists()) {
            BrandCategorySeeder::apply();
        }
    }

    public function down(): void
    {
        // Brands and their matches are admin data from here on.
    }
};
