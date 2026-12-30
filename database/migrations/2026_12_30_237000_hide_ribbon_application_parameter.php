<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Data only: ribbons no longer ask "Application / industry" (owner,
 * 2026-12-30). The parameter is hidden from forms, filters and product
 * pages; saved values stay, and the admin can switch it back on.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('category_parameters')
            ->where('name->en', 'Application / industry')
            ->whereIn('category_id', DB::table('categories')->where('name->en', 'Thermal transfer ribbons')->select('id'))
            ->update(['is_active' => false]);
    }

    public function down(): void
    {
        // Data correction: nothing to restore.
    }
};
