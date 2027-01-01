<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * A category's address in the seller panel is /seller/category/{uuid}
 * (owner, 2026-12-31): the same in every language and unchanged when the
 * category is renamed. The storefront keeps its slugs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->uuid('uuid')->nullable();
        });

        foreach (DB::table('categories')->whereNull('uuid')->pluck('id') as $id) {
            DB::table('categories')->where('id', $id)->update(['uuid' => (string) Str::uuid()]);
        }

        Schema::table('categories', function (Blueprint $table) {
            $table->unique('uuid');
        });
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropUnique(['uuid']);
            $table->dropColumn('uuid');
        });
    }
};
