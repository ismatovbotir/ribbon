<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chat_session_id')->constrained()->cascadeOnDelete();
            $table->enum('from', ['user', 'bot', 'ai', 'staff']);
            $table->text('text');
            // "keyword: ...", "ai", "finder", "fallback" ...
            $table->string('matched_by', 60)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index('chat_session_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_messages');
    }
};
