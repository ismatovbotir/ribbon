<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('category_parameter_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_parameter_id')->constrained()->cascadeOnDelete();
            // JSON keyed by locale, required in all 3 — app-validated.
            // Only applicable when the parent parameter's type is
            // select_single or select_multiple.
            $table->json('value');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_default')->default(false);
            // Colour dot next to the option's name, e.g. #1D1F22.
            $table->string('swatch', 7)->nullable();
            $table->timestamps();

            $table->index(['category_parameter_id', 'sort_order'], 'cpo_parameter_sort_index');
        });

        // category_parameters.show_when_option_id points back here; on SQLite
        // that key is already declared by the parameters migration.
        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('category_parameters', function (Blueprint $table) {
                $table->foreign('show_when_option_id')->references('id')->on('category_parameter_options')->nullOnDelete();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('category_parameters', function (Blueprint $table) {
                $table->dropForeign(['show_when_option_id']);
            });
        }

        Schema::dropIfExists('category_parameter_options');
    }
};
