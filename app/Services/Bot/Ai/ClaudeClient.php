<?php

namespace App\Services\Bot\Ai;

use Anthropic\Messages\Message;

/**
 * The one seam between the app and the Anthropic API, so tests never touch
 * the network. $params are the SDK's own camelCase named arguments of
 * messages->create() (model, maxTokens, system, messages, tools, outputConfig).
 */
interface ClaudeClient
{
    /** @param array<string, mixed> $params */
    public function create(array $params): Message;
}
