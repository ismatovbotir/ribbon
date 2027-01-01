<?php

use Database\Seeders\AccessoryFormSeeder;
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

            $table->unique(['accessory_type_option_id', 'category_id']);
        });

        AccessoryFormSeeder::apply();
    }

    public function down(): void
    {
        Schema::dropIfExists('accessory_type_category');
    }
};
