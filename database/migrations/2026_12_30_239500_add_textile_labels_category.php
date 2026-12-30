<?php

use Database\Seeders\TextileLabelCategorySeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Data only: the paid "Textile labels" category with its parameters, and
 * TT labels lose the "Textile / satin" material (owner, 2026-12-30). On an
 * empty database (tests, first install) there is nothing to add to: the
 * catalog seeder creates it there.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('categories')->exists()) {
            TextileLabelCategorySeeder::apply();
        }
    }

    public function down(): void
    {
        // Data addition: left in place.
    }
};
