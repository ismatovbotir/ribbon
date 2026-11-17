<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_sessions', function (Blueprint $table) {
            // What the buyer has told the assistant so far (business type, labels, printer, ...).
            $table->json('profile')->nullable();
            // Options of the last AI qualifying question, so button presses resolve server-side.
            $table->json('pending')->nullable();
            // The AI greets once per session.
            $table->timestamp('greeted_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('chat_sessions', function (Blueprint $table) {
            $table->dropColumn(['profile', 'pending', 'greeted_at']);
        });
    }
};
