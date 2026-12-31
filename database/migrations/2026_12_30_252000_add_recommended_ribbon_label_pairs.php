<?php

use Database\Seeders\RecommendedCompatibilitySeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Fills the ribbon ↔ label compatibility tables (TT labels and Textile
 * labels) with the pairs makers recommend (owner, 2026-12-30). Only adds
 * what is missing; existing ticks stay.
 */
return new class extends Migration
{
    public function up(): void
    {
        RecommendedCompatibilitySeeder::apply();
    }

    public function down(): void
    {
        // The pairs are the Super Admin's data from here on.
    }
};
