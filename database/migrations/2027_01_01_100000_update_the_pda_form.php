<?php

use Database\Seeders\PdaFormSeeder;
use Illuminate\Database\Migrations\Migration;

/** PDA / mobile computers: device type, Android version, RAM, storage; scanner 2D or 2D AI. */
return new class extends Migration
{
    public function up(): void
    {
        PdaFormSeeder::apply();
    }

    public function down(): void
    {
        // Admin data from here on.
    }
};
