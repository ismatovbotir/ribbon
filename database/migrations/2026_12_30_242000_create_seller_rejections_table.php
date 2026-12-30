<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A rejected company application is deleted (the applicant may not be the
 * company's owner, and the INN must be free for the real one). This is the
 * record that stays: which company, who applied, who refused it and why.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seller_rejections', function (Blueprint $table) {
            $table->id();
            $table->string('vat_number');
            $table->string('company_name');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('rejected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason');
            $table->timestamp('created_at')->nullable();

            $table->index(['user_id', 'created_at']);
            $table->index('vat_number');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seller_rejections');
    }
};
