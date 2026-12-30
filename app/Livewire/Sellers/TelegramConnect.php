<?php

namespace App\Livewire\Sellers;

use App\Models\Setting;
use App\Models\User;
use App\Rules\PhoneNumber;
use App\Services\SellerTelegramService;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Card on the company page: connect Telegram by link or QR code, then share
 * the same mobile number there. Optional; it never blocks the application.
 */
class TelegramConnect extends Component
{
    public string $mobile = '';

    public bool $editingMobile = false;

    /** Holds a secret token. */
    #[Locked]
    public ?string $linkUrl = null;

    public function boot(): void
    {
        abort_unless(Auth::check() && ! Auth::user()->isAdmin(), 403);
    }

    public function mount(): void
    {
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

    public function saveMobile(): void
    {
        // A confirmed number stays as confirmed.
        abort_if($this->user()->mobile_verified_at !== null, 403);

        $this->validate(
            ['mobile' => ['required', 'string', 'max:30', new PhoneNumber]],
            ['mobile.required' => __('sellers.validation.mobile_required')],
        );

        $this->user()->update(['mobile' => PhoneNumber::normalize($this->mobile)]);

        $this->mobile = $this->savedMobile();
        $this->editingMobile = false;
    }

    public function connect(SellerTelegramService $telegram): void
    {
        abort_unless($this->user()->mobile && $this->user()->sellers()->exists(), 403);

        $this->linkUrl = $telegram->linkUrlFor($this->user());
    }

    private function qrSvg(string $url): string
    {
        return (new Writer(new ImageRenderer(new RendererStyle(192, 1), new SvgImageBackEnd)))->writeString($url);
    }

    public function render()
    {
        $connected = $this->user()->telegramLink()->exists();

        return view('livewire.sellers.telegram-connect', [
            'available' => Setting::current()->isTelegramBotConnected(),
            'connected' => $connected,
            'verified' => $this->user()->mobile_verified_at !== null,
            'savedMobile' => $this->savedMobile(),
            'qr' => $this->linkUrl && ! $connected ? $this->qrSvg($this->linkUrl) : null,
        ]);
    }
}
