<?php

use Database\Seeders\ProductModelSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A device is bought by its model (owner, 2026-12-31): printers, scanners
 * and mobile computers ask for a required model name, written right after
 * the brand in the title. Which categories ask is a flag on the category.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('model', 80)->nullable();
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->boolean('requires_model')->default(false);
        });

        ProductModelSeeder::apply();
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('model');
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('requires_model');
        });
    }
};
