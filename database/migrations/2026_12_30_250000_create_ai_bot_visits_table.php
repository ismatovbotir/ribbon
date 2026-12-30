<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which AI crawlers read which storefront pages, counted per day. A bot's
 * name, a page path and a number: no address, no full User-Agent, no query
 * string, so nothing here describes a person.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_bot_visits', function (Blueprint $table) {
            $table->id();
            $table->string('bot', 40);
            $table->string('path', 191);
            $table->date('day');
            $table->unsignedInteger('hits')->default(0);
            $table->dateTime('last_at');

            $table->unique(['bot', 'path', 'day']);
            $table->index('day');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_bot_visits');
    }
};
