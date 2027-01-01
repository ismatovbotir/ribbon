<?php

use Database\Seeders\SparePartsRemovalSeeder;
use Illuminate\Database\Migrations\Migration;

/** The "Printheads & spare parts" category and its products are deleted for good. */
return new class extends Migration
{
    public function up(): void
    {
        SparePartsRemovalSeeder::apply();
    }

    public function down(): void
    {
        // Deleted data can't be brought back from here; restore a backup.
    }
};
