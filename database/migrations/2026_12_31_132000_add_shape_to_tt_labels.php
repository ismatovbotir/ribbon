<?php

use Database\Seeders\LabelShapeSeeder;
use Illuminate\Database\Migrations\Migration;

/** Adds the "Shape" field (rectangular by default, or round) to TT labels. */
return new class extends Migration
{
    public function up(): void
    {
        LabelShapeSeeder::apply();
    }

    public function down(): void
    {
        // The field is admin data from here on.
    }
};
