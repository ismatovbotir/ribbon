<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Owner request 2026-12-30: the three demo banners go live (one was scheduled, one had expired). */
    public function up(): void
    {
        DB::table('banners')
            ->whereIn('image_path', ['banners/zebra-scanners.jpg', 'banners/honeywell-printers.jpg', 'banners/ribbons.jpg'])
            ->update(['is_active' => true, 'starts_at' => null, 'ends_at' => null]);
    }

    public function down(): void
    {
        // The old demo dates are not worth restoring.
    }
};
