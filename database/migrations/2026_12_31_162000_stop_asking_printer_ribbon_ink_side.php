<?php

use Database\Seeders\PrinterFormSeeder;
use Illuminate\Database\Migrations\Migration;

/** Label printers: the ribbon's ink side (IN / OUT) is no longer asked. */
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
