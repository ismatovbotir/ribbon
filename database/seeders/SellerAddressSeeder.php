<?php

namespace Database\Seeders;

use App\Models\Seller;
use Illuminate\Database\Seeder;

/**
 * Gives every company without a public address (slug) one. A company that
 * registers through the site gets its address on save; companies written
 * by a seeder with model events off did not, so they had no public page
 * and were missing from the sellers list. Safe to run again.
 */
class SellerAddressSeeder extends Seeder
{
    public function run(): void
    {
        static::apply();
    }

    public static function apply(): void
    {
        Seller::query()->where(fn ($query) => $query->whereNull('slug')->orWhere('slug', ''))->orderBy('id')
            ->each(function (Seller $seller) {
                if (filled($seller->name)) {
                    $seller->forceFill(['slug' => Seller::uniqueSlug($seller->name, $seller->id)])->saveQuietly();
                }
            });
    }
}
