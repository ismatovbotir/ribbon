<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

/**
 * Gives every listed product its short address (owner, 2027-01-01); see
 * Product::composeAddressLabel(). The address it had is kept in
 * `old_slugs` and forwards to the new one. Safe to run again.
 */
class ProductAddressSeeder extends Seeder
{
    public function run(): void
    {
        static::apply();
    }

    public static function apply(): void
    {
        if (! Schema::hasColumn('products', 'old_slugs')) {
            return;
        }

        Product::query()
            ->with(['brand', 'category.parameters.options', 'parameterValues.options'])
            ->orderBy('created_at')
            ->orderBy('id')
            ->each(fn (Product $product) => $product->refreshAddress());
    }
}
