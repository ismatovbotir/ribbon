<?php

namespace App\Jobs;

use App\Models\Seller;
use App\Models\Setting;
use App\Models\TelegramOutboxMessage;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Log;

/**
 * Tells the Super Admin (only) on Telegram that a seller asks for the
 * company's VAT status to be re-checked. Company data only.
 *
 * Sent by cron, see TelegramOutboxMessage.
 */
class NotifyTelegramOfVatRequest
{
    use Dispatchable;

    public function __construct(public Seller $seller) {}

    public function handle(): void
    {
        $botToken = Setting::current()->effectiveTelegramBotToken();
        $chatId = config('services.telegram.super_admin_chat_id');

        if (! $botToken || ! $chatId) {
            Log::warning('No Telegram bot token / TELEGRAM_SUPER_ADMIN_CHAT_ID is set — skipping VAT request Telegram notification.');

            return;
        }

        $e = fn (?string $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $url = route('admin.sellers.show', $this->seller->id);
        $https = str_starts_with($url, 'https://');

        $lines = [
            '<b>VAT status: re-check asked</b>',
            'Seller: '.$e($this->seller->name),
            'INN: <code>'.$e($this->seller->vat_number).'</code>',
            'VAT now: '.match ($this->seller->is_vat_payer) {
                true => 'payer',
                false => 'not a payer',
                default => 'not set',
            },
        ];

        if (! $https) {
            $lines[] = $e($url);
        }

        TelegramOutboxMessage::add(
            $chatId,
            implode("\n", $lines),
            $https ? ['inline_keyboard' => [[['text' => 'Open and answer', 'url' => $url]]]] : null,
        );
    }
}
