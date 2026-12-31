<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The label's adhesive is chosen from a list, not from buttons (owner,
 * 2026-12-31). The answers and the default stay as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('category_parameters')
            ->whereIn('category_id', DB::table('categories')->where('name->en', 'TT labels')->select('id'))
            ->where('name->en', 'Adhesive')
            ->where('type', 'select_single')
            ->update(['input_style' => 'dropdown']);
    }

    public function down(): void
    {
        // How a field is asked is an admin setting from here on.
    }
};
