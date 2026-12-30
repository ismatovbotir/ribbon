<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Telegram alerts waiting for cron (`telegram:send`). A row is deleted once sent. */
    public function up(): void
    {
        Schema::create('telegram_outbox', function (Blueprint $table) {
            $table->id();
            $table->string('chat_id');
            $table->text('text');
            $table->json('reply_markup')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('send_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_outbox');
    }
};
