<?php

namespace App\Livewire\Sellers\Company;

use App\Exceptions\CompanyRegistryUnavailable;
use App\Http\Middleware\EnsureSellerIsAuthenticated;
use App\Models\City;
use App\Models\Region;
use App\Models\Seller;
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
 * edited; they add only what the register doesn't have: phone, city,
 * map link and logo. Read-only while under review, open again if rejected. Approved
 * sellers go to the dashboard. Every other seller page stays behind
 * {@see EnsureSellerIsAuthenticated}.
 */
class Index extends Component
{
    use WithFileUploads;

    public string $inn = '';

    /** The register's answer. Locked: it is saved as is, so never from the client. */
    #[Locked]
    public ?array $company = null;

    /** Set from the register; the user chooses only if we couldn't match it. */
    #[Locked]
    public ?int $registryRegionId = null;

    public ?int $regionId = null;

    public ?int $cityId = null;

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
            || ($seller->status === 'rejected' && Auth::user()->isOwnerOf($seller));
    }

    /** The register's region wins over anything the client sends. */
    private function region(): ?Region
    {
        return Region::find($this->registryRegionId ?? $this->regionId);
    }

    #[Computed]
    public function regions()
    {
        return Region::orderBy('sort_order')->get();
    }

    #[Computed]
    public function cities()
    {
        return City::where('region_id', $this->registryRegionId ?? $this->regionId)->orderBy('sort_order')->get();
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
        $this->registryRegionId = $registry->regionFor($company)?->id;
        unset($this->cities);

        if ($this->cities->count() === 1) {
            $this->cityId = $this->cities->first()->id;
        }
    }

    /** Back to the INN step. */
    public function changeInn(): void
    {
        $this->reset('company', 'registryRegionId', 'regionId', 'cityId');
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

        abort_unless($this->canEdit($seller) && $this->company, 403);

        $region = $this->region();

        $this->validate([
            'regionId' => [Rule::requiredIf($this->registryRegionId === null), 'nullable', 'integer', 'exists:regions,id'],
            'cityId' => ['required', 'integer', Rule::exists('cities', 'id')->where('region_id', $region?->id)],
            'phone' => ['required', 'string', 'max:30', new PhoneNumber],
            'mapUrl' => ['nullable', 'string', 'max:500', new YandexMapUrl],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:1024'],
        ], [
            'regionId.required' => __('sellers.validation.region_required'),
            'cityId.required' => __('sellers.validation.city_required'),
            'cityId.exists' => __('sellers.validation.city_invalid'),
            'phone.required' => __('sellers.validation.phone_required'),
        ], [
            'regionId' => __('sellers.region_label'),
            'cityId' => __('sellers.city_label'),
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

        $data = [
            'name' => $this->company['name'],
            'vat_number' => $this->company['inn'],
            'director' => $this->company['director'],
            'address' => $this->company['address'] ?? $region->name['uz'],
            'is_vat_payer' => $this->company['vat_payer'],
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
    }

    public function render()
    {
        $seller = $this->seller()?->load(['region', 'city']);

        return view('livewire.sellers.company.index', [
            'seller' => $seller,
            'canEdit' => $this->canEdit($seller),
            'registryRegion' => $this->registryRegionId ? $this->region() : null,
        ])->layout('layouts.seller', [
            'title' => __('sellers.nav.section_company'),
            'breadcrumb' => [['label' => __('sellers.nav.section_company')]],
        ]);
    }
}
