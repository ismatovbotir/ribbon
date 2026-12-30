<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Optional codes a seller keeps per product to connect it with their own
 * systems: ERP code (unique per seller when filled) and accounting code, the 17-character class code and the
 * 9-character package code.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('erp_code', 64)->nullable();
            $table->string('acc_code', 64)->nullable();
            $table->string('class_code', 17)->nullable();
            $table->string('package_code', 9)->nullable();

            // An ERP code may be empty, but a filled one is unique inside one company.
            $table->unique(['seller_id', 'erp_code']);
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique(['seller_id', 'erp_code']);
            $table->dropColumn(['erp_code', 'acc_code', 'class_code', 'package_code']);
        });
    }
};
