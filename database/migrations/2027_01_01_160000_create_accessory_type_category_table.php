<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which accessory types go with which device category (Super Admin's
 * table), e.g. Thermal printhead with Label printers. The Accessory type
 * field gets a stable code so the rule does not depend on its name.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accessory_type_category', function (Blueprint $table) {
            $table->id();
            $table->foreignId('accessory_type_option_id')->constrained('category_parameter_options')->cascadeOnDelete();
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            // Explicit name: the default one is over MySQL's 64-character limit.
            $table->unique(['accessory_type_option_id', 'category_id'], 'accessory_type_category_pair_unique');
            $table->index('category_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accessory_type_category');
    }
};
