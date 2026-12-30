<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A fourth unit, "roll" (owner, 2026-12-30). The unit columns were a fixed
 * list of three (pcs/pack/box); they become plain text so "roll" fits. The
 * allowed units are checked in the application (Category::units()).
 *
 * Per category: `sells_in_rolls` adds the roll unit (TT labels: pcs, roll,
 * pack, box), `pcs_is_roll` only says that one piece is a roll (Textile
 * labels: pcs, pack, box). Existing prices are untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_prices', function (Blueprint $table) {
            $table->string('unit', 8)->change();
        });

        Schema::table('offer_request_items', function (Blueprint $table) {
            $table->string('unit', 8)->change();
        });

        Schema::table('categories', function (Blueprint $table) {
            if (! Schema::hasColumn('categories', 'sells_in_rolls')) {
                $table->boolean('sells_in_rolls')->default(false);
            }
            if (! Schema::hasColumn('categories', 'pcs_is_roll')) {
                $table->boolean('pcs_is_roll')->default(false);
            }
        });

        DB::table('categories')->where('name->en', 'TT labels')->update(['sells_in_rolls' => true]);
        DB::table('categories')->where('name->en', 'Textile labels')->update(['pcs_is_roll' => true]);
    }

    public function down(): void
    {
        // The unit columns stay text: rows with "roll" would not fit the old list.
        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn(['sells_in_rolls', 'pcs_is_roll']);
        });
    }
};
