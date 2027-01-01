<?php

namespace App\Jobs;

use App\Models\SellerVatRequest;
use App\Models\Setting;
use App\Models\TelegramOutboxMessage;
use Illuminate\Foundation\Bus\Dispatchable;

/**
 * Tells the seller's Owner on Telegram how the Super Admin answered the
 * VAT re-check request. Sent by cron, see TelegramOutboxMessage.
 */
class NotifySellerOfVatAnswer
{
    use Dispatchable;

    public function __construct(public SellerVatRequest $request) {}

    public function handle(): void
    {
        $seller = $this->request->seller;

        if (! Setting::current()->effectiveTelegramBotToken() || ! $seller || $this->request->isOpen()) {
            return;
        }

        foreach ($seller->telegramRecipients() as $user) {
            $text = __('sellers.telegram.vat_'.$this->request->decision, ['company' => e($seller->name)], $user->locale);

            if ($this->request->reason) {
                $text .= "\n".__('sellers.telegram.vat_reason', ['reason' => e($this->request->reason)], $user->locale);
            }

            TelegramOutboxMessage::add($user->telegramLink->chat_id, $text);
        }
    }
}
