<?php

namespace App\Jobs;

use App\Models\OfferRequest;
use App\Models\Setting;
use App\Models\TelegramOutboxMessage;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Log;

/**
 * Mirrors NotifyTelegramOfNewSeller (same bot/chat config, sent by cron) — this is
 * the Super-Admin-only counterpart for buyers' Commercial Offer requests,
 * which is why admin/offers is itself gated behind EnsureUserIsSuperAdmin:
 * whoever gets this Telegram message is the only staff role that can act
 * on it.
 */
class NotifyTelegramOfNewOfferRequest
{
    use Dispatchable;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public OfferRequest $offerRequest,
    ) {}

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $botToken = Setting::current()->effectiveTelegramBotToken();
        $chatId = config('services.telegram.super_admin_chat_id');

        if (! $botToken || ! $chatId) {
            Log::warning('No Telegram bot token (Settings or TELEGRAM_BOT_TOKEN) / TELEGRAM_SUPER_ADMIN_CHAT_ID is set — skipping new commercial offer request Telegram notification.');

            return;
        }

        $this->offerRequest->loadMissing('items.seller');

        $itemCount = $this->offerRequest->items->count();
        $sellerNames = $this->offerRequest->items
            ->pluck('seller.name')
            ->filter()
            ->unique()
            ->values();
        $grandTotal = $this->offerRequest->items->sum(fn ($item) => $item->lineTotal());

        $lines = [
            '<b>New commercial offer request</b>',
            'Phone: '.e($this->offerRequest->phone),
        ];

        if ($this->offerRequest->company_name) {
            $lines[] = 'Company: '.e($this->offerRequest->company_name);
        }

        if ($this->offerRequest->email) {
            $lines[] = 'Email: '.e($this->offerRequest->email);
        }

        $lines[] = "Items: {$itemCount} across {$sellerNames->count()} seller(s) (".e($sellerNames->implode(', ')).')';
        $lines[] = 'Total: '.number_format($grandTotal).' UZS';
        $lines[] = route('admin.offers.show', $this->offerRequest);

        TelegramOutboxMessage::add($chatId, implode("\n", $lines));
    }
}
