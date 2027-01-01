<?php

use Database\Seeders\ScannerFormSeeder;
use Illuminate\Database\Migrations\Migration;

/** Barcode scanners: corded / cordless is no longer asked; the cordless details show for every scanner. */
return new class extends Migration
{
    public function up(): void
    {
        ScannerFormSeeder::apply();
    }

    public function down(): void
    {
        // Admin data from here on.
    }
};
