<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A banner can be drawn by the site from text instead of an uploaded
 * picture (owner, 2026-12-30): `design` holds its headline, subline and
 * button text per language plus a theme. Such a banner has no image, so
 * `image_path` becomes optional. Existing banners are untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('banners', function (Blueprint $table) {
            $table->string('image_path')->nullable()->change();
        });

        if (! Schema::hasColumn('banners', 'design')) {
            Schema::table('banners', function (Blueprint $table) {
                $table->json('design')->nullable();
            });
        }
    }

    public function down(): void
    {
        // image_path stays optional: designed banners have no picture.
        Schema::table('banners', function (Blueprint $table) {
            $table->dropColumn('design');
        });
    }
};
