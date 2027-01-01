<?php

use Database\Seeders\ProductAddressSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Product addresses keep only brand, model and the key fields. Every
 * product gets its short address; the long one is remembered and forwards
 * to it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->json('old_slugs')->nullable();
        });

        ProductAddressSeeder::apply();
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('old_slugs'));
    }
};
