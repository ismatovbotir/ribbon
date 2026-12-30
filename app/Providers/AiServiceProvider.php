<?php

namespace App\Providers;

use App\Services\Bot\Ai\ClaudeClient;
use App\Services\Bot\Ai\SdkClaudeClient;
use App\Services\Content\AdminAssistant;
use App\Services\Content\ContentWriter;
use Illuminate\Support\ServiceProvider;

class AiServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ClaudeClient::class, SdkClaudeClient::class);

        // Runs from cron, so it may wait much longer than the chat.
        // Answers the admin waits for inside one request: longer than the buyer chat, far shorter than a queued task.
        $this->app->when(AdminAssistant::class)->needs(ClaudeClient::class)
            ->give(fn () => new SdkClaudeClient(25.0));

        $this->app->when(ContentWriter::class)->needs(ClaudeClient::class)
            ->give(fn () => new SdkClaudeClient((float) config('ribbon.content_ai.timeout_seconds')));
    }
}
