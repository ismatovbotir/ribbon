<?php

use Database\Seeders\TextileCompatibilitySeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Ribbon compatibility now covers Textile labels too (owner, 2026-12-30).
 * The table itself is unchanged: a pair may point at a textile material.
 * This only adds the starting pairs (Resin with every textile material)
 * when there are none.
 */
return new class extends Migration
{
    public function up(): void
    {
        TextileCompatibilitySeeder::apply();
    }

    public function down(): void
    {
        // The pairs are the Super Admin's data from here on.
    }
};
