<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How a parameter is asked in the seller's product form, set per parameter
 * in the admin: the kind of input, a default value, a minimum, an example
 * text, whether it is shown at all, and when it depends on another answer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('category_parameters', function (Blueprint $table) {
            // select_single only: 'buttons' or 'dropdown'; null = dropdown.
            $table->string('input_style', 16)->nullable();
            $table->decimal('default_number', 12, 3)->nullable();
            $table->decimal('min_value', 12, 3)->nullable();
            // Example shown inside an empty text field, JSON per locale.
            $table->json('placeholder')->nullable();
            // false = removed from forms, filters and product pages; stored values are kept.
            $table->boolean('is_active')->default(true);
            // Shown only when this option of another parameter of the same category is chosen.
            $table->unsignedBigInteger('show_when_option_id')->nullable();
        });

        Schema::table('category_parameter_options', function (Blueprint $table) {
            $table->boolean('is_default')->default(false);
            // Colour dot next to the option's name, e.g. #1D1F22.
            $table->string('swatch', 7)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('category_parameters', function (Blueprint $table) {
            $table->dropColumn(['input_style', 'default_number', 'min_value', 'placeholder', 'is_active', 'show_when_option_id']);
        });

        Schema::table('category_parameter_options', function (Blueprint $table) {
            $table->dropColumn(['is_default', 'swatch']);
        });
    }
};
