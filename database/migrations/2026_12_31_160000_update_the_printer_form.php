<?php

use Database\Seeders\PrinterFormSeeder;
use Illuminate\Database\Migrations\Migration;

/** Label printers: lists in place of buttons, a print method, ribbon fields only for ribbon printers. */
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
