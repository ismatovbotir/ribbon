<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** From the business register; null for sellers added before this. */
    public function up(): void
    {
        Schema::table('sellers', function (Blueprint $table) {
            $table->string('vat_reg_code', 20)->nullable();
            $table->string('district_code', 10)->nullable();
            $table->json('branches')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sellers', function (Blueprint $table) {
            $table->dropColumn(['vat_reg_code', 'district_code', 'branches']);
        });
    }
};
