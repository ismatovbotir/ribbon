<?php

namespace App\Livewire\Sellers\Company;

use App\Exceptions\CompanyRegistryUnavailable;
use App\Http\Middleware\EnsureSellerIsAuthenticated;
use App\Models\City;
use App\Models\Region;
use App\Models\Seller;
use App\Models\SellerRejection;
use App\Rules\PhoneNumber;
use App\Rules\YandexMapUrl;
use App\Services\CompanyRegistry;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * The only seller-panel page open before approval. The user enters an INN,
 * the company comes from the business register (hippo.uz) and can't be
 * edited; they choose region and city and can add an address, phone,
 * map link and logo. While under review the Owner can still correct a wrong INN;
 * a rejected company can be sent again. Approved
 * sellers go to the dashboard. Every other seller page stays behind
 * {@see EnsureSellerIsAuthenticated}.
 */
class Index extends Component
{
    use WithFileUploads;

    public string $inn = '';

    /** Shows the "already registered" notice. */
    public bool $innTakenNotice = false;

    /** The register's answer. Locked: it is saved as is, so never from the client. */
    #[Locked]
    public ?array $company = null;

    /** The seller looked at the found company and said it is theirs. */
    #[Locked]
    public bool $confirmed = false;

    /** The Owner pressed "Correct the INN" on a company under review. */
    #[Locked]
    public bool $correcting = false;

    /** Filled in from the register when we can match it; the user can change it. */
    public ?int $regionId = null;

    public ?int $cityId = null;

    /** Optional: where the company really works. Empty = the registered address. */
    public string $address = '';

    /** Optional; buyers see it after approval. */
    public string $phone = '';

    /** Optional Yandex Maps link. */
    public string $mapUrl = '';

    public $logo = null;

    /** Runs on every request, Livewire updates included. */
    public function boot(): void
    {
        abort_unless(Auth::check() && ! Auth::user()->isAdmin(), 403);
    }

    public function mount(): void
    {
        $seller = $this->seller();

        if (in_array($seller?->status, ['approved', 'suspended'], true)) {
            // The dashboard's middleware signs a suspended seller out.
            $this->redirectRoute('seller.dashboard', navigate: false);

            return;
        }

        $this->inn = (string) $seller?->vat_number;
        $this->phone = (string) $seller?->phone;
        $this->mapUrl = (string) $seller?->map_url;
    }

    private function seller(): ?Seller
    {
        return Auth::user()->sellers()->first();
    }

    private function canEdit(?Seller $seller): bool
    {
        return $seller === null
            || (($seller->status === 'rejected' || ($seller->status === 'pending' && $this->correcting))
                && Auth::user()->isOwnerOf($seller));
    }

    private function canCorrect(?Seller $seller): bool
    {
        return $seller?->status === 'pending' && ! $this->correcting && Auth::user()->isOwnerOf($seller);
    }

    /** The company stays in review as it is until the corrected one is sent. */
    public function startCorrection(): void
    {
        $seller = $this->seller();

        abort_unless($this->canCorrect($seller), 403);

        $this->changeInn();
        $this->inn = $seller->vat_number;
        $this->phone = $seller->phone;
        $this->mapUrl = (string) $seller->map_url;
        $this->correcting = true;
    }

    public function cancelCorrection(): void
    {
        $this->changeInn();
        $this->logo = null;
        $this->correcting = false;
    }

    #[Computed]
    public function regions()
    {
        return Region::orderBy('sort_order')->get();
    }

    #[Computed]
    public function cities()
    {
        return City::where('region_id', $this->regionId)->orderBy('sort_order')->get();
    }

    public function updatedRegionId(): void
    {
        $this->cityId = null;
        $this->resetErrorBag('cityId');
    }

    public function checkInn(CompanyRegistry $registry): void
    {
        abort_unless($this->canEdit($this->seller()), 403);

        $this->changeInn();
        $this->inn = preg_replace('/\s+/', '', $this->inn);

        $this->validate(
            ['inn' => ['required', 'string', 'regex:/^(\d{9}|\d{14})$/']],
            ['inn.required' => __('sellers.validation.vat_number_required'), 'inn.regex' => __('sellers.company.inn_invalid')],
        );

        // Each check can be a paid lookup, and must not be a way to scan INNs.
        $throttleKey = 'company-check:'.Auth::id();

        if (RateLimiter::tooManyAttempts($throttleKey, 10)) {
            $this->addError('inn', __('sellers.company.too_many_checks'));

            return;
        }

        RateLimiter::hit($throttleKey, 3600);

        // Already on Ribbon: say so, and show nothing from the register.
        if ($this->innTaken($this->inn)) {
            $this->innTakenNotice = true;

            return;
        }

        try {
            $company = $registry->find($this->inn);
        } catch (CompanyRegistryUnavailable) {
            $this->addError('inn', __('sellers.company.registry_unavailable'));

            return;
        }

        if (! $company) {
            $this->addError('inn', __('sellers.company.inn_not_found'));

            return;
        }

        $this->company = $company;
        $this->regionId = $registry->regionFor($company)?->id;

        // The same company again: keep what was entered for it.
        $seller = $this->seller();

        if ($seller?->vat_number === $company['inn']) {
            $this->regionId = $seller->region_id;
            $this->cityId = $seller->city_id;
            $this->address = $seller->address === $company['address'] ? '' : $seller->address;
        }

        unset($this->cities);

        if (! $this->cityId && $this->cities->count() === 1) {
            $this->cityId = $this->cities->first()->id;
        }
    }

    /**
     * Another company on Ribbon, in review, approved or suspended, already
     * has this INN. A rejected one does not block a new application.
     */
    private function innTaken(string $inn): bool
    {
        return Seller::where('vat_number', $inn)
            ->whereIn('status', ['pending', 'approved', 'suspended'])
            ->when($this->seller(), fn ($query, Seller $own) => $query->whereKeyNot($own->id))
            ->exists();
    }

    public function closeInnNotice(): void
    {
        $this->innTakenNotice = false;
    }

    /** "Yes, this is my company": opens the form. */
    public function confirmCompany(): void
    {
        abort_unless($this->canEdit($this->seller()) && $this->company, 403);

        $this->confirmed = true;
    }

    /** Back to the INN step. */
    public function changeInn(): void
    {
        $this->reset('company', 'confirmed', 'regionId', 'cityId', 'address');
        $this->resetErrorBag();
        unset($this->cities);
    }

    public function removeLogo(): void
    {
        $this->logo = null;
    }

    public function submit(): void
    {
        $seller = $this->seller();

        abort_unless($this->canEdit($seller) && $this->company && $this->confirmed, 403);

        // Registered by someone else since the check.
        if ($this->innTaken($this->company['inn'])) {
            $this->changeInn();
            $this->innTakenNotice = true;

            return;
        }

        $this->validate([
            'regionId' => ['required', 'integer', 'exists:regions,id'],
            'cityId' => ['required', 'integer', Rule::exists('cities', 'id')->where('region_id', $this->regionId)],
            'address' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:30', new PhoneNumber],
            'mapUrl' => ['nullable', 'string', 'max:500', new YandexMapUrl],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:1024'],
        ], [
            'regionId.required' => __('sellers.validation.region_required'),
            'cityId.required' => __('sellers.validation.city_required'),
            'cityId.exists' => __('sellers.validation.city_invalid'),
        ], [
            'regionId' => __('sellers.region_label'),
            'cityId' => __('sellers.city_label'),
            'address' => __('sellers.company.address_label'),
            'phone' => __('sellers.phone_label'),
            'logo' => __('sellers.company_logo_label'),
        ]);

        // Each submission alerts staff on Telegram.
        $throttleKey = 'seller-company:'.Auth::id();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $this->addError('phone', __('sellers.throttled'));

            return;
        }

        RateLimiter::hit($throttleKey, 3600);

        $region = Region::findOrFail($this->regionId);

        $data = [
            'name' => $this->company['name'],
            'vat_number' => $this->company['inn'],
            'director' => $this->company['director'],
            'address' => trim($this->address) ?: $this->company['address'] ?? $region->name['uz'],
            'is_vat_payer' => $this->company['vat_payer'],
            'vat_reg_code' => $this->company['vat_code'],
            'district_code' => $this->company['district'],
            'branches' => $this->company['branches'],
            'country_id' => $region->country_id,
            'region_id' => $region->id,
            'city_id' => $this->cityId,
            'phone' => trim($this->phone),
            'map_url' => YandexMapUrl::normalize($this->mapUrl),
        ];

        if ($this->logo) {
            $data['logo_path'] = $this->logo->store('logos', 'public');
        }

        $seller ? $seller->resubmit($data) : Seller::apply(Auth::user(), $data);

        $this->logo = null;
        $this->correcting = false;
    }

    public function render()
    {
        // A rejected application is deleted: the reason is shown until the next one is sent.
        $lastRejection = $this->seller() ? null : SellerRejection::where('user_id', Auth::id())->latest('id')->first();
        $seller = $this->seller()?->load(['region', 'city']);

        return view('livewire.sellers.company.index', [
            'seller' => $seller,
            'lastRejection' => $lastRejection,
            'canEdit' => $this->canEdit($seller),
            'canCorrect' => $this->canCorrect($seller),
        ])->layout('layouts.seller', [
            'title' => __('sellers.nav.section_company'),
            'breadcrumb' => [['label' => __('sellers.nav.section_company')]],
        ]);
    }
}
