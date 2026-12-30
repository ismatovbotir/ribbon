<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;

/**
 * A Telegram alert (HTML text) waiting for the `telegram:send` cron task. The
 * text can hold a buyer's contacts, so a row is deleted as soon as it is sent
 * and is never logged.
 */
#[Fillable(['chat_id', 'text', 'reply_markup', 'send_at'])]
class TelegramOutboxMessage extends Model
{
    protected $table = 'telegram_outbox';

    protected function casts(): array
    {
        return ['reply_markup' => 'array', 'send_at' => 'datetime'];
    }

    /** Never throws: an alert must not break the buyer's or seller's own action. */
    public static function add(int|string $chatId, string $html, ?array $replyMarkup = null): void
    {
        try {
            static::create(['chat_id' => (string) $chatId, 'text' => $html, 'reply_markup' => $replyMarkup, 'send_at' => now()]);
        } catch (QueryException $e) {
            // The code only: the exception's message contains the alert's text.
            Log::error('Telegram alert could not be stored. Was `php artisan migrate` run?', ['code' => $e->getCode()]);
        }
    }

    /** True when alerts have been waiting so long that cron or the bot must be broken. */
    public static function isStuck(): bool
    {
        return rescue(fn () => static::where('created_at', '<', now()->subMinutes(15))->exists(), false, false);
    }
}
