<?php

use Database\Seeders\LabelRfidSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Data only: TT labels, textile labels, scanners and PDAs get an "RFID" Yes / No question
 * (owner, 2026-12-30). See the seeder.
 */
return new class extends Migration
{
    public function up(): void
    {
        LabelRfidSeeder::apply();
    }

    public function down(): void
    {
        // Data addition: left in place.
    }
};
