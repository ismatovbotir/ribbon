<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('offer_request_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offer_request_id')->constrained()->cascadeOnDelete();
            // Restrict: deleting a product must never take buyer requests with it.
            $table->foreignUlid('product_id')->constrained()->restrictOnDelete();
            // Denormalized alongside product_id rather than joined through
            // it: staff need to see/group the per-seller split directly
            // without an extra join, and a product's seller never changes
            // after creation, so this isn't a normalization risk.
            $table->foreignId('seller_id')->constrained()->restrictOnDelete();
            // Matches product_prices.unit — the buyer selects a specific
            // unit/quantity combination when adding an item.
            $table->string('unit', 8);
            $table->unsignedInteger('quantity');
            // Snapshot of that unit's price at the moment the buyer
            // submitted the request, since product_prices.price can change
            // later and the historical request should preserve what the
            // buyer actually saw.
            $table->decimal('price_at_request', 12, 2);
            $table->timestamps();

            $table->index('offer_request_id');
            // Seller sees only their own items of each request.
            $table->index(['seller_id', 'offer_request_id']);
            $table->index('product_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('offer_request_items');
    }
};
