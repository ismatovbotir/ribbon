<?php

use App\Support\BrandLogos;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /** Data only: brands without a logo get the standard one, if there is one. */
    public function up(): void
    {
        BrandLogos::install();
    }

    public function down(): void
    {
        // Nothing to undo: an admin can remove or replace any logo.
    }
};
