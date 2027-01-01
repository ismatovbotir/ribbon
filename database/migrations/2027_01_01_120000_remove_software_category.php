<?php

use Database\Seeders\SoftwareRemovalSeeder;
use Illuminate\Database\Migrations\Migration;

/** Label design & printing software is no longer a category. Its products go with it; this cannot be undone. */
return new class extends Migration
{
    public function up(): void
    {
        SoftwareRemovalSeeder::apply();
    }

    public function down(): void
    {
        // Deleted data does not come back.
    }
};
