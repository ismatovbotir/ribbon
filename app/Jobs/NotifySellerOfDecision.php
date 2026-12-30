<?php

namespace App\Jobs;

use App\Models\Seller;
use App\Models\Setting;
use App\Services\TelegramBotService;
use Illuminate\Foundation\Bus\Dispatchable;

/**
 * Tells the seller's connected users that their company was approved or
 * rejected (with the reason). Runs in the request, like the other Telegram
 * alerts: production has no queue worker.
 */
class NotifySellerOfDecision
{
    use Dispatchable;

    public function __construct(public Seller $seller) {}

    public function handle(TelegramBotService $telegram): void
    {
        $token = Setting::current()->effectiveTelegramBotToken();

        if (! $token || ! in_array($this->seller->status, ['approved', 'rejected'], true)) {
            return;
        }

        foreach ($this->seller->users()->whereHas('telegramLink')->with('telegramLink')->get() as $user) {
            $text = __('sellers.telegram.decision_'.$this->seller->status, [
                'company' => e($this->seller->name),
                'reason' => e((string) $this->seller->rejected_reason),
            ], $user->locale);

            $telegram->sendMessage($token, $user->telegramLink->chat_id, $text."\n".e(route('login')), 'HTML');
        }
    }
}
