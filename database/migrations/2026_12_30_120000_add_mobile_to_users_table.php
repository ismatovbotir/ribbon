<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // The person's own number (digits only), never shown to buyers;
            // the public company phone is sellers.phone.
            $table->string('mobile', 15)->nullable();
            // Set when they share the same number from Telegram.
            $table->timestamp('mobile_verified_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['mobile', 'mobile_verified_at']);
        });
    }
};
