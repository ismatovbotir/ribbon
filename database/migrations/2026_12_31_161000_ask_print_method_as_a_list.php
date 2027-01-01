<?php

use Database\Seeders\PrinterFormSeeder;
use Illuminate\Database\Migrations\Migration;

/** Label printers: the print method is one answer from a list, not tick boxes. */
return new class extends Migration
{
    public function up(): void
    {
        PrinterFormSeeder::apply();
    }

    public function down(): void
    {
        // Admin data from here on.
    }
};
