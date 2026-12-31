<?php

use Database\Seeders\RibbonFormSeeder;
use Illuminate\Database\Migrations\Migration;

/** Ribbons: the "Wash care (resin)" type; lists and tick boxes in place of buttons. */
return new class extends Migration
{
    public function up(): void
    {
        RibbonFormSeeder::apply();
    }

    public function down(): void
    {
        // Admin data from here on.
    }
};
