<?php

namespace App\Livewire\Sellers\Profile;

use App\Livewire\Concerns\AuthorizesSeller;
use App\Models\Brand;
use App\Models\Seller;
use App\Models\Setting;
use App\Rules\PhoneNumber;
use App\Rules\YandexMapUrl;
use App\Services\SellerTelegramService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Minimal seller company-profile screen: today just the company logo.
 * Viewable by both Owner and Employee (seeing the company's own logo isn't
 * a privileged action), but only the Owner may change it — the upload
 * control is disabled+captioned for an Employee (see 05-form-patterns.md's
 * hidden-vs-disabled rule: an Employee would reasonably want to know this
 * screen/capability exists and who to ask, so this is disabled, not
 * hidden). Every mutating action re-checks Auth::user()->isOwnerOf($seller)
 * with a 403 regardless of what the UI renders, mirroring
 * Sellers\Employees\Index's pattern for the same reason — a Livewire
 * component's public methods are independently reachable network requests.
 */
class Index extends Component
{
    use AuthorizesSeller;
    use WithFileUploads;

    public $logoUpload = null;

    public ?string $existingLogoPath = null;

    /** Holds a secret token, so only ever set by connectTelegram(). */
    #[Locked]
    public ?string $telegramLinkUrl = null;

    /** '' = not stated, 'yes', 'no'. */
    public string $vatPayer = '';

    /** @var array<int, string> */
    public array $paymentMethods = [];

    public string $warrantyInfo = '';

    /** "About the company" for the public page; goes to staff before it is shown. */
    public string $about = '';

    public string $brandName = '';

    public string $mapUrl = '';

    /** The company phone buyers see; optional. */
    public string $phone = '';

    public function mount(): void
    {
        $seller = $this->seller();

        $this->existingLogoPath = $seller->logo_path;
        $this->vatPayer = match ($seller->is_vat_payer) {
            true => 'yes',
            false => 'no',
            default => '',
        };
        $this->paymentMethods = $seller->payment_methods ?? [];
        $this->warrantyInfo = (string) $seller->warranty_info;
        $this->about = (string) ($seller->about_pending ?? $seller->about);
        $this->brandName = (string) $seller->brand_name;
        $this->mapUrl = (string) $seller->map_url;
        $this->phone = (string) $seller->phone;
    }

    /** Only the Owner is matched with the bot; an Employee uses it as an ordinary client. */
    public function connectTelegram(SellerTelegramService $telegram): void
    {
        $this->authorizeSeller();
        abort_unless($this->isOwner(), 403);

        $this->telegramLinkUrl = $telegram->linkUrlFor(Auth::user());
    }

    public function disconnectTelegram(SellerTelegramService $telegram): void
    {
        $this->authorizeSeller();

        $telegram->unlink(Auth::user());
        $this->telegramLinkUrl = null;

        session()->flash('status', __('sellers.telegram.disconnected'));
    }

    public function saveBusinessInfo(): void
    {
        $this->authorizeOwner();

        $this->validate([
            'vatPayer' => ['nullable', Rule::in(['yes', 'no'])],
            'paymentMethods' => ['array'],
            'paymentMethods.*' => [Rule::in(Seller::PAYMENT_METHODS)],
            'warrantyInfo' => ['nullable', 'string', 'max:1000'],
            'mapUrl' => ['nullable', 'string', 'max:500', new YandexMapUrl],
            'phone' => ['nullable', 'string', 'max:30', new PhoneNumber],
        ]);

        $this->seller()->update([
            // With a VAT code from the register the status isn't the seller's to change.
            'is_vat_payer' => $this->seller()->vat_reg_code ? true : ($this->vatPayer === '' ? null : $this->vatPayer === 'yes'),
            'payment_methods' => array_values($this->paymentMethods) ?: null,
            'warranty_info' => trim($this->warrantyInfo) ?: null,
            'map_url' => YandexMapUrl::normalize($this->mapUrl),
            'phone' => trim($this->phone),
        ]);

        session()->flash('status', __('sellers.profile.business_saved'));
    }

    /**
     * The company's own brand name, used for ribbons and labels. Empty means
     * the company name. A name that is already a brand cannot be taken.
     */
    public function saveBrandName(): void
    {
        $this->authorizeOwner();

        $seller = $this->seller();
        $this->brandName = trim($this->brandName);

        $this->validate([
            'brandName' => ['nullable', 'string', 'max:'.Seller::BRAND_NAME_MAX,
                function (string $attribute, mixed $value, \Closure $fail) use ($seller) {
                    if (filled($value) && Brand::where('name', 'like', $value)->where(fn ($q) => $q->whereNull('seller_id')->orWhere('seller_id', '!=', $seller->id))->exists()) {
                        $fail(__('sellers.brand.taken'));
                    }
                }],
        ], attributes: ['brandName' => __('sellers.brand.label')]);

        $seller->forceFill(['brand_name' => $this->brandName !== '' ? $this->brandName : null])->save();
        // Renames the brand row, so products already under it follow.
        $seller->ownBrand();

        session()->flash('status', __('sellers.brand.saved'));
    }

    public function saveAbout(): void
    {
        $this->authorizeOwner();

        $this->validate(['about' => ['nullable', 'string', 'max:'.Seller::ABOUT_MAX]]);

        $this->seller()->submitAbout($this->about);
        $this->about = (string) ($this->seller()->about_pending ?? $this->seller()->about);

        session()->flash('status', __('sellers.about.saved'));
    }

    public function seller(): Seller
    {
        return Auth::user()->sellerOrFail();
    }

    public function isOwner(): bool
    {
        return Auth::user()->isOwnerOf($this->seller());
    }

    public function saveLogo(): void
    {
        $this->authorizeOwner();

        $this->validate([
            'logoUpload' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:1024'],
        ]);

        $path = $this->logoUpload->store('logos', 'public');

        $this->seller()->update(['logo_path' => $path]);

        $this->logoUpload = null;
        $this->existingLogoPath = $path;

        session()->flash('status', __('sellers.profile.logo_saved'));
    }

    public function removeLogo(): void
    {
        $this->authorizeOwner();

        $this->seller()->update(['logo_path' => null]);

        $this->logoUpload = null;
        $this->existingLogoPath = null;

        session()->flash('status', __('sellers.profile.logo_removed'));
    }

    public function render()
    {
        return view('livewire.sellers.profile.index', [
            'seller' => $this->seller(),
            'isOwner' => $this->isOwner(),
            'telegramLink' => Auth::user()->telegramLink,
            'botConnected' => Setting::current()->isTelegramBotConnected(),
            'fullAlerts' => app(SellerTelegramService::class)->getsFullAlerts($this->seller()),
        ])->layout('layouts.seller', [
            'title' => __('sellers.nav.profile'),
            'breadcrumb' => [
                ['label' => __('sellers.nav.profile')],
            ],
        ]);
    }
}
