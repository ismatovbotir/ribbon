<?php

use Database\Seeders\ArticleCategorySeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The seller's own article of a product, required in the categories flagged
 * for it (ribbons and labels) and unique inside one company.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('article', 60)->nullable();
            $table->index(['seller_id', 'article']);
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->boolean('requires_article')->default(false);
        });

        ArticleCategorySeeder::apply();
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['seller_id', 'article']);
            $table->dropColumn('article');
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('requires_article');
        });
    }
};
