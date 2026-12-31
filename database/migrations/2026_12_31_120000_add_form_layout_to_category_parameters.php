<?php

use Database\Seeders\ParameterFormLayoutSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where a field sits in the seller's product form (owner, 2026-12-31): a
 * titled group and a position inside it. Separate from `sort_order`, which
 * stays the order of the product title, the specification table and the
 * filters, so no existing title or address changes.
 *
 * Also turns "Labels across" into a typed number.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('category_parameters', function (Blueprint $table) {
            $table->string('group_code', 20)->nullable();
            $table->unsignedSmallInteger('form_order')->nullable();
        });

        ParameterFormLayoutSeeder::apply();
    }

    public function down(): void
    {
        Schema::table('category_parameters', fn (Blueprint $table) => $table->dropColumn(['group_code', 'form_order']));
    }
};
