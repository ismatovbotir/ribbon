<?php

namespace App\Console\Commands;

use App\Services\Content\ContentWriter;
use Illuminate\Console\Command;

/** Does the writing jobs staff queued for Claude, for at most a few minutes per run. */
class WriteContent extends Command
{
    private const MAX_SECONDS = 240;

    protected $signature = 'content:write';

    protected $description = 'Write the queued article, page and Telegram drafts with Claude';

    public function handle(ContentWriter $writer): int
    {
        $started = now();

        while ($started->diffInSeconds(now()) < self::MAX_SECONDS && $writer->runNext()) {
            // Next task.
        }

        return self::SUCCESS;
    }
}
