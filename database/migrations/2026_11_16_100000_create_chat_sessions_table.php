<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A registered chat: the buyer's first name, surname and phone, given
     * before the first message (website and Telegram). Buyer PII: Super Admin
     * only, never sent to the AI.
     */
    public function up(): void
    {
        Schema::create('chat_sessions', function (Blueprint $table) {
            $table->id();
            // Web session key (kept in the Laravel session, never taken from the client).
            $table->char('uuid', 36)->unique();
            $table->enum('channel', ['web', 'telegram']);
            $table->string('first_name', 60)->nullable();
            $table->string('surname', 60)->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('locale', 5);
            $table->string('telegram_chat_id', 32)->nullable()->index();
            // Telegram registration steps; the web is always active.
            $table->enum('state', ['awaiting_name', 'awaiting_phone', 'active'])->default('active');
            $table->string('page', 255)->nullable();
            $table->json('utm')->nullable();
            $table->string('referrer', 255)->nullable();
            $table->unsignedInteger('messages_count')->default(0);
            $table->unsignedInteger('ai_turns')->default(0);
            $table->timestamp('last_message_at')->nullable();
            // What the buyer has told the assistant so far (business type, labels, printer, ...).
            $table->json('profile')->nullable();
            // Options of the last AI qualifying question, so button presses resolve server-side.
            $table->json('pending')->nullable();
            // The AI greets once per session.
            $table->timestamp('greeted_at')->nullable();
            $table->timestamps();

            $table->index(['channel', 'last_message_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_sessions');
    }
};
