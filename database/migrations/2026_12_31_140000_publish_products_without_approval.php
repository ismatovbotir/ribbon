<?php

use App\Models\Product;
use App\Services\SubscriptionService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A seller's new product goes live at once, without staff approval (owner,
 * 2026-12-31). The Super Admin gets a list of products he has not looked at
 * yet and ticks "I saw it": `seen_at` / `seen_by`. Empty = not seen.
 *
 * Products that staff already decided on count as seen. Products waiting
 * for approval are published and join the "not seen" list.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->timestamp('seen_at')->nullable();
            // A plain column: a foreign key makes SQLite rebuild the table, which breaks its slug indexes.
            $table->unsignedBigInteger('seen_by')->nullable();
            $table->index(['status', 'seen_at']);
        });

        DB::table('products')->where('status', '!=', 'pending')->update([
            'seen_at' => DB::raw('coalesce(moderated_at, updated_at)'),
            'seen_by' => DB::raw('moderated_by'),
        ]);

        // A price is required on every listing, so one without it stays pending.
        $waiting = DB::table('products')
            ->where('status', 'pending')
            ->whereExists(fn ($query) => $query->from('product_prices')->whereColumn('product_prices.product_id', 'products.id'))
            ->whereNotExists(fn ($query) => $query->from('product_prices')->whereColumn('product_prices.product_id', 'products.id')->where('price', '<=', 0))
            ->pluck('id');

        foreach ($waiting as $id) {
            DB::table('products')->where('id', $id)->update(['status' => 'approved', 'rejection_reason' => null]);

            // The free period starts with the first live product in a paid category.
            if ($product = Product::find($id)) {
                app(SubscriptionService::class)->startFreePeriod($product);
            }
        }
    }

    public function down(): void
    {
        // Published products stay published: which ones were waiting is not kept.
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['status', 'seen_at']);
            $table->dropColumn(['seen_by', 'seen_at']);
        });
    }
};
