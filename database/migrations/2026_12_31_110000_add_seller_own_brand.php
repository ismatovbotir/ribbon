<?php

use Database\Seeders\SellerBrandCategorySeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A seller's own brand (owner, 2026-12-31): the company may enter a brand
 * name; it becomes a brand row owned by that company (`brands.seller_id`)
 * that only this seller can choose, and only in categories flagged
 * `allows_seller_brand` (ribbons, TT labels, Textile labels).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sellers', function (Blueprint $table) {
            $table->string('brand_name', 60)->nullable();
        });

        Schema::table('brands', function (Blueprint $table) {
            $table->foreignId('seller_id')->nullable()->unique()->constrained()->nullOnDelete();
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->boolean('allows_seller_brand')->default(false);
        });

        SellerBrandCategorySeeder::apply();
    }

    public function down(): void
    {
        Schema::table('categories', fn (Blueprint $table) => $table->dropColumn('allows_seller_brand'));
        Schema::table('brands', fn (Blueprint $table) => $table->dropConstrainedForeignId('seller_id'));
        Schema::table('sellers', fn (Blueprint $table) => $table->dropColumn('brand_name'));
    }
};
