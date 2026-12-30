<?php

namespace App\Livewire\Sellers;

use App\Livewire\Concerns\AuthorizesSeller;
use App\Models\Seller;
use App\Models\Setting;
use App\Services\SellerTelegramService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * What the Telegram bot gives a seller, and the card that connects it.
 * Read-only for Owner and Employee alike; connecting is the Owner's
 * (TelegramConnect checks that itself).
 */
class TelegramBot extends Component
{
    use AuthorizesSeller;

    public function seller(): Seller
    {
        return Auth::user()->sellerOrFail();
    }

    public function render()
    {
        $seller = $this->seller();

        return view('livewire.sellers.telegram.index', [
            'isOwner' => Auth::user()->isOwnerOf($seller),
            'botAvailable' => Setting::current()->isTelegramBotConnected(),
            'connected' => $seller->telegramRecipients()->isNotEmpty(),
            'fullAlerts' => app(SellerTelegramService::class)->getsFullAlerts($seller),
        ])->layout('layouts.seller', ['title' => __('sellers.bot.title')]);
    }
}
