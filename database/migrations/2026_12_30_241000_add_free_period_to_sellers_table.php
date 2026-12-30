<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The one-time free period for paid categories (owner, 2026-12-30): it
 * starts when a seller's first paid-category product is approved.
 * Sellers who already have a paid-until date or products in paid
 * categories are left as they are: they are marked as not eligible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sellers', function (Blueprint $table) {
            $table->boolean('free_period_eligible')->default(true);
            $table->date('free_period_starts_on')->nullable();
        });

        DB::table('sellers')
            ->where(fn ($query) => $query
                ->whereNotNull('subscription_paid_until')
                ->orWhereIn('id', DB::table('products')
                    ->join('categories', 'categories.id', '=', 'products.category_id')
                    ->where('categories.requires_subscription', true)
                    ->select('products.seller_id')))
            ->update(['free_period_eligible' => false]);
    }

    public function down(): void
    {
        Schema::table('sellers', function (Blueprint $table) {
            $table->dropColumn(['free_period_eligible', 'free_period_starts_on']);
        });
    }
};
