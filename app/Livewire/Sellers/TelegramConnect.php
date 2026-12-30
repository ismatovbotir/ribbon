<?php

namespace App\Livewire\Sellers;

use App\Models\Setting;
use App\Models\User;
use App\Rules\PhoneNumber;
use App\Services\SellerTelegramService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Connects the Owner's Telegram: a plain link to the bot. There the Owner
 * presses Start and shares their number; the system finds the Owner with
 * that mobile and connects the chat. Shown on the dashboard and the
 * Telegram bot page, only for an approved company.
 */
class TelegramConnect extends Component
{
    /** Kept for the places that pass it. */
    #[Locked]
    public string $context = 'dashboard';

    public string $mobile = '';

    public bool $editingMobile = false;

    public function boot(): void
    {
        abort_unless(Auth::check() && ! Auth::user()->isAdmin(), 403);
    }

    public function mount(string $context = 'dashboard'): void
    {
        $this->context = $context;
        $this->mobile = $this->savedMobile();
        $this->editingMobile = $this->mobile === '';
    }

    private function user(): User
    {
        return Auth::user();
    }

    private function savedMobile(): string
    {
        return $this->user()->mobile ? '+'.$this->user()->mobile : '';
    }

    public function editMobile(): void
    {
        $this->editingMobile = true;
    }

    /** The number the bot will look for. Only the Owner's own, and not once Telegram is connected. */
    public function saveMobile(SellerTelegramService $telegram): void
    {
        abort_unless($telegram->canLink($this->user()) && ! $this->user()->telegramLink()->exists(), 403);

        $this->validate(
            ['mobile' => ['required', 'string', 'max:30', new PhoneNumber]],
            ['mobile.required' => __('sellers.validation.mobile_required')],
        );

        $this->user()->update(['mobile' => PhoneNumber::normalize($this->mobile), 'mobile_verified_at' => null]);

        $this->mobile = $this->savedMobile();
        $this->editingMobile = false;
    }

    public function render(SellerTelegramService $telegram)
    {
        $connected = $this->user()->telegramLink()->exists();

        return view('livewire.sellers.telegram-connect', [
            'available' => Setting::current()->isTelegramBotConnected(),
            'connected' => $connected,
            'canConnect' => $telegram->canLink($this->user()),
            'savedMobile' => $this->savedMobile(),
            'botUrl' => $telegram->sellerBotUrl(),
        ]);
    }
}
