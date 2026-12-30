<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Writing jobs for Claude, run by `content:write` from cron. The
        // result is only ever a draft that a person puts into a form.
        Schema::create('content_tasks', function (Blueprint $table) {
            $table->id();
            // translate | draft | improve | telegram
            $table->string('kind', 20);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('article_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('page_id')->nullable()->constrained()->cascadeOnDelete();
            $table->json('input');
            $table->json('result')->nullable();
            // queued | running | ready | failed
            $table->string('status', 10)->default('queued');
            $table->string('error', 30)->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            // Millionths of a US dollar.
            $table->unsignedBigInteger('cost_micros')->default(0);
            $table->timestamp('started_at')->nullable();
            // Telegram posts only: when and by whom it was sent to the channel.
            $table->timestamp('published_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'id']);
            $table->index('created_at');
        });

        Schema::table('settings', function (Blueprint $table) {
            $table->boolean('content_ai_enabled')->default(false);
            $table->unsignedSmallInteger('content_ai_monthly_usd')->default(5);
        });
    }

    public function down(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->dropColumn(['content_ai_enabled', 'content_ai_monthly_usd']);
        });

        Schema::dropIfExists('content_tasks');
    }
};
