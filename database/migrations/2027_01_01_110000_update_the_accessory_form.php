<?php

use Database\Seeders\AccessoryFormSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Accessories: brand, model (optional), type, description and photos.
 * A category may now ask for a model without requiring it, and may ask
 * for a free-text description of the product.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->boolean('asks_model')->default(false);
            $table->boolean('asks_description')->default(false);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->text('description')->nullable();
        });

        AccessoryFormSeeder::apply();
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('description'));
        Schema::table('categories', fn (Blueprint $table) => $table->dropColumn(['asks_model', 'asks_description']));
    }
};
