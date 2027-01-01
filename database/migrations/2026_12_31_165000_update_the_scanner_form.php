<?php

use Database\Seeders\ScannerFormSeeder;
use Illuminate\Database\Migrations\Migration;

/** Barcode scanners: lists, a connection, cordless details, reading abilities, durability. */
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
