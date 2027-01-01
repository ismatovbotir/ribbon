<?php

use Database\Seeders\SellerAddressSeeder;
use Illuminate\Database\Migrations\Migration;

/** Companies without a public address get one, so they have a page and appear in the sellers list. */
return new class extends Migration
{
    public function up(): void
    {
        SellerAddressSeeder::apply();
    }

    public function down(): void
    {
        // Addresses stay.
    }
};
