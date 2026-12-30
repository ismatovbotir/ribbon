<?php

use Database\Seeders\LabelPictureCodeSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Data only: the RFID question of TT labels and textile labels gets its
 * stable code, so a label with RFID is drawn with the RFID sign
 * (owner, 2026-12-30). The seeder only fills codes that are missing.
 */
return new class extends Migration
{
    public function up(): void
    {
        LabelPictureCodeSeeder::apply();
    }

    public function down(): void
    {
        // Codes are left in place.
    }
};
