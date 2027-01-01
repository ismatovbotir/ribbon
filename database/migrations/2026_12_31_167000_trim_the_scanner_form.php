<?php

use Database\Seeders\ScannerFormSeeder;
use Illuminate\Database\Migrations\Migration;

/** Barcode scanners: the form is cut back to type, code types, interfaces, RFID and rugged. */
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
