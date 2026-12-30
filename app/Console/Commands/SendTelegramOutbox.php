<?php

namespace App\Console\Commands;

use App\Models\Setting;
use App\Models\TelegramOutboxMessage;
use App\Services\TelegramBotService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Sends the waiting Telegram alerts. A failed one is tried again later, with
 * growing pauses, so one blocked chat never holds up the others.
 */
class SendTelegramOutbox extends Command
{
    private const MAX_SECONDS = 45;

    /** With the pauses below this is about 5 hours. */
    private const MAX_ATTEMPTS = 10;

    /** Telegram itself is probably down: leave the rest for the next run. */
    private const STOP_AFTER_FAILURES = 5;

    protected $signature = 'telegram:send';

    protected $description = 'Send the waiting Telegram alerts to staff and sellers';

    public function handle(TelegramBotService $telegram): int
    {
        $waiting = TelegramOutboxMessage::where('send_at', '<=', now())->orderBy('id')->limit(200)->get();

        if ($waiting->isEmpty()) {
            return self::SUCCESS;
        }

        if (! $token = Setting::current()->effectiveTelegramBotToken()) {
            Log::warning('Telegram alerts are waiting, but no bot token is set.');

            return self::SUCCESS;
        }

        $started = microtime(true);
        $failures = 0;

        foreach ($waiting as $message) {
            if ($failures >= self::STOP_AFTER_FAILURES || microtime(true) - $started > self::MAX_SECONDS) {
                break;
            }

            if ($telegram->sendMessage($token, $message->chat_id, $message->text, 'HTML', $message->reply_markup) !== null) {
                $message->delete();
                $failures = 0;

                continue;
            }

            $failures++;
            $message->attempts++;

            if ($message->attempts >= self::MAX_ATTEMPTS) {
                Log::warning('Telegram alert given up.', ['id' => $message->id]);
                $message->delete();

                continue;
            }

            $message->send_at = now()->addMinutes(min(2 ** ($message->attempts - 1), 60));
            $message->save();
        }

        return self::SUCCESS;
    }
}
