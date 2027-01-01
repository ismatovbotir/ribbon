<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A seller's VAT status is set by the Super Admin. The Owner may ask for a
 * re-check, one open request at a time. Each row is also the record of who
 * changed the status and when.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seller_vat_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            // Empty when the Super Admin changed the status without being asked.
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('status_before')->nullable();
            // payer | not_payer | declined; empty while the request is open.
            $table->string('decision', 20)->nullable();
            $table->string('reason', 500)->nullable();
            $table->foreignId('answered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('answered_at')->nullable();
            $table->timestamps();

            $table->index(['seller_id', 'answered_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seller_vat_requests');
    }
};
