<?php

use Database\Seeders\TextileColourPickerSeeder;
use Illuminate\Database\Migrations\Migration;

/** Textile labels: the colour becomes a colour picker, stored as #RRGGBB; products keep their colour. */
return new class extends Migration
{
    public function up(): void
    {
        TextileColourPickerSeeder::apply();
    }

    public function down(): void
    {
        // The named colours are not brought back.
    }
};
