<?php

use Database\Seeders\LabelPictureCodeSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Data only: TT label and textile label parameters get the stable codes
 * their drawing is made from (owner, 2026-12-30). See the seeder.
 */
return new class extends Migration
{
    public function up(): void
    {
        LabelPictureCodeSeeder::apply();
    }

    public function down(): void
    {
        // Codes are left in place: nothing else depends on their absence.
    }
};
