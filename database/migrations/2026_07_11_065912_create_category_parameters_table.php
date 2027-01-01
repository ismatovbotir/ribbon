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
        Schema::create('category_parameters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            // Stable machine code for parameters that have business rules; translated names can change.
            $table->string('code')->nullable();
            // JSON keyed by locale, required in all 3 — app-validated.
            $table->json('name');
            $table->enum('type', ['text', 'number', 'select_single', 'select_multiple']);
            // Unit label (e.g. "mm", "dpi", "m/s") — only meaningful when type = number.
            $table->string('unit')->nullable();
            $table->boolean('is_required')->default(false);
            $table->boolean('is_filterable')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            // select_single only: 'buttons', 'dropdown' or 'checkbox'; null = dropdown.
            $table->string('input_style', 16)->nullable();
            $table->decimal('default_number', 12, 3)->nullable();
            $table->decimal('min_value', 12, 3)->nullable();
            $table->decimal('max_value', 12, 3)->nullable();
            // Example shown inside an empty text field, JSON per locale.
            $table->json('placeholder')->nullable();
            // false = removed from forms, filters and product pages; stored values are kept.
            $table->boolean('is_active')->default(true);
            // Shown only when this option of another parameter of the same category is
            // chosen. A deleted option leaves the parameter always shown.
            $table->unsignedBigInteger('show_when_option_id')->nullable()->index();
            // Place of the field in the product form.
            $table->string('group_code', 20)->nullable();
            $table->unsignedSmallInteger('form_order')->nullable();
            $table->timestamps();

            $table->unique(['category_id', 'code']);
            $table->index(['category_id', 'sort_order']);
            // Catalog filter sidebar: filterable parameters of one category.
            $table->index(['category_id', 'is_filterable', 'sort_order'], 'category_parameters_filterable_index');

            // The options table comes next. SQLite accepts the reference now (and
            // would lose the `type` check if the key were added later); other
            // databases get it in the options migration.
            if (DB::getDriverName() === 'sqlite') {
                $table->foreign('show_when_option_id')->references('id')->on('category_parameter_options')->nullOnDelete();
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('category_parameters');
    }
};
