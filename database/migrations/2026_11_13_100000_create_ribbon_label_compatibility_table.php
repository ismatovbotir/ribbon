<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ribbon ↔ label compatibility is set by the Super Admin as one matrix
 * (ribbon type option × label material option), not ticked by each seller,
 * so a seller can't claim a wrong material by mistake.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ribbon_label_compatibility', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ribbon_type_option_id')->constrained('category_parameter_options')->cascadeOnDelete();
            $table->foreignId('label_material_option_id')->constrained('category_parameter_options')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['ribbon_type_option_id', 'label_material_option_id'], 'rlc_pair_unique');
            $table->index('label_material_option_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ribbon_label_compatibility');
    }
};
