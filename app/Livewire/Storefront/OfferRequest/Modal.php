<?php

namespace App\Livewire\Storefront\OfferRequest;

use App\Livewire\Storefront\Concerns\SubmitsOfferRequest;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The request window (owner, 2027-01-01): the buyer reviews the selection,
 * leaves a phone and sends the request without leaving the page, and the
 * "sent" message shows in the same window. It sits in the storefront
 * layout, closed, and opens on the `open-offer-request` event from the
 * product page, the selection bar and the header's selection button.
 * The rules are the shared ones in SubmitsOfferRequest.
 */
class Modal extends Component
{
    use SubmitsOfferRequest;

    public bool $open = false;

    public function mount(): void
    {
        $this->startRequestForm();
    }

    #[On('open-offer-request')]
    public function openModal(): void
    {
        $this->open = true;
    }

    public function closeModal(): void
    {
        $this->open = false;

        // A sent request is done: the next opening starts a new one.
        if ($this->submitted) {
            $this->reset('submitted', 'phone', 'companyName', 'email', 'buyerType', 'website');
        }

        $this->resetErrorBag();
    }

    public function render()
    {
        return view('livewire.storefront.offer-request.modal', $this->open ? $this->requestViewData() : []);
    }
}
