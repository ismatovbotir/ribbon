<?php

use Database\Seeders\AccessoryFormSeeder;
use Illuminate\Database\Migrations\Migration;

/** Accessory type gains "Battery" and "Thermal printhead", placed before "Other". */
return new class extends Migration
{
    public function up(): void
    {
        AccessoryFormSeeder::apply();
    }

    public function down(): void
    {
        // Admin data from here on.
    }
};
