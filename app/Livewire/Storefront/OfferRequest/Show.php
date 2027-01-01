<?php

namespace App\Livewire\Storefront\OfferRequest;

use App\Livewire\Storefront\Concerns\SubmitsOfferRequest;
use Livewire\Component;

/**
 * Review-and-submit page for the buyer's running Commercial Offer request
 * selection (see OfferSelectionService) — the "Selection" header badge's
 * destination. Buyer-facing, unauthenticated (buyers never register, see
 * CLAUDE.md): only a phone number is required to submit; company/email are
 * optional, matching the OfferRequest schema exactly.
 *
 * Confirmation is a same-page state flip ($submitted), not a redirect —
 * mirrors Sellers\Register's step-3 static confirmation pattern.
 */
class Show extends Component
{
    use SubmitsOfferRequest;

    public function mount(): void
    {
        $this->startRequestForm();
    }

    public function render()
    {
        return view('livewire.storefront.offer-request.show', $this->requestViewData())->layout('layouts.storefront', [
            'title' => __('storefront.offer_request.title'),
            'robots' => 'noindex,follow',
            'bottomBar' => 'none',
            'hideContentNav' => true,
        ]);
    }
}
