<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Textile labels: edge, printable sides and wash resistance are chosen from
 * a list, not from buttons, like the TT label form (owner, 2026-12-31).
 * The answers stay as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('category_parameters')
            ->whereIn('category_id', DB::table('categories')->where('name->en', 'Textile labels')->select('id'))
            ->whereIn('name->en', ['Edge', 'Printable sides', 'Wash resistance'])
            ->where('type', 'select_single')
            ->update(['input_style' => 'dropdown']);
    }

    public function down(): void
    {
        // How a field is asked is an admin setting from here on.
    }
};
