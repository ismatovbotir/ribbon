<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Owner request 2026-12-30: the three demo banners slide together at the top of the home page. */
    public function up(): void
    {
        DB::table('banners')
            ->whereIn('image_path', ['banners/zebra-scanners.jpg', 'banners/honeywell-printers.jpg', 'banners/ribbons.jpg'])
            ->update(['placement' => 'home_hero']);
    }

    public function down(): void
    {
        DB::table('banners')->where('image_path', 'banners/honeywell-printers.jpg')->update(['placement' => 'home_secondary']);
        DB::table('banners')->where('image_path', 'banners/ribbons.jpg')->update(['placement' => 'category_top']);
    }
};
