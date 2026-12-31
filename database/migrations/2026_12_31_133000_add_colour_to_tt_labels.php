<?php

use Database\Seeders\LabelColourSeeder;
use Illuminate\Database\Migrations\Migration;

/** Adds the "Label colour" field (a colour picker, stored as #RRGGBB) to TT labels. */
return new class extends Migration
{
    public function up(): void
    {
        LabelColourSeeder::apply();
    }

    public function down(): void
    {
        // The field is admin data from here on.
    }
};
