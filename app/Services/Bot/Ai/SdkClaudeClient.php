<?php

namespace App\Services\Bot\Ai;

use Anthropic\Client;
use Anthropic\Messages\Message;
use GuzzleHttp\Client as Guzzle;

/**
 * The real client: official SDK, non-streaming, no retries and a hard
 * timeout, because the call is synchronous inside the buyer's request on
 * shared hosting. The SDK does not enforce its own `timeout` option; the
 * transport does, so a Guzzle client with explicit timeouts is passed in.
 */
final class SdkClaudeClient implements ClaudeClient
{
    private ?Client $client = null;

    /** Null = the buyer chat's short timeout. */
    public function __construct(private ?float $timeout = null) {}

    public function create(array $params): Message
    {
        return $this->client()->messages->create(...$params);
    }

    private function client(): Client
    {
        $timeout = $this->timeout ?? (float) config('ribbon.ai.timeout_seconds', 8);

        return $this->client ??= new Client(
            apiKey: (string) config('services.anthropic.key'),
            requestOptions: [
                'timeout' => $timeout,
                'maxRetries' => 0,
                'transporter' => new Guzzle([
                    'timeout' => $timeout,
                    'connect_timeout' => min(3.0, $timeout),
                    'http_errors' => false,
                    'allow_redirects' => false,
                ]),
            ],
        );
    }
}
