<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Owner decision 2026-12-30: Ribbon answers 24/7. Editable afterwards in admin Settings. */
    public function up(): void
    {
        DB::table('settings')->update(['working_hours' => json_encode(['uz' => '24/7', 'ru' => '24/7', 'en' => '24/7'])]);
    }

    public function down(): void
    {
        // Nothing to restore: there was no way to set this value before.
    }
};
