<?php

namespace App\Services\Bot\Ai;

use Anthropic\Messages\Message;
use LogicException;
use Throwable;

/**
 * Test double: returns scripted Messages (or throws scripted Throwables) in
 * order and records every params array it was called with, so tests can
 * assert that no PII reached the API.
 */
final class FakeClaudeClient implements ClaudeClient
{
    /** @var list<array<string, mixed>> */
    public array $calls = [];

    /** @param list<Message|Throwable> $script */
    public function __construct(private array $script = []) {}

    public function push(Message|Throwable $next): self
    {
        $this->script[] = $next;

        return $this;
    }

    /** A plain text answer. */
    public static function text(string $text, string $stopReason = 'end_turn'): Message
    {
        return self::message([['type' => 'text', 'text' => $text]], $stopReason);
    }

    /** A structured (JSON) final answer: text, question, links, profile. */
    public static function json(array $payload): Message
    {
        return self::text((string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** A request to run one tool. */
    public static function toolUse(string $name, array $input = [], string $id = 'toolu_test'): Message
    {
        return self::message([['type' => 'tool_use', 'id' => $id, 'name' => $name, 'input' => $input, 'caller' => ['type' => 'direct']]], 'tool_use');
    }

    public static function refusal(): Message
    {
        return self::message([], 'refusal');
    }

    /** @param list<array<string, mixed>> $content */
    public static function message(array $content, string $stopReason = 'end_turn'): Message
    {
        return Message::with(
            id: 'msg_test',
            container: null,
            content: $content,
            diagnostics: null,
            model: 'claude-haiku-5-5',
            stopDetails: null,
            stopReason: $stopReason,
            stopSequence: null,
            usage: ['inputTokens' => 1, 'outputTokens' => 1],
        );
    }

    public function create(array $params): Message
    {
        $this->calls[] = $params;

        if ($this->script === []) {
            throw new LogicException('FakeClaudeClient has no scripted response left.');
        }

        $next = array_shift($this->script);

        if ($next instanceof Throwable) {
            throw $next;
        }

        return $next;
    }

    /** Everything sent in all calls, as one string, for PII assertions. */
    public function sentText(): string
    {
        return json_encode($this->calls, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR) ?: '';
    }
}
