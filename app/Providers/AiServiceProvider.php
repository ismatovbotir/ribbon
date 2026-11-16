<?php

namespace App\Providers;

use App\Services\Bot\Ai\ClaudeClient;
use App\Services\Bot\Ai\SdkClaudeClient;
use Illuminate\Support\ServiceProvider;

class AiServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ClaudeClient::class, SdkClaudeClient::class);
    }
}
