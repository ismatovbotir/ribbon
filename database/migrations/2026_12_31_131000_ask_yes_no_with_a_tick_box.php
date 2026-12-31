<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * RFID yes/no (every category that has it) and a label's black mark are
 * asked with one tick box (owner, 2026-12-31). The stored answers stay as
 * they are: ticked is the first answer, empty the second.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('category_parameters')->whereIn('name->en', ['RFID', 'Black mark'])->where('type', 'select_single')->update(['input_style' => 'checkbox']);
    }

    public function down(): void
    {
        // How a field is asked is an admin setting from here on.
    }
};
