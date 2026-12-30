<?php

namespace App\Providers;

use App\Services\Bot\Ai\ClaudeClient;
use App\Services\Bot\Ai\SdkClaudeClient;
use App\Services\Content\ContentWriter;
use Illuminate\Support\ServiceProvider;

class AiServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ClaudeClient::class, SdkClaudeClient::class);

        // Runs from cron, so it may wait much longer than the chat.
        $this->app->when(ContentWriter::class)->needs(ClaudeClient::class)
            ->give(fn () => new SdkClaudeClient((float) config('ribbon.content_ai.timeout_seconds')));
    }
}
